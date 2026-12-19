<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_include_baseline_security_headers(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    }

    public function test_umkm_registration_without_city_falls_back_to_bogor(): void
    {
        $category = Category::factory()->create();

        $this->post(route('register.store'), [
            'name' => 'Pemilik Tanpa Kota',
            'email' => 'tanpakota@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => User::ROLE_UMKM,
            'business_name' => 'Usaha Tanpa Kota',
            'business_category_id' => $category->id,
        ])->assertRedirect(route('umkm.dashboard'));

        $this->assertDatabaseHas('business_profiles', [
            'name' => 'Usaha Tanpa Kota',
            'city' => 'Bogor',
        ]);
    }

    public function test_legacy_payment_proof_is_read_only_and_only_visible_to_authorized_users(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-proofs/bukti.jpg', 'bukti');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $order = $this->makeOrderFor($owner, [], [$business]);
        $part = $order->orderBusinesses()->firstOrFail();
        $part->update([
            'payment_status' => OrderBusiness::PAYMENT_PAID,
            'payment_proof' => 'payment-proofs/bukti.jpg',
            'paid_via_simulation' => false,
        ]);

        // FR-39: bukti lama tersimpan privat dan hanya bisa dilihat
        // (read-only) — endpoint unggah sudah tidak ada.
        Storage::disk('local')->assertExists($part->payment_proof);
        Storage::disk('public')->assertMissing($part->payment_proof);
        $this->assertNull($order->fresh()->payment_proof);

        $this->actingAs($owner)
            ->post("/pesanan/{$order->id}/bagian/{$part->id}/bukti-transfer", [
                'payment_proof' => UploadedFile::fake()->image('bukti-baru.jpg'),
            ])
            ->assertStatus(405);
        $this->assertSame('payment-proofs/bukti.jpg', $part->fresh()->payment_proof);

        $this->actingAs($owner)->get(route('orders.proof.show', [$order, $part]))->assertOk();
        $this->actingAs($business->user)->get(route('orders.proof.show', [$order, $part]))->assertOk();
        $this->actingAs($other)->get(route('orders.proof.show', [$order, $part]))->assertForbidden();
    }

    public function test_guest_cannot_download_payment_proof(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $order = $this->makeOrderFor($owner, [], [$business]);
        $part = $order->orderBusinesses()->firstOrFail();
        $part->update(['payment_proof' => 'payment-proofs/bukti.jpg']);

        $this->get(route('orders.proof.show', [$order, $part]))->assertRedirect(route('login'));
    }

    public function test_proof_upload_endpoint_is_gone_for_any_order_status(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $business = BusinessProfile::factory()->create();

        foreach ([Order::STATUS_PENDING, Order::STATUS_CANCELLED, Order::STATUS_COMPLETED] as $status) {
            $order = $this->makeOrderFor($owner, ['status' => $status], [$business]);
            $part = $order->orderBusinesses()->firstOrFail();

            $this->actingAs($owner)
                ->post("/pesanan/{$order->id}/bagian/{$part->id}/bukti-transfer", [
                    'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
                ])
                ->assertStatus(405);

            $this->assertNull($part->fresh()->payment_proof);
            $this->assertSame('unpaid', $part->fresh()->payment_status);
        }
    }

    public function test_offer_cannot_be_sent_after_demand_is_closed(): void
    {
        $business = BusinessProfile::factory()->create();
        $demand = DemandRequest::factory()->create([
            'category_id' => $business->category_id,
            'city' => $business->city,
            'status' => DemandRequest::STATUS_SELECTED,
            'deadline' => now()->addDays(10),
        ]);

        $this->actingAs($business->user)
            ->post(route('umkm.demands.offer', $demand), [
                'price' => 100000,
                'estimated_days' => 3,
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('demand_offers', 0);
    }

    public function test_offer_from_suspended_business_cannot_be_selected(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create([
            'status' => BusinessProfile::STATUS_SUSPENDED,
            'suspension_reason' => 'Sedang ditinjau.',
        ]);
        $demand = DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'category_id' => $business->category_id,
            'city' => $business->city,
            'status' => DemandRequest::STATUS_OPEN,
            'quantity' => 10,
            'deadline' => now()->addDays(10),
        ]);
        $offer = DemandOffer::factory()->create([
            'demand_request_id' => $demand->id,
            'business_id' => $business->id,
            'price' => 100000,
            'estimated_days' => 3,
        ]);

        $this->actingAs($customer)
            ->post(route('demands.select', [$demand, $offer]), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertSessionHasErrors('offer');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('demand_offers', [
            'id' => $offer->id,
            'status' => DemandOffer::STATUS_OFFERED,
        ]);
    }

    public function test_suspending_umkm_owner_suspends_business_and_reactivation_restores_it(): void
    {
        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.suspend', $business->user), [
                'suspension_reason' => 'Terbukti melakukan penipuan.',
            ])
            ->assertRedirect();

        $business->refresh();

        $this->assertSame(BusinessProfile::STATUS_SUSPENDED, $business->status);
        $this->assertStringContainsString('Terbukti melakukan penipuan.', $business->suspension_reason);

        $this->actingAs($admin)
            ->patch(route('admin.users.reactivate', $business->user))
            ->assertRedirect();

        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->fresh()->status);
        $this->assertNull($business->fresh()->suspension_reason);
    }

    public function test_order_is_completed_when_remaining_parts_are_completed_or_cancelled(): void
    {
        $businessA = BusinessProfile::factory()->create();
        $businessB = BusinessProfile::factory()->create();
        $order = $this->makeOrderFor(User::factory()->create(), [], [$businessA]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $businessB->id,
            'status' => Order::STATUS_CANCELLED,
        ]);

        OrderBusiness::query()
            ->where('order_id', $order->id)
            ->where('business_id', $businessA->id)
            ->update(['status' => Order::STATUS_COMPLETED]);

        app(OrderService::class)->syncOrderStatus($order->fresh());

        $this->assertSame(Order::STATUS_COMPLETED, $order->fresh()->status);
    }

    public function test_cancelling_a_part_restores_product_stock(): void
    {
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create([
            'business_id' => $business->id,
            'stock' => 4,
        ]);
        $order = $this->makeOrderFor(User::factory()->create(), [], [$business]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 2,
            'price' => 50000,
            'subtotal' => 100000,
        ]);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_CANCELLED])
            ->assertRedirect();

        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_IN,
            'quantity' => 2,
        ]);
    }

    public function test_suspended_user_with_an_existing_session_is_logged_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $user->update([
            'status' => User::STATUS_SUSPENDED,
            'suspension_reason' => 'Uji sesi aktif.',
        ]);

        $user->refresh();

        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function makeOrderFor(User $customer, array $overrides = [], ?array $businesses = null): Order
    {
        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-SEC-'.fake()->unique()->numerify('####'),
            'source' => Order::SOURCE_CATALOG,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 100000,
            ...$overrides,
        ]);

        foreach ($businesses ?? [] as $business) {
            OrderBusiness::create([
                'order_id' => $order->id,
                'business_id' => $business->id,
                'status' => Order::STATUS_PENDING,
            ]);
        }

        return $order;
    }
}

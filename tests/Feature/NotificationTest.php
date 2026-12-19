<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_order_notifies_umkm(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id, 'stock' => 5]);

        $this->actingAs($customer)
            ->withSession(['cart' => [$product->id => 2]])
            ->post(route('checkout.store'), [
                'payment_method' => 'cod',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $notification = $business->user->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Pesanan baru', $notification->data['title']);
    }

    public function test_status_change_notifies_customer(): void
    {
        [$customer, $business, $order] = $this->makeOrder();
        $order->orderBusinesses()->update(['payment_status' => OrderBusiness::PAYMENT_PAID]);

        $this->actingAs($business->user)
            ->patch(route('umkm.orders.status', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();

        $notification = $customer->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('diperbarui', $notification->data['title']);
    }

    public function test_offer_notifies_demand_owner(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $demand = DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'category_id' => $business->category_id,
            'city' => $business->city,
            'deadline' => now()->addDays(10),
        ]);

        $this->actingAs($business->user)
            ->post(route('umkm.demands.offer', $demand), [
                'price' => 150000,
                'estimated_days' => 3,
                'notes' => 'Bisa dikirim cepat.',
            ])
            ->assertRedirect();

        $notification = $customer->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Penawaran baru', $notification->data['title']);
    }

    public function test_new_matching_demand_notifies_umkm(): void
    {
        $category = Category::factory()->create();
        $business = BusinessProfile::factory()->create(['category_id' => $category->id]);
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->post(route('demands.store'), [
                'title' => 'Butuh 50 kotak kue',
                'category_id' => $category->id,
                'description' => 'Untuk acara kantor.',
                'quantity' => 50,
                'max_budget' => 2000000,
                'deadline' => now()->addDays(7)->toDateString(),
                'city' => 'Bogor',
            ])
            ->assertRedirect();

        $notification = $business->user->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Permintaan baru', $notification->data['title']);
    }

    public function test_new_review_notifies_umkm(): void
    {
        [$customer, $business, $order] = $this->makeOrder(Order::STATUS_COMPLETED);

        $this->actingAs($customer)
            ->post(route('reviews.store', $order), [
                'business_id' => $business->id,
                'rating' => 5,
                'comment' => 'Pelayanan cepat dan rapi.',
            ])
            ->assertRedirect();

        $notification = $business->user->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Ulasan baru', $notification->data['title']);
    }

    public function test_new_report_notifies_business_and_admins(): void
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($customer)
            ->post(route('reports.store'), [
                'business_id' => $business->id,
                'reason' => 'produk_tidak_sesuai',
                'description' => 'Produk yang dikirim berbeda dari foto.',
            ])
            ->assertRedirect();

        $this->assertNotNull($business->user->notifications()->first());
        $this->assertNotNull($admin->notifications()->first());
    }

    public function test_gateway_simulation_payment_notifies_umkm(): void
    {
        [$customer, $business, $order] = $this->makeOrder(Order::STATUS_PENDING, ['payment_status' => 'unpaid']);

        $this->actingAs($customer)
            ->post(route('orders.gateway-simulation.pay', $order), [
                'channel' => 'qris',
                'outcome' => 'success',
            ])
            ->assertRedirect(route('orders.show', $order));

        $notification = $business->user->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('simulasi gateway', $notification->data['title']);
        $this->assertStringContainsString('bukan dana asli', $notification->data['message']);
        $this->assertStringContainsString('Silakan proses pesanan', $notification->data['message']);
    }

    public function test_new_umkm_registration_notifies_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        $this->post(route('register.store'), [
            'name' => 'Pemilik Baru',
            'email' => 'pemilik@example.com',
            'phone' => '08123456789',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => User::ROLE_UMKM,
            'business_name' => 'Toko Baru Bogor',
            'business_category_id' => $category->id,
            'business_city' => 'Bogor',
        ])->assertRedirect();

        $notification = $admin->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('menunggu verifikasi', $notification->data['title']);
    }

    public function test_notification_page_and_polling_payload(): void
    {
        $user = User::factory()->create();
        $user->notify(new SystemNotification('Halo', 'Pesan pertama', route('home')));

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Halo')
            ->assertSee('Pesan pertama');

        $this->actingAs($user)
            ->getJson(route('notifications.recent'))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.title', 'Halo');
    }

    public function test_notification_can_be_marked_read_and_all_read(): void
    {
        $user = User::factory()->create();
        $user->notify(new SystemNotification('Satu', 'Pesan satu', route('home')));
        $user->notify(new SystemNotification('Dua', 'Pesan dua'));

        $first = $user->notifications()->first();

        $this->actingAs($user)
            ->get(route('notifications.read', $first->id))
            ->assertRedirect(route('home'));

        $this->assertNotNull($first->fresh()->read_at);

        $this->actingAs($user)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_user_cannot_read_another_users_notification(): void
    {
        $owner = User::factory()->create();
        $owner->notify(new SystemNotification('Privat', 'Pesan privat'));
        $other = User::factory()->create();

        $notification = $owner->notifications()->first();

        $this->actingAs($other)
            ->get(route('notifications.read', $notification->id))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    /**
     * @param  array<string, mixed>  $orderAttributes
     * @return array{0: User, 1: BusinessProfile, 2: Order}
     */
    private function makeOrder(string $status = Order::STATUS_PENDING, array $orderAttributes = []): array
    {
        $customer = User::factory()->create();
        $business = BusinessProfile::factory()->create();
        $product = Product::factory()->create(['business_id' => $business->id]);

        $order = Order::create([
            'user_id' => $customer->id,
            'code' => 'RNY-NOTIF-'.fake()->unique()->numerify('####'),
            'source' => Order::SOURCE_CATALOG,
            'status' => $status,
            'payment_method' => 'transfer',
            'payment_status' => $status === Order::STATUS_COMPLETED ? 'paid' : 'unpaid',
            'delivery_method' => 'pickup',
            'total' => 100000,
            'deadline' => now()->addDays(2),
            ...$orderAttributes,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1,
            'price' => 100000,
            'subtotal' => 100000,
        ]);

        OrderBusiness::create([
            'order_id' => $order->id,
            'business_id' => $business->id,
            'status' => $status,
        ]);

        return [$customer, $business, $order];
    }
}

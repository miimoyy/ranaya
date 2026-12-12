<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemandMatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_create_demand_request(): void
    {
        $customer = User::factory()->create();
        $category = Category::factory()->create();

        $this->actingAs($customer)
            ->post(route('demands.store'), [
                'title' => '100 hampers kantor',
                'category_id' => $category->id,
                'quantity' => 100,
                'max_budget' => 15000000,
                'deadline' => now()->addDays(10)->toDateString(),
                'city' => 'Bogor',
                'description' => 'Isi kopi dan camilan lokal.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('demand_requests', [
            'user_id' => $customer->id,
            'title' => '100 hampers kantor',
            'quantity' => 100,
        ]);
    }

    public function test_umkm_only_sees_demands_matching_category_and_city(): void
    {
        $matching = DemandRequest::factory()->create(['city' => 'Bogor']);
        $category = $matching->category;
        $business = BusinessProfile::factory()->create([
            'category_id' => $category->id,
            'city' => 'Bogor',
        ]);

        $otherCategory = Category::factory()->create();
        DemandRequest::factory()->create([
            'category_id' => $otherCategory->id,
            'city' => 'Bogor',
            'title' => 'Tidak cocok kategori',
        ]);
        DemandRequest::factory()->create([
            'category_id' => $category->id,
            'city' => 'Jakarta',
            'title' => 'Tidak cocok kota',
        ]);

        $this->actingAs($business->user)
            ->get(route('umkm.demands.index'))
            ->assertOk()
            ->assertSee($matching->title)
            ->assertDontSee('Tidak cocok kategori')
            ->assertDontSee('Tidak cocok kota');
    }

    public function test_umkm_can_submit_offer(): void
    {
        $demand = DemandRequest::factory()->create();
        $business = BusinessProfile::factory()->create([
            'category_id' => $demand->category_id,
            'city' => $demand->city,
        ]);

        $this->actingAs($business->user)
            ->post(route('umkm.demands.offer', $demand), [
                'price' => 5000000,
                'estimated_days' => 5,
                'notes' => 'Termasuk kemasan.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('demand_offers', [
            'demand_request_id' => $demand->id,
            'business_id' => $business->id,
            'price' => 5000000,
        ]);
    }

    public function test_selecting_an_offer_creates_order_and_rejects_other_offers(): void
    {
        $customer = User::factory()->create();
        $demand = DemandRequest::factory()->create(['user_id' => $customer->id]);
        $winner = DemandOffer::factory()->create([
            'demand_request_id' => $demand->id,
            'business_id' => BusinessProfile::factory()->create(['category_id' => $demand->category_id])->id,
        ]);
        $loser = DemandOffer::factory()->create(['demand_request_id' => $demand->id]);

        $this->actingAs($customer)
            ->post(route('demands.select', [$demand, $winner]), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->assertSame(Order::SOURCE_DEMAND, $order->source);
        $this->assertSame($demand->id, $order->demand_request_id);
        $this->assertSame(DemandOffer::STATUS_ACCEPTED, $winner->fresh()->status);
        $this->assertSame(DemandOffer::STATUS_REJECTED, $loser->fresh()->status);
        $this->assertSame(DemandRequest::STATUS_SELECTED, $demand->fresh()->status);
    }

    public function test_other_customer_cannot_select_offer(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $demand = DemandRequest::factory()->create(['user_id' => $owner->id]);
        $offer = DemandOffer::factory()->create(['demand_request_id' => $demand->id]);

        $this->actingAs($intruder)
            ->post(route('demands.select', [$demand, $offer]), [
                'payment_method' => 'cod',
                'delivery_method' => 'pickup',
            ])
            ->assertForbidden();
    }

    public function test_order_deadline_uses_demand_deadline_without_adding_estimate(): void
    {
        $customer = User::factory()->create();
        $deadline = now()->addDays(10)->startOfDay();
        $demand = DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'deadline' => $deadline,
        ]);
        $offer = DemandOffer::factory()->create([
            'demand_request_id' => $demand->id,
            'business_id' => BusinessProfile::factory()->create(['category_id' => $demand->category_id])->id,
            'estimated_days' => 5,
        ]);

        $this->actingAs($customer)
            ->post(route('demands.select', [$demand, $offer]), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->assertSame($deadline->toDateString(), $order->deadline->toDateString());
    }

    public function test_offer_that_finishes_after_demand_deadline_is_rejected(): void
    {
        $customer = User::factory()->create();
        $demand = DemandRequest::factory()->create([
            'user_id' => $customer->id,
            'deadline' => now()->addDays(3)->startOfDay(),
        ]);
        $offer = DemandOffer::factory()->create([
            'demand_request_id' => $demand->id,
            'business_id' => BusinessProfile::factory()->create(['category_id' => $demand->category_id])->id,
            'estimated_days' => 7,
        ]);

        $this->actingAs($customer)
            ->post(route('demands.select', [$demand, $offer]), [
                'payment_method' => 'transfer',
                'delivery_method' => 'pickup',
            ])
            ->assertSessionHasErrors('offer');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(DemandOffer::STATUS_OFFERED, $offer->fresh()->status);
    }

    public function test_umkm_cannot_send_offer_with_estimate_beyond_deadline(): void
    {
        $demand = DemandRequest::factory()->create([
            'deadline' => now()->addDays(3)->startOfDay(),
        ]);
        $business = BusinessProfile::factory()->create([
            'category_id' => $demand->category_id,
            'city' => $demand->city,
        ]);

        $this->actingAs($business->user)
            ->post(route('umkm.demands.offer', $demand), [
                'price' => 5000000,
                'estimated_days' => 10,
            ])
            ->assertSessionHasErrors('estimated_days');

        $this->assertDatabaseCount('demand_offers', 0);
    }
}

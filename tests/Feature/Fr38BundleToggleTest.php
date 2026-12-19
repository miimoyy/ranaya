<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * FR-38 butir 0c + butir 3: guard toggle bundel.
 * Pemilik tidak boleh mengaktifkan bundel yang tidak layak (item pending/
 * ditolak mitra, produk terhapus/nonaktif, komposisi berubah karena FK
 * cascade), dan bundel tidak layak tidak bisa dibeli.
 */
class Fr38BundleToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function makeBundle(BusinessProfile $owner, ?BusinessProfile $partner, array $items, bool $isActive = false): ProductBundle
    {
        $bundle = ProductBundle::create([
            'business_id' => $owner->id,
            'partner_business_id' => $partner?->id,
            'name' => 'Paket Uji FR-38',
            'slug' => 'paket-uji-fr38-'.uniqid(),
            'bundle_price' => 90000,
            'is_active' => $isActive,
            'expected_item_count' => count($items),
        ]);

        foreach ($items as [$product, $status]) {
            ProductBundleItem::create([
                'product_bundle_id' => $bundle->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'allocated_price' => $product->price,
                'approval_status' => $status,
                'approved_at' => $status === ProductBundleItem::APPROVAL_APPROVED ? now() : null,
            ]);
        }

        return $bundle->fresh();
    }

    /** Skenario 0c persis: pemilik klik "Aktifkan" sebelum mitra menyetujui. */
    public function test_a_owner_cannot_activate_bundle_with_pending_partner_item(): void
    {
        $owner = BusinessProfile::factory()->create(['name' => 'Toko Pemilik']);
        $partner = BusinessProfile::factory()->create(['name' => 'Toko Mitra']);
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $partnerProduct = Product::factory()->create(['business_id' => $partner->id, 'price' => 50000, 'stock' => 5]);

        $this->actingAs($owner->user)->post(route('umkm.bundles.store'), [
            'name' => 'Paket Kolaborasi 0c',
            'partner_business_id' => $partner->id,
            'bundle_price' => 90000,
            'product_ids' => [$ownProduct->id, $partnerProduct->id],
        ])->assertRedirect();

        $bundle = ProductBundle::query()->firstOrFail();
        $this->assertFalse($bundle->is_active);
        $this->assertSame(2, $bundle->expected_item_count);

        // Pemilik mencoba mengaktifkan sebelum mitra menyetujui -> ditolak.
        $this->actingAs($owner->user)
            ->patch(route('umkm.bundles.toggle', $bundle))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'belum disetujui mitra'));

        $this->assertFalse($bundle->fresh()->is_active);
        $this->assertFalse($bundle->fresh()->hasAllItemsApproved());
    }

    public function test_b_activation_rejected_when_product_inactive_or_deleted(): void
    {
        $owner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $secondProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 50000, 'stock' => 5]);

        $bundle = $this->makeBundle($owner, null, [
            [$ownProduct, ProductBundleItem::APPROVAL_APPROVED],
            [$secondProduct, ProductBundleItem::APPROVAL_APPROVED],
        ]);

        // Produk dinonaktifkan -> aktivasi ditolak.
        $secondProduct->update(['status' => Product::STATUS_INACTIVE]);

        $this->actingAs($owner->user)
            ->patch(route('umkm.bundles.toggle', $bundle))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'tidak aktif'));

        $this->assertFalse($bundle->fresh()->is_active);

        // Produk dihapus (soft delete) -> aktivasi tetap ditolak.
        $secondProduct->update(['status' => Product::STATUS_ACTIVE]);
        $secondProduct->delete();

        $this->actingAs($owner->user)
            ->patch(route('umkm.bundles.toggle', $bundle))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'terhapus'));

        $this->assertFalse($bundle->fresh()->is_active);
    }

    public function test_b2_force_deleted_product_breaks_composition_and_blocks_activation(): void
    {
        $owner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $secondProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 50000, 'stock' => 5]);

        $bundle = $this->makeBundle($owner, null, [
            [$ownProduct, ProductBundleItem::APPROVAL_APPROVED],
            [$secondProduct, ProductBundleItem::APPROVAL_APPROVED],
        ]);

        // Hapus permanen: FK cascade menghapus baris item bundel.
        $secondProduct->forceDelete();
        $this->assertSame(1, $bundle->items()->count());

        // Bundel beritem berkurang tidak boleh hidup lagi pada harga lama.
        $this->assertFalse($bundle->fresh()->compositionIntact());
        $this->assertFalse($bundle->fresh()->hasAllItemsApproved());

        $this->actingAs($owner->user)
            ->patch(route('umkm.bundles.toggle', $bundle))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'isi paket berubah'));

        $this->assertFalse($bundle->fresh()->is_active);
    }

    public function test_c_activation_succeeds_when_all_items_approved_and_products_active(): void
    {
        $owner = BusinessProfile::factory()->create();
        $partner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $partnerProduct = Product::factory()->create(['business_id' => $partner->id, 'price' => 50000, 'stock' => 5]);

        $bundle = $this->makeBundle($owner, $partner, [
            [$ownProduct, ProductBundleItem::APPROVAL_APPROVED],
            [$partnerProduct, ProductBundleItem::APPROVAL_APPROVED],
        ]);

        $this->actingAs($owner->user)
            ->patch(route('umkm.bundles.toggle', $bundle))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($bundle->fresh()->is_active);
    }

    public function test_d_deactivating_active_bundle_always_succeeds(): void
    {
        $owner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $secondProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 50000, 'stock' => 5]);

        $bundle = $this->makeBundle($owner, null, [
            [$ownProduct, ProductBundleItem::APPROVAL_APPROVED],
            [$secondProduct, ProductBundleItem::APPROVAL_APPROVED],
        ], isActive: true);

        // Bahkan saat bundel sudah tidak layak, menonaktifkan tetap boleh.
        $secondProduct->update(['status' => Product::STATUS_INACTIVE]);

        $this->actingAs($owner->user)
            ->patch(route('umkm.bundles.toggle', $bundle))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($bundle->fresh()->is_active);
    }

    public function test_e_ineligible_bundle_cannot_be_purchased(): void
    {
        $customer = User::factory()->create();
        $owner = BusinessProfile::factory()->create();
        $partner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $partnerProduct = Product::factory()->create(['business_id' => $partner->id, 'price' => 50000, 'stock' => 5]);

        // Bundel "aktif" di database tetapi item mitra masih pending.
        $bundle = $this->makeBundle($owner, $partner, [
            [$ownProduct, ProductBundleItem::APPROVAL_APPROVED],
            [$partnerProduct, ProductBundleItem::APPROVAL_PENDING],
        ], isActive: true);

        $this->actingAs($customer)
            ->post(route('bundles.cart', $bundle))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertEmpty(session('cart', []));
    }

    public function test_effective_allocation_reflects_bundle_discount(): void
    {
        $owner = BusinessProfile::factory()->create();
        $partner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $partnerProduct = Product::factory()->create(['business_id' => $partner->id, 'price' => 50000, 'stock' => 5]);

        // Harga normal 110.000, harga paket 90.000: penerimaan efektif mitra
        // = 90.000 − round(90.000 * 60.000/110.000) = 40.909 (rupiah bulat,
        // item terakhir menyerap sisa pembulatan — FR-40).
        $bundle = $this->makeBundle($owner, $partner, [
            [$ownProduct, ProductBundleItem::APPROVAL_APPROVED],
            [$partnerProduct, ProductBundleItem::APPROVAL_PENDING],
        ]);

        $allocations = $bundle->effectiveAllocations();
        $this->assertEqualsWithDelta(90000.0, array_sum($allocations), 0.01);

        $partnerItem = $bundle->items->firstWhere('product_id', $partnerProduct->id);
        $this->assertEqualsWithDelta(40909.0, $bundle->effectivePriceForItem($partnerItem), 0.01);
    }

    public function test_partner_approval_card_shows_effective_receipt(): void
    {
        $owner = BusinessProfile::factory()->create();
        $partner = BusinessProfile::factory()->create();
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $partnerProduct = Product::factory()->create(['business_id' => $partner->id, 'price' => 50000, 'stock' => 5]);

        $this->makeBundle($owner, $partner, [
            [$ownProduct, ProductBundleItem::APPROVAL_APPROVED],
            [$partnerProduct, ProductBundleItem::APPROVAL_PENDING],
        ]);

        $this->actingAs($partner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Penerimaan efektif Anda')
            ->assertSee('40.909');

        // Halaman pemilik menampilkan alasan bundel belum bisa diaktifkan.
        $this->actingAs($owner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('belum disetujui mitra');
    }
}

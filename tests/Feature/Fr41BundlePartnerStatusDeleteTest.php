<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * FR-41 bug bundel 1 + 7.
 *
 * Bug 1: sesudah mitra menyetujui, bundel otomatis aktif & publik, tetapi
 * teks status di sisi mitra harus sama dengan keadaan itu (aktif/publik),
 * bukan "belum tampil publik". Guard FR-38 (aktivasi ditolak sebelum mitra
 * setuju) tetap berlaku.
 *
 * Bug 7: bundel milik sendiri dapat dihapus; bundel yang sudah pernah
 * dipesan ditolak hapusnya dan diarahkan ke Nonaktifkan; mitra bukan
 * pemilik tidak dapat menghapus.
 */
class Fr41BundlePartnerStatusDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /**
     * @return array{owner: BusinessProfile, partner: BusinessProfile, ownProduct: Product, partnerProduct: Product, bundle: ProductBundle}
     */
    private function makeCollaborationBundle(bool $partnerApproved = false, bool $isActive = false): array
    {
        $owner = BusinessProfile::factory()->create(['name' => 'Toko Pemilik FR-41']);
        $partner = BusinessProfile::factory()->create(['name' => 'Toko Mitra FR-41']);
        $ownProduct = Product::factory()->create(['business_id' => $owner->id, 'price' => 60000, 'stock' => 5]);
        $partnerProduct = Product::factory()->create(['business_id' => $partner->id, 'price' => 50000, 'stock' => 5]);

        $bundle = ProductBundle::create([
            'business_id' => $owner->id,
            'partner_business_id' => $partner->id,
            'name' => 'Paket Kolaborasi FR-41',
            'slug' => 'paket-kolaborasi-fr41-'.uniqid(),
            'bundle_price' => 90000,
            'is_active' => $isActive,
            'expected_item_count' => 2,
        ]);

        ProductBundleItem::create([
            'product_bundle_id' => $bundle->id,
            'product_id' => $ownProduct->id,
            'quantity' => 1,
            'allocated_price' => 60000,
            'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
            'approved_at' => now(),
        ]);

        ProductBundleItem::create([
            'product_bundle_id' => $bundle->id,
            'product_id' => $partnerProduct->id,
            'quantity' => 1,
            'allocated_price' => 50000,
            'approval_status' => $partnerApproved ? ProductBundleItem::APPROVAL_APPROVED : ProductBundleItem::APPROVAL_PENDING,
            'approved_at' => $partnerApproved ? now() : null,
        ]);

        return [
            'owner' => $owner,
            'partner' => $partner,
            'ownProduct' => $ownProduct,
            'partnerProduct' => $partnerProduct,
            'bundle' => $bundle->fresh(),
        ];
    }

    /** Jejak pesanan bundel persis seperti ditulis OrderService di produksi. */
    private function simulateBundleOrder(ProductBundle $bundle, Product $constituent): void
    {
        $order = Order::factory()->create();

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $constituent->business_id,
            'product_id' => $constituent->id,
            'name' => $constituent->name,
        ]);

        // FR-42: hasBeenOrdered mensyaratkan bagian pesanan yang tidak
        // dibatalkan, sama seperti pesanan bundel sungguhan.
        OrderBusiness::factory()->create([
            'order_id' => $order->id,
            'business_id' => $constituent->business_id,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => OrderBusiness::PAYMENT_PAID,
        ]);

        InventoryMovement::factory()->create([
            'product_id' => $constituent->id,
            'business_id' => $constituent->business_id,
            'order_id' => $order->id,
            'type' => InventoryMovement::TYPE_OUT,
            'quantity' => 1,
            'note' => 'Pesanan '.$order->code.' (paket '.$bundle->name.')',
        ]);
    }

    public function test_partner_sees_active_public_status_after_approval(): void
    {
        ['owner' => $owner, 'partner' => $partner, 'partnerProduct' => $partnerProduct, 'bundle' => $bundle] = $this->makeCollaborationBundle();

        $partnerItem = $bundle->items->firstWhere('product_id', $partnerProduct->id);

        // Mitra menyetujui -> bundel otomatis aktif & publik.
        $this->actingAs($partner->user)
            ->patch(route('umkm.bundles.items.approve', $partnerItem))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'kini aktif dan tampil di katalog publik'));

        $this->assertTrue($bundle->fresh()->is_active);
        $this->assertTrue($bundle->fresh()->isPubliclyVisible());

        // Halaman mitra menampilkan status aktif/publik yang benar.
        $this->actingAs($partner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Paket Kolaborasi dengan Produk Anda')
            ->assertSee('Aktif · tampil di katalog publik')
            ->assertSee('Paket ini aktif dan tampil di katalog publik.')
            ->assertDontSee('belum tampil publik');

        // Halaman pemilik menampilkan status yang sama.
        $this->actingAs($owner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Aktif · tampil di katalog publik')
            ->assertSee('Paket ini aktif dan tampil di katalog publik.')
            ->assertDontSee('belum tampil publik');
    }

    public function test_activation_guard_still_rejects_before_partner_approval(): void
    {
        ['owner' => $owner, 'partner' => $partner, 'bundle' => $bundle] = $this->makeCollaborationBundle();

        // Guard FR-38: pemilik tidak dapat mengaktifkan sebelum mitra setuju.
        $this->actingAs($owner->user)
            ->patch(route('umkm.bundles.toggle', $bundle))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'belum disetujui mitra'));

        $this->assertFalse($bundle->fresh()->is_active);
        $this->assertFalse($bundle->fresh()->isPubliclyVisible());

        // Teks kedua sisi jujur: belum tampil publik karena menunggu mitra.
        $this->actingAs($owner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Nonaktif · belum tampil publik')
            ->assertSee('belum disetujui mitra')
            ->assertDontSee('Aktif · tampil di katalog publik');

        $this->actingAs($partner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Paket tidak dapat dijual sebelum Anda menyetujuinya.')
            ->assertDontSee('Aktif · tampil di katalog publik');
    }

    public function test_inactive_eligible_bundle_prompts_owner_but_not_partner_to_activate(): void
    {
        // Sudah disetujui mitra & layak jual, tetapi pemilik menonaktifkannya:
        // ajakan aktivasi benar untuk pemilik; mitra diarahkan ke pemilik.
        ['owner' => $owner, 'partner' => $partner] = $this->makeCollaborationBundle(partnerApproved: true, isActive: false);

        $this->actingAs($owner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Nonaktif · belum tampil publik')
            ->assertSee('Aktifkan sekarang agar paket tampil di katalog publik.');

        $this->actingAs($partner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Nonaktif · belum tampil publik')
            ->assertSee('Pemilik paket perlu mengaktifkannya agar tampil di katalog publik.')
            ->assertDontSee('Aktifkan sekarang');
    }

    public function test_owner_can_delete_bundle_that_was_never_ordered(): void
    {
        ['owner' => $owner, 'bundle' => $bundle] = $this->makeCollaborationBundle(partnerApproved: true, isActive: true);

        // Tombol Hapus tersedia di UI pemilik.
        $this->actingAs($owner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Hapus paket ini?')
            ->assertSee('Hapus');

        $this->actingAs($owner->user)
            ->delete(route('umkm.bundles.destroy', $bundle))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'berhasil dihapus'));

        $this->assertDatabaseMissing('product_bundles', ['id' => $bundle->id]);
        $this->assertDatabaseMissing('product_bundle_items', ['product_bundle_id' => $bundle->id]);
    }

    public function test_delete_rejected_when_bundle_already_ordered(): void
    {
        ['owner' => $owner, 'ownProduct' => $ownProduct, 'bundle' => $bundle] = $this->makeCollaborationBundle(partnerApproved: true, isActive: true);

        $this->simulateBundleOrder($bundle, $ownProduct);
        $this->assertTrue($bundle->fresh()->hasBeenOrdered());

        $this->actingAs($owner->user)
            ->delete(route('umkm.bundles.destroy', $bundle))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'sudah pernah dipesan')
                && str_contains($message, 'Nonaktifkan'));

        $this->assertDatabaseHas('product_bundles', ['id' => $bundle->id]);
        $this->assertSame(2, $bundle->items()->count());

        // UI pemilik memberi tahu bundel ini tidak dapat dihapus.
        $this->actingAs($owner->user)
            ->get(route('umkm.bundles.index'))
            ->assertOk()
            ->assertSee('Sudah pernah dipesan — paket tidak dapat dihapus');
    }

    public function test_individual_product_purchase_does_not_block_bundle_delete(): void
    {
        ['owner' => $owner, 'ownProduct' => $ownProduct, 'bundle' => $bundle] = $this->makeCollaborationBundle(partnerApproved: true, isActive: true);

        // Produk penyusun dibeli satuan (tanpa catatan paket) -> bundel
        // sendiri belum pernah dipesan, jadi tetap boleh dihapus.
        $order = Order::factory()->create();
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'business_id' => $ownProduct->business_id,
            'product_id' => $ownProduct->id,
            'name' => $ownProduct->name,
        ]);
        InventoryMovement::factory()->create([
            'product_id' => $ownProduct->id,
            'business_id' => $ownProduct->business_id,
            'order_id' => $order->id,
            'type' => InventoryMovement::TYPE_OUT,
            'quantity' => 1,
            'note' => 'Pesanan '.$order->code,
        ]);

        $this->assertFalse($bundle->fresh()->hasBeenOrdered());

        $this->actingAs($owner->user)
            ->delete(route('umkm.bundles.destroy', $bundle))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('product_bundles', ['id' => $bundle->id]);
    }

    public function test_partner_who_is_not_owner_cannot_delete_bundle(): void
    {
        ['partner' => $partner, 'bundle' => $bundle] = $this->makeCollaborationBundle(partnerApproved: true, isActive: true);
        $outsider = BusinessProfile::factory()->create();

        $this->actingAs($partner->user)
            ->delete(route('umkm.bundles.destroy', $bundle))
            ->assertForbidden();

        $this->actingAs($outsider->user)
            ->delete(route('umkm.bundles.destroy', $bundle))
            ->assertForbidden();

        $this->assertDatabaseHas('product_bundles', ['id' => $bundle->id]);
        $this->assertSame(2, $bundle->items()->count());
    }
}

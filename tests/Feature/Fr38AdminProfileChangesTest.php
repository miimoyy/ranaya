<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\OrderBusiness;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Fr38AdminProfileChangesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function approvedBusiness(array $attributes = []): BusinessProfile
    {
        return BusinessProfile::factory()->create([
            'payment_provider' => 'BCA',
            'payment_account_number' => '111222333',
            'payment_account_holder' => 'Owner A',
            ...$attributes,
        ]);
    }

    /**
     * Pending payload in the same shape Umkm\SettingsController stores.
     *
     * @return array<string, mixed>
     */
    private function pendingPayload(BusinessProfile $business, array $overrides = []): array
    {
        return [
            'name' => $business->name,
            'category_id' => (int) $business->category_id,
            'payment_provider' => $business->payment_provider,
            'payment_account_number' => $business->payment_account_number,
            'payment_account_holder' => $business->payment_account_holder,
            ...$overrides,
        ];
    }

    public function test_approved_umkm_account_change_waits_for_admin_then_applies_without_status_change(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $business = $this->approvedBusiness();
        $approvedAt = $business->approved_at;
        $newCategory = Category::factory()->create(['name' => 'Kuliner Baru']);

        // UMKM approved mengganti rekening: pending terisi, nilai aktif belum berubah.
        $this->actingAs($business->user)->patch(route('umkm.settings.update'), [
            'name' => 'Toko Baru A',
            'category_id' => $newCategory->id,
            'city' => $business->city,
            'phone' => $business->phone,
            'target_margin' => 25,
            'payment_provider' => 'Mandiri',
            'payment_account_number' => '999888777',
            'payment_account_holder' => 'Owner Baru',
        ])->assertRedirect();

        $business->refresh();
        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->status);
        $this->assertSame('111222333', $business->payment_account_number);
        $this->assertSame('999888777', $business->pending_profile_changes['payment_account_number'] ?? null);

        // Panel admin menampilkan nilai lama -> nilai baru beserta kedua aksi.
        $this->actingAs($admin)
            ->get(route('admin.businesses.show', $business))
            ->assertOk()
            ->assertSee('Perubahan menunggu persetujuan')
            ->assertSee('111222333')
            ->assertSee('999888777')
            ->assertSee('Toko Baru A')
            ->assertSee('Kuliner Baru')
            ->assertSee('Setujui perubahan')
            ->assertSee('Tolak perubahan');

        $this->actingAs($admin)
            ->get(route('admin.businesses.index'))
            ->assertOk()
            ->assertSee('Perubahan menunggu persetujuan');

        // Admin menyetujui perubahan: nilai aktif berubah, pending kosong, status tetap approved.
        $this->actingAs($admin)
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertRedirect()
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->status);
        $this->assertSame('Toko Baru A', $business->name);
        $this->assertSame($newCategory->id, (int) $business->category_id);
        $this->assertSame('Mandiri', $business->payment_provider);
        $this->assertSame('999888777', $business->payment_account_number);
        $this->assertSame('Owner Baru', $business->payment_account_holder);
        $this->assertNull($business->pending_profile_changes);
        $this->assertTrue($business->approved_at->equalTo($approvedAt));

        Notification::assertSentTo(
            $business->user,
            SystemNotification::class,
            fn (SystemNotification $notification): bool => $notification->title === 'Perubahan profil disetujui',
        );
    }

    public function test_admin_reject_changes_keeps_active_values_and_clears_pending(): void
    {
        Notification::fake();
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $business = $this->approvedBusiness(['payment_qris_image' => 'payment-qris/active.png']);

        Storage::disk('public')->put('payment-qris/active.png', 'active-qris');
        Storage::disk('public')->put('payment-qris/pending.png', 'pending-qris');

        $business->update([
            'pending_profile_changes' => $this->pendingPayload($business, [
                'payment_provider' => 'Mandiri',
                'payment_account_number' => '999888777',
                'payment_account_holder' => 'Owner Baru',
                'payment_qris_image' => 'payment-qris/pending.png',
            ]),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.businesses.reject-changes', $business), [
                'rejection_reason' => 'Nomor rekening tidak cocok dengan QRIS.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->status);
        $this->assertSame('BCA', $business->payment_provider);
        $this->assertSame('111222333', $business->payment_account_number);
        $this->assertSame('Owner A', $business->payment_account_holder);
        $this->assertSame('payment-qris/active.png', $business->payment_qris_image);
        $this->assertNull($business->pending_profile_changes);

        // File QRIS pending yang belum dipakai dibuang; QRIS aktif tetap ada.
        Storage::disk('public')->assertMissing('payment-qris/pending.png');
        Storage::disk('public')->assertExists('payment-qris/active.png');

        Notification::assertSentTo(
            $business->user,
            SystemNotification::class,
            fn (SystemNotification $notification): bool => $notification->title === 'Perubahan profil ditolak'
                && str_contains($notification->message, 'Nomor rekening tidak cocok dengan QRIS.'),
        );
    }

    public function test_old_qris_referenced_by_order_snapshot_survives_qris_change_approval(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $business = $this->approvedBusiness(['payment_qris_image' => 'payment-qris/old.png']);

        Storage::disk('public')->put('payment-qris/old.png', 'old-qris');
        Storage::disk('public')->put('payment-qris/new.png', 'new-qris');

        // Pesanan berjalan masih merujuk QRIS lama lewat snapshot order_businesses.
        OrderBusiness::factory()->create([
            'business_id' => $business->id,
            'payment_qris_image' => 'payment-qris/old.png',
        ]);

        $business->update([
            'pending_profile_changes' => $this->pendingPayload($business, [
                'payment_qris_image' => 'payment-qris/new.png',
            ]),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertRedirect()
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertSame('payment-qris/new.png', $business->payment_qris_image);
        $this->assertNull($business->pending_profile_changes);

        // QRIS lama tidak terhapus karena snapshot pesanan masih merujuknya.
        Storage::disk('public')->assertExists('payment-qris/old.png');
        Storage::disk('public')->assertExists('payment-qris/new.png');
    }

    public function test_unreferenced_old_qris_is_deleted_after_change_approval(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $business = $this->approvedBusiness(['payment_qris_image' => 'payment-qris/old.png']);

        Storage::disk('public')->put('payment-qris/old.png', 'old-qris');
        Storage::disk('public')->put('payment-qris/new.png', 'new-qris');

        $business->update([
            'pending_profile_changes' => $this->pendingPayload($business, [
                'payment_qris_image' => 'payment-qris/new.png',
            ]),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertRedirect();

        $this->assertSame('payment-qris/new.png', $business->fresh()->payment_qris_image);
        Storage::disk('public')->assertMissing('payment-qris/old.png');
        Storage::disk('public')->assertExists('payment-qris/new.png');
    }

    public function test_business_approval_also_keeps_qris_referenced_by_order_snapshot(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $business = BusinessProfile::factory()->pending()->create([
            'payment_provider' => 'BCA',
            'payment_account_number' => '111222333',
            'payment_account_holder' => 'Owner A',
            'payment_qris_image' => 'payment-qris/old.png',
        ]);

        Storage::disk('public')->put('payment-qris/old.png', 'old-qris');
        Storage::disk('public')->put('payment-qris/new.png', 'new-qris');

        OrderBusiness::factory()->create([
            'business_id' => $business->id,
            'payment_qris_image' => 'payment-qris/old.png',
        ]);

        $business->update([
            'pending_profile_changes' => $this->pendingPayload($business, [
                'payment_account_number' => '999888777',
                'payment_qris_image' => 'payment-qris/new.png',
            ]),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.businesses.approve', $business))
            ->assertRedirect();

        $business->refresh();
        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->status);
        $this->assertSame('999888777', $business->payment_account_number);
        $this->assertSame('payment-qris/new.png', $business->payment_qris_image);
        $this->assertNull($business->pending_profile_changes);
        Storage::disk('public')->assertExists('payment-qris/old.png');
    }

    public function test_non_admin_cannot_approve_or_reject_profile_changes(): void
    {
        $business = $this->approvedBusiness();
        $business->update([
            'pending_profile_changes' => $this->pendingPayload($business, [
                'payment_account_number' => '999888777',
            ]),
        ]);

        // Pemilik UMKM sendiri tidak bisa menyetujui perubahannya.
        $this->actingAs($business->user)
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertForbidden();

        $this->actingAs($business->user)
            ->patch(route('admin.businesses.reject-changes', $business))
            ->assertForbidden();

        // UMKM lain dan pelanggan juga tidak bisa.
        $this->actingAs(User::factory()->umkm()->create())
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertForbidden();

        // Admin tanpa izin verifikasi tidak bisa.
        $this->actingAs(User::factory()->admin()->create(['admin_permissions' => ['moderation']]))
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertForbidden();

        // Tamu diarahkan ke login.
        auth()->logout();
        $this->patch(route('admin.businesses.approve-changes', $business))
            ->assertRedirect(route('login'));

        $business->refresh();
        $this->assertSame('111222333', $business->payment_account_number);
        $this->assertSame('999888777', $business->pending_profile_changes['payment_account_number'] ?? null);
    }

    public function test_approve_or_reject_changes_without_pending_returns_error(): void
    {
        $admin = User::factory()->admin()->create();
        $business = $this->approvedBusiness();

        $this->actingAs($admin)
            ->patch(route('admin.businesses.approve-changes', $business))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->patch(route('admin.businesses.reject-changes', $business))
            ->assertRedirect()
            ->assertSessionHas('error');

        $business->refresh();
        $this->assertSame(BusinessProfile::STATUS_APPROVED, $business->status);
        $this->assertSame('111222333', $business->payment_account_number);
        $this->assertNull($business->pending_profile_changes);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\BusinessSanction;
use App\Models\Category;
use App\Models\OrderBusiness;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function index(Request $request): View
    {
        $businesses = BusinessProfile::query()
            ->with(['user', 'category'])
            ->withCount(['products', 'sanctions', 'reports'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q').'%'))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.businesses.index', [
            'businesses' => $businesses,
            'status' => $request->string('status')->toString(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function show(BusinessProfile $business): View
    {
        $business->load([
            'user',
            'category',
            'sanctions.admin',
            'products' => fn ($q) => $q->with(['category', 'primaryImage', 'variants'])->latest()->take(6),
        ]);
        $business->loadCount(['products', 'reviews', 'orderParts']);

        $pending = $business->pending_profile_changes ?? [];
        $pendingCategory = null;

        if (is_array($pending) && array_key_exists('category_id', $pending) && $pending['category_id'] !== null) {
            $pendingCategory = Category::query()->find($pending['category_id']);
        }

        return view('admin.businesses.show', [
            'business' => $business,
            'pendingCategory' => $pendingCategory,
        ]);
    }

    public function approve(BusinessProfile $business): RedirectResponse
    {
        $updates = [
            'status' => BusinessProfile::STATUS_APPROVED,
            'rejection_reason' => null,
            'suspension_reason' => null,
            'suspended_at' => null,
            'approved_at' => $business->approved_at ?? now(),
        ];

        $oldQrisImage = $business->payment_qris_image;
        $updates = [...$updates, ...$this->pendingProfileUpdates($business)];

        $business->update($updates);

        if (array_key_exists('payment_qris_image', $updates)) {
            $this->deleteQrisImageIfUnreferenced($oldQrisImage);
        }

        $business->user?->notify(new SystemNotification(
            'Usaha Anda sudah diverifikasi',
            $business->name.' kini tampil di katalog RANAYA. Anda sudah bisa menerima pesanan.',
            route('umkm.dashboard'),
            'badge-check',
        ));

        return back()->with('success', "Usaha {$business->name} diverifikasi.");
    }

    public function approveChanges(BusinessProfile $business): RedirectResponse
    {
        $pending = $business->pending_profile_changes ?? [];

        if (! is_array($pending) || $pending === []) {
            return back()->with('error', 'Tidak ada perubahan profil yang menunggu persetujuan.');
        }

        $oldQrisImage = $business->payment_qris_image;
        $updates = $this->pendingProfileUpdates($business);

        $business->update($updates);

        if (array_key_exists('payment_qris_image', $updates)) {
            $this->deleteQrisImageIfUnreferenced($oldQrisImage);
        }

        $business->user?->notify(new SystemNotification(
            'Perubahan profil disetujui',
            'Perubahan identitas/rekening/QRIS '.$business->name.' sudah disetujui admin dan kini berlaku untuk pesanan baru.',
            route('umkm.settings.edit'),
            'badge-check',
        ));

        return back()->with('success', "Perubahan profil {$business->name} disetujui dan sudah berlaku.");
    }

    public function rejectChanges(Request $request, BusinessProfile $business): RedirectResponse
    {
        $pending = $business->pending_profile_changes ?? [];

        if (! is_array($pending) || $pending === []) {
            return back()->with('error', 'Tidak ada perubahan profil yang menunggu persetujuan.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ], [], ['rejection_reason' => 'alasan penolakan']);

        $pendingQrisImage = $pending['payment_qris_image'] ?? null;

        $business->update(['pending_profile_changes' => null]);

        if (is_string($pendingQrisImage) && $pendingQrisImage !== '' && $pendingQrisImage !== $business->payment_qris_image) {
            $this->deleteQrisImageIfUnreferenced($pendingQrisImage);
        }

        $reason = filled($validated['rejection_reason'] ?? null) ? ' Alasan: '.$validated['rejection_reason'] : '';

        $business->user?->notify(new SystemNotification(
            'Perubahan profil ditolak',
            'Perubahan identitas/rekening/QRIS '.$business->name.' ditolak admin.'.$reason.' Data aktif Anda tidak berubah.',
            route('umkm.settings.edit'),
            'circle-alert',
        ));

        return back()->with('success', "Perubahan profil {$business->name} ditolak. Data aktif tidak berubah.");
    }

    /**
     * Build the attribute updates that apply pending_profile_changes.
     * Returns an empty array when there is nothing pending.
     *
     * @return array<string, mixed>
     */
    private function pendingProfileUpdates(BusinessProfile $business): array
    {
        $pending = $business->pending_profile_changes ?? [];

        if (! is_array($pending) || $pending === []) {
            return [];
        }

        $updates = [];

        foreach (['name', 'category_id', 'payment_provider', 'payment_account_number', 'payment_account_holder'] as $field) {
            if (array_key_exists($field, $pending)) {
                $updates[$field] = $pending[$field];
            }
        }

        if (! empty($pending['payment_qris_image'])) {
            $updates['payment_qris_image'] = $pending['payment_qris_image'];
        }

        $updates['pending_profile_changes'] = null;

        return $updates;
    }

    /**
     * Delete a QRIS image only when nothing references it anymore.
     * Order snapshots (order_businesses.payment_qris_image) and other
     * businesses' active QRIS images keep the file alive, so running
     * orders never lose the QRIS they were placed with.
     */
    private function deleteQrisImageIfUnreferenced(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $referencedByOrder = OrderBusiness::query()
            ->where('payment_qris_image', $path)
            ->exists();

        if ($referencedByOrder) {
            return;
        }

        $referencedByBusiness = BusinessProfile::query()
            ->where('payment_qris_image', $path)
            ->exists();

        if ($referencedByBusiness) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    public function reject(Request $request, BusinessProfile $business): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
        ], ['rejection_reason' => 'alasan penolakan']);

        $business->update([
            'status' => BusinessProfile::STATUS_REJECTED,
            'rejection_reason' => $validated['rejection_reason'],
            'approved_at' => null,
        ]);

        $business->user?->notify(new SystemNotification(
            'Pendaftaran usaha ditolak',
            'Verifikasi '.$business->name.' ditolak: '.$validated['rejection_reason'].'. Perbarui profil usaha lalu simpan untuk mengirim ulang.',
            route('umkm.settings.edit'),
            'circle-alert',
        ));

        return back()->with('success', "Usaha {$business->name} ditolak. Alasan sudah dicatat.");
    }

    public function suspend(Request $request, BusinessProfile $business): RedirectResponse
    {
        abort_if($business->isSuspended(), 422, 'Usaha ini sudah ditangguhkan.');

        $validated = $request->validate([
            'suspension_reason' => ['required', 'string', 'max:1000'],
        ], [
            'suspension_reason.required' => 'Alasan penangguhan wajib diisi.',
        ], ['suspension_reason' => 'alasan penangguhan']);

        DB::transaction(function () use ($business, $request, $validated): void {
            $business->update([
                'status' => BusinessProfile::STATUS_SUSPENDED,
                'suspension_reason' => $validated['suspension_reason'],
                'suspended_at' => now(),
            ]);

            BusinessSanction::create([
                'business_id' => $business->id,
                'admin_id' => $request->user()->id,
                'type' => BusinessSanction::TYPE_SUSPEND,
                'reason' => $validated['suspension_reason'],
            ]);
        });

        $business->user?->notify(new SystemNotification(
            'Usaha Anda ditangguhkan',
            $business->name.' ditangguhkan: '.$validated['suspension_reason'],
            route('umkm.dashboard'),
            'shield-alert',
        ));

        return back()->with('success', "Usaha {$business->name} ditangguhkan.");
    }

    public function reactivate(Request $request, BusinessProfile $business): RedirectResponse
    {
        abort_unless($business->isSuspended(), 422, 'Usaha ini tidak sedang ditangguhkan.');

        DB::transaction(function () use ($business, $request): void {
            $business->update([
                'status' => BusinessProfile::STATUS_APPROVED,
                'suspension_reason' => null,
                'suspended_at' => null,
            ]);

            BusinessSanction::create([
                'business_id' => $business->id,
                'admin_id' => $request->user()->id,
                'type' => BusinessSanction::TYPE_UNSUSPEND,
                'reason' => 'Penangguhan dicabut oleh admin.',
            ]);
        });

        $business->user?->notify(new SystemNotification(
            'Usaha Anda aktif kembali',
            $business->name.' sudah aktif kembali dan siap menerima pesanan.',
            route('umkm.dashboard'),
            'badge-check',
        ));

        return back()->with('success', "Usaha {$business->name} aktif kembali.");
    }
}

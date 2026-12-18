<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('umkm.settings', [
            'business' => $request->user()->businessProfile()->firstOrFail(),
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $validated = $request->validate([
            'owner_name' => ['nullable', 'string', 'max:100'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:1500'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:30'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'payment_provider' => ['nullable', 'string', 'max:100'],
            'payment_account_number' => ['nullable', 'string', 'max:50'],
            'payment_account_holder' => ['nullable', 'string', 'max:100'],
            'payment_qris_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'saran_harga_aktif' => ['nullable', 'boolean'],
            'target_margin' => ['required', 'integer', 'min:1', 'max:100'],
            'is_on_holiday' => ['nullable', 'boolean'],
            'holiday_note' => ['nullable', 'string', 'max:255'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi agar customer bisa menghubungi usaha.',
            'target_margin.max' => 'Target margin maksimal 100%.',
            'latitude.between' => 'Latitude harus antara -90 dan 90.',
            'longitude.between' => 'Longitude harus antara -180 dan 180.',
            'latitude.required_with' => 'Lengkapi latitude dan longitude bersama-sama.',
            'longitude.required_with' => 'Lengkapi latitude dan longitude bersama-sama.',
        ], [
            'name' => 'nama usaha',
            'category_id' => 'kategori usaha',
            'description' => 'deskripsi usaha',
            'address' => 'alamat',
            'city' => 'kota',
            'phone' => 'nomor HP',
            'photo' => 'foto usaha',
            'payment_provider' => 'bank atau e-wallet',
            'payment_account_number' => 'nomor rekening',
            'payment_account_holder' => 'nama pemilik rekening',
            'payment_qris_image' => 'gambar QRIS',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
            'target_margin' => 'target margin',
        ]);

        $attributes = [
            'description' => $validated['description'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => normalize_city($validated['city']),
            'phone' => $validated['phone'],
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'saran_harga_aktif' => $request->boolean('saran_harga_aktif'),
            'target_margin' => $validated['target_margin'],
            'is_on_holiday' => $request->boolean('is_on_holiday'),
            'holiday_note' => $validated['holiday_note'] ?? null,
        ];

        $sensitiveFields = [
            'name' => $validated['name'],
            'category_id' => (int) $validated['category_id'],
            'payment_provider' => $validated['payment_provider'] ?? null,
            'payment_account_number' => $validated['payment_account_number'] ?? null,
            'payment_account_holder' => $validated['payment_account_holder'] ?? null,
        ];

        $hasSensitiveChange = $sensitiveFields['name'] !== $business->name
            || $sensitiveFields['category_id'] !== (int) $business->category_id
            || $sensitiveFields['payment_provider'] !== $business->payment_provider
            || $sensitiveFields['payment_account_number'] !== $business->payment_account_number
            || $sensitiveFields['payment_account_holder'] !== $business->payment_account_holder
            || $request->hasFile('payment_qris_image');

        if ($request->hasFile('photo')) {
            if ($business->photo) {
                Storage::disk('public')->delete($business->photo);
            }

            $attributes['photo'] = $request->file('photo')->store('businesses', 'public');
        }

        if ($business->isApproved() && $hasSensitiveChange) {
            $pending = $business->pending_profile_changes ?? [];
            $pending['name'] = $sensitiveFields['name'];
            $pending['category_id'] = $sensitiveFields['category_id'];
            $pending['payment_provider'] = $sensitiveFields['payment_provider'];
            $pending['payment_account_number'] = $sensitiveFields['payment_account_number'];
            $pending['payment_account_holder'] = $sensitiveFields['payment_account_holder'];

            if ($request->hasFile('payment_qris_image')) {
                if (! empty($pending['payment_qris_image'])) {
                    Storage::disk('public')->delete($pending['payment_qris_image']);
                }
                $pending['payment_qris_image'] = $request->file('payment_qris_image')->store('payment-qris', 'public');
            }

            $attributes['pending_profile_changes'] = $pending;
        } else {
            $attributes = [...$attributes, ...$sensitiveFields];

            if ($request->hasFile('payment_qris_image')) {
                if ($business->payment_qris_image) {
                    Storage::disk('public')->delete($business->payment_qris_image);
                }

                $attributes['payment_qris_image'] = $request->file('payment_qris_image')->store('payment-qris', 'public');
            }
        }

        if ($business->status === 'rejected') {
            $attributes['status'] = 'pending';
            $attributes['rejection_reason'] = null;
        }

        $business->update($attributes);

        $ownerUpdates = array_filter([
            'name' => filled($validated['owner_name'] ?? null) ? $validated['owner_name'] : null,
            'phone' => filled($validated['owner_phone'] ?? null) ? $validated['owner_phone'] : null,
        ], fn ($value): bool => $value !== null);

        if ($ownerUpdates !== []) {
            $request->user()->update($ownerUpdates);
        }

        if ($business->isApproved() && $hasSensitiveChange) {
            User::query()->where('role', User::ROLE_ADMIN)->each(function (User $admin) use ($business): void {
                $admin->notify(new SystemNotification(
                    'Perubahan rekening/identitas '.$business->name,
                    $business->name.' mengajukan perubahan identitas/rekening/QRIS. Periksa dan setujui di halaman Verifikasi UMKM.',
                    route('admin.businesses.show', $business),
                    'shield-alert',
                ));
            });

            return redirect()->route('umkm.settings.edit')->with('success', 'Profil non-sensitif diperbarui. Perubahan identitas/rekening/QRIS menunggu re-verifikasi admin sebelum berlaku untuk pesanan baru.');
        }

        return redirect()->route('umkm.settings.edit')->with('success', 'Profil usaha diperbarui.');
    }
}

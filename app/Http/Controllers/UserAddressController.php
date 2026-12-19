<?php

namespace App\Http\Controllers;

use App\Models\UserAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserAddressController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'recipient_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:60'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'is_default' => ['nullable', 'boolean'],
        ], [], [
            'label' => 'label alamat',
            'recipient_name' => 'nama penerima',
            'phone' => 'nomor HP',
            'address' => 'alamat lengkap',
            'city' => 'kota',
        ]);

        $user = $request->user();

        if ($user->addresses()->count() >= 10) {
            return back()->withInput()->withErrors([
                'label' => 'Maksimal 10 alamat tersimpan. Hapus alamat lama sebelum menambah yang baru.',
            ]);
        }

        $isDefault = $request->boolean('is_default') || ! $user->addresses()->exists();

        DB::transaction(function () use ($user, $validated, $isDefault): void {
            if ($isDefault) {
                $user->addresses()->update(['is_default' => false]);
            }

            $address = $user->addresses()->create([
                'label' => $validated['label'],
                'recipient_name' => $validated['recipient_name'],
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'city' => normalize_city($validated['city']),
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'is_default' => $isDefault,
            ]);

            if ($isDefault) {
                $user->update(['default_address' => $address->formattedFullAddress()]);
            }
        });

        return ($request->input('redirect_to') === 'checkout'
            ? redirect()->route('checkout.index')
            : back()
        )->with('success', 'Alamat baru berhasil disimpan.');
    }

    public function update(Request $request, UserAddress $address): RedirectResponse
    {
        abort_unless($address->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'recipient_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:60'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'is_default' => ['nullable', 'boolean'],
        ], [], [
            'label' => 'label alamat',
            'recipient_name' => 'nama penerima',
            'phone' => 'nomor HP',
            'address' => 'alamat lengkap',
            'city' => 'kota',
        ]);

        $user = $request->user();
        $isDefault = $request->boolean('is_default') || $address->is_default;

        DB::transaction(function () use ($user, $address, $validated, $isDefault): void {
            if ($isDefault) {
                $user->addresses()->update(['is_default' => false]);
            }

            $address->update([
                'label' => $validated['label'],
                'recipient_name' => $validated['recipient_name'],
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'city' => normalize_city($validated['city']),
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'is_default' => $isDefault,
            ]);

            if ($isDefault) {
                $user->update(['default_address' => $address->fresh()->formattedFullAddress()]);
            }
        });

        return back()->with('success', 'Alamat berhasil diperbarui.');
    }

    public function setDefault(Request $request, UserAddress $address): RedirectResponse
    {
        abort_unless($address->user_id === $request->user()->id, 403);

        DB::transaction(function () use ($request, $address): void {
            $request->user()->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
            $request->user()->update(['default_address' => $address->formattedFullAddress()]);
        });

        return back()->with('success', 'Alamat utama diperbarui.');
    }

    public function destroy(Request $request, UserAddress $address): RedirectResponse
    {
        abort_unless($address->user_id === $request->user()->id, 403);

        $wasDefault = $address->is_default;
        $address->delete();

        if ($wasDefault) {
            $next = $request->user()->addresses()->first();

            if ($next) {
                $next->update(['is_default' => true]);
                $request->user()->update(['default_address' => $next->formattedFullAddress()]);
            } else {
                $request->user()->update(['default_address' => null]);
            }
        }

        return back()->with('success', 'Alamat dihapus.');
    }
}

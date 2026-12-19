<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VoucherController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $vouchers = $business->vouchers()->latest()->paginate(12);

        $annualEvents = Voucher::query()
            ->whereNull('business_id')
            ->where('is_active', true)
            ->withCount('participatingBusinesses')
            ->latest()
            ->get()
            ->filter(fn (Voucher $v): bool => $v->isAvailable())
            ->values();

        $participatingEventIds = DB::table('event_voucher_participants')
            ->where('business_id', $business->id)
            ->pluck('voucher_id')
            ->all();

        return view('umkm.vouchers.index', [
            'business' => $business,
            'vouchers' => $vouchers,
            'annualEvents' => $annualEvents,
            'participatingEventIds' => $participatingEventIds,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($business->canSell(), 403, 'Usaha Anda belum aktif untuk membuat voucher.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:vouchers,code'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in([Voucher::TYPE_FIXED, Voucher::TYPE_PERCENT, Voucher::TYPE_FREE_SHIPPING])],
            'value' => [
                Rule::requiredIf(fn () => $request->input('type') !== Voucher::TYPE_FREE_SHIPPING),
                'nullable',
                'numeric',
                'min:0',
            ],
            'min_order' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:today'],
        ], [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.max' => 'Kode voucher maksimal 40 karakter.',
            'code.unique' => 'Kode voucher sudah digunakan.',
            'code.alpha_dash' => 'Kode voucher hanya boleh huruf, angka, strip, dan garis bawah.',
            'name.required' => 'Nama promo wajib diisi.',
            'name.max' => 'Nama promo maksimal 120 karakter.',
            'type.required' => 'Pilih jenis diskon voucher.',
            'type.in' => 'Jenis diskon voucher tidak valid.',
            'value.required' => 'Nilai diskon wajib diisi untuk jenis diskon ini.',
            'value.numeric' => 'Nilai diskon harus berupa angka.',
            'value.min' => 'Nilai diskon tidak boleh negatif.',
            'min_order.numeric' => 'Minimal belanja harus berupa angka.',
            'min_order.min' => 'Minimal belanja tidak boleh negatif.',
            'max_discount.numeric' => 'Batas maksimal diskon harus berupa angka.',
            'max_discount.min' => 'Batas maksimal diskon tidak boleh negatif.',
            'usage_limit.integer' => 'Batas penggunaan harus bilangan bulat.',
            'usage_limit.min' => 'Batas penggunaan minimal 1.',
            'per_user_limit.integer' => 'Batas per pengguna harus bilangan bulat.',
            'per_user_limit.min' => 'Batas per pengguna minimal 1.',
            'starts_at.date' => 'Tanggal mulai tidak valid.',
            'ends_at.date' => 'Tanggal berakhir tidak valid.',
            'ends_at.after' => 'Tanggal berakhir harus setelah hari ini.',
        ], [
            'code' => 'kode voucher',
            'name' => 'nama promo',
            'type' => 'jenis diskon',
            'value' => 'nilai diskon',
            'min_order' => 'minimal belanja',
            'max_discount' => 'batas maksimal diskon',
            'usage_limit' => 'batas penggunaan',
            'per_user_limit' => 'batas per pengguna',
            'starts_at' => 'tanggal mulai',
            'ends_at' => 'tanggal berakhir',
        ]);

        if ($validated['type'] !== Voucher::TYPE_FREE_SHIPPING && (float) ($validated['value'] ?? 0) < 1) {
            return back()->withInput()->withErrors(['value' => 'Nilai diskon harus minimal 1.']);
        }

        if ($validated['type'] === Voucher::TYPE_PERCENT && (float) ($validated['value'] ?? 0) > 100) {
            return back()->withInput()->withErrors(['value' => 'Persentase diskon maksimal 100%.']);
        }

        $business->vouchers()->create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'type' => $validated['type'],
            'value' => (float) ($validated['value'] ?? 0),
            'min_order' => $validated['min_order'] ?? 0,
            'max_discount' => $validated['type'] === Voucher::TYPE_PERCENT ? ($validated['max_discount'] ?? null) : null,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'per_user_limit' => array_key_exists('per_user_limit', $validated) ? $validated['per_user_limit'] : 1,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', 'Voucher toko berhasil dibuat.');
    }

    public function update(Request $request, Voucher $voucher): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($voucher->business_id === $business->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'min_order' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'ends_at' => ['nullable', 'date'],
        ], [
            'name.required' => 'Nama promo wajib diisi.',
            'name.max' => 'Nama promo maksimal 120 karakter.',
            'value.numeric' => 'Nilai diskon harus berupa angka.',
            'value.min' => 'Nilai diskon tidak boleh negatif.',
            'min_order.numeric' => 'Minimal belanja harus berupa angka.',
            'min_order.min' => 'Minimal belanja tidak boleh negatif.',
            'max_discount.numeric' => 'Batas maksimal diskon harus berupa angka.',
            'max_discount.min' => 'Batas maksimal diskon tidak boleh negatif.',
            'usage_limit.integer' => 'Batas penggunaan harus bilangan bulat.',
            'usage_limit.min' => 'Batas penggunaan minimal 1.',
            'per_user_limit.integer' => 'Batas per pengguna harus bilangan bulat.',
            'per_user_limit.min' => 'Batas per pengguna minimal 1.',
            'ends_at.date' => 'Tanggal berakhir tidak valid.',
        ], [
            'name' => 'nama promo',
            'value' => 'nilai diskon',
            'min_order' => 'minimal belanja',
            'max_discount' => 'batas maksimal diskon',
            'usage_limit' => 'batas penggunaan',
            'per_user_limit' => 'batas per pengguna',
            'ends_at' => 'tanggal berakhir',
        ]);

        if ($voucher->type === Voucher::TYPE_PERCENT && (float) ($validated['value'] ?? $voucher->value) > 100) {
            return back()->withInput()->withErrors(['value' => 'Persentase diskon maksimal 100%.']);
        }

        $updates = [
            'name' => $validated['name'],
            'value' => $request->has('value') && $validated['value'] !== null ? (float) $validated['value'] : $voucher->value,
        ];

        if ($request->has('min_order')) {
            $updates['min_order'] = $validated['min_order'] ?? 0;
        }

        if ($request->has('max_discount')) {
            $updates['max_discount'] = $voucher->type === Voucher::TYPE_PERCENT ? $validated['max_discount'] : null;
        }

        if ($request->has('usage_limit')) {
            $updates['usage_limit'] = $validated['usage_limit'];
        }

        if ($request->has('per_user_limit')) {
            $updates['per_user_limit'] = $validated['per_user_limit'];
        }

        if ($request->has('ends_at')) {
            $updates['ends_at'] = $validated['ends_at'];
        }

        $voucher->update($updates);

        return back()->with('success', "Voucher {$voucher->code} diperbarui.");
    }

    public function toggle(Request $request, Voucher $voucher): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($voucher->business_id === $business->id, 403);

        $voucher->update(['is_active' => ! $voucher->is_active]);

        return back()->with('success', 'Status voucher diperbarui.');
    }

    public function destroy(Request $request, Voucher $voucher): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($voucher->business_id === $business->id, 403);

        if ($voucher->used_count > 0) {
            $voucher->update(['is_active' => false]);

            return back()->with('success', "Voucher {$voucher->code} pernah dipakai, sehingga dinonaktifkan agar riwayat pesanan tetap utuh.");
        }

        $voucher->delete();

        return back()->with('success', "Voucher {$voucher->code} dihapus.");
    }

    public function toggleEventParticipation(Request $request, Voucher $voucher): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($business->canSell(), 403, 'Usaha Anda belum aktif untuk mengikuti event.');
        abort_unless($voucher->business_id === null && $voucher->is_active, 404);

        $alreadyJoined = $voucher->participatingBusinesses()->where('business_id', $business->id)->exists();

        if ($alreadyJoined) {
            $voucher->participatingBusinesses()->detach($business->id);

            return back()->with('success', "Toko Anda keluar dari event \"{$voucher->event_title}\".");
        }

        $voucher->participatingBusinesses()->attach($business->id);

        return back()->with('success', "Toko Anda kini berpartisipasi di event \"{$voucher->event_title}\" ({$voucher->code}).");
    }
}

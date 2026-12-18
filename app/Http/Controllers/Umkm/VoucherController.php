<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VoucherController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $vouchers = $business->vouchers()->latest()->paginate(12);

        return view('umkm.vouchers.index', [
            'business' => $business,
            'vouchers' => $vouchers,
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
            'ends_at' => ['nullable', 'date', 'after:today'],
        ], [
            'code.unique' => 'Kode voucher sudah digunakan.',
            'code.alpha_dash' => 'Kode voucher hanya boleh huruf, angka, strip, dan garis bawah.',
        ], [
            'code' => 'kode voucher',
            'name' => 'nama promo',
            'type' => 'jenis diskon',
            'value' => 'nilai diskon',
            'min_order' => 'minimal belanja',
        ]);

        if ($validated['type'] !== Voucher::TYPE_FREE_SHIPPING && (float) ($validated['value'] ?? 0) < 1) {
            return back()->withInput()->withErrors(['value' => 'Nilai diskon harus minimal 1.']);
        }

        $business->vouchers()->create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'type' => $validated['type'],
            'value' => (float) ($validated['value'] ?? 0),
            'min_order' => $validated['min_order'] ?? 0,
            'max_discount' => $validated['max_discount'] ?? null,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', 'Voucher toko berhasil dibuat.');
    }

    public function toggle(Request $request, Voucher $voucher): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($voucher->business_id === $business->id, 403);

        $voucher->update(['is_active' => ! $voucher->is_active]);

        return back()->with('success', 'Status voucher diperbarui.');
    }
}

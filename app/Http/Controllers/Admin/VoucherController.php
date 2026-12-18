<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VoucherController extends Controller
{
    public function index(): View
    {
        $events = Voucher::query()
            ->whereNull('business_id')
            ->withCount('participatingBusinesses')
            ->latest()
            ->paginate(12);

        return view('admin.vouchers.index', [
            'vouchers' => $events,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'event_title' => ['required_without:name', 'nullable', 'string', 'max:120'],
            'event_tagline' => ['nullable', 'string', 'max:200'],
            'event_badge' => ['nullable', 'string', 'max:40'],
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:vouchers,code'],
            'name' => ['required_without:event_title', 'nullable', 'string', 'max:120'],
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
            'code.unique' => 'Kode promo event sudah digunakan.',
            'code.alpha_dash' => 'Kode promo hanya boleh huruf, angka, strip, dan garis bawah.',
        ], [
            'event_title' => 'nama event tahunan',
            'code' => 'kode promo event',
            'name' => 'judul promo',
            'type' => 'jenis promo',
            'value' => 'nilai diskon',
            'min_order' => 'minimal belanja',
        ]);

        if ($validated['type'] !== Voucher::TYPE_FREE_SHIPPING && (float) ($validated['value'] ?? 0) < 1) {
            return back()->withInput()->withErrors(['value' => 'Nilai diskon harus minimal 1.']);
        }

        if ($validated['type'] === Voucher::TYPE_PERCENT && (float) ($validated['value'] ?? 0) > 100) {
            return back()->withInput()->withErrors(['value' => 'Persentase diskon maksimal 100%.']);
        }

        $eventTitle = trim((string) ($validated['event_title'] ?? '')) ?: trim((string) $validated['name']);
        $promoName = trim((string) ($validated['name'] ?? '')) ?: $eventTitle;

        $voucher = Voucher::create([
            'business_id' => null,
            'is_event' => true,
            'event_title' => $eventTitle,
            'event_tagline' => $validated['event_tagline'] ?? null,
            'event_badge' => ($validated['event_badge'] ?? null) ?: 'EVENT TAHUNAN',
            'code' => strtoupper(trim($validated['code'])),
            'name' => $promoName,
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

        return back()->with('success', "Campaign event besar \"{$voucher->event_title}\" ({$voucher->code}) dipublikasikan.");
    }

    public function toggle(Voucher $voucher): RedirectResponse
    {
        abort_unless($voucher->business_id === null, 403);

        $voucher->update(['is_active' => ! $voucher->is_active]);

        return back()->with('success', 'Status campaign event diperbarui.');
    }

    public function destroy(Voucher $voucher): RedirectResponse
    {
        abort_unless($voucher->business_id === null, 403);

        $title = $voucher->event_title ?: $voucher->code;
        $voucher->delete();

        return back()->with('success', "Campaign event {$title} dihapus.");
    }
}

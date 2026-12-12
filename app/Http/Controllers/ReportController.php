<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\Report;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_id' => ['required', 'exists:business_profiles,id'],
            'order_id' => ['nullable', 'exists:orders,id'],
            'reason' => ['required', Rule::in(array_keys(Report::reasonLabels()))],
            'description' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Pilih alasan laporan.',
            'description.required' => 'Ceritakan masalah yang Anda alami.',
            'description.max' => 'Deskripsi laporan maksimal 1.000 karakter.',
        ], [
            'reason' => 'alasan laporan',
            'description' => 'deskripsi laporan',
        ]);

        $business = BusinessProfile::query()->findOrFail($validated['business_id']);

        $alreadyOpen = Report::query()
            ->where('user_id', $request->user()->id)
            ->where('business_id', $business->id)
            ->open()
            ->exists();

        if ($alreadyOpen) {
            throw ValidationException::withMessages([
                'description' => 'Anda masih memiliki laporan yang sedang diproses untuk usaha ini.',
            ]);
        }

        if (! empty($validated['order_id'])) {
            $order = Order::query()->findOrFail($validated['order_id']);

            $belongsToCustomer = $order->user_id === $request->user()->id;
            $hasBusinessPart = $order->orderBusinesses()->where('business_id', $business->id)->exists();

            if (! $belongsToCustomer || ! $hasBusinessPart) {
                throw ValidationException::withMessages([
                    'order_id' => 'Pesanan yang dipilih tidak terkait dengan usaha ini.',
                ]);
            }
        }

        $report = Report::create([
            'user_id' => $request->user()->id,
            'business_id' => $business->id,
            'order_id' => $validated['order_id'] ?? null,
            'reason' => $validated['reason'],
            'description' => $validated['description'],
            'status' => Report::STATUS_NEW,
        ]);

        $business->user?->notify(new SystemNotification(
            'Laporan baru masuk',
            'Ada laporan terhadap usaha Anda dengan alasan '.Report::reasonLabels()[$validated['reason']].'. Admin akan meninjau.',
            route('umkm.dashboard'),
            'flag',
        ));

        $admins = User::query()->where('role', User::ROLE_ADMIN)->get();

        foreach ($admins as $admin) {
            $admin->notify(new SystemNotification(
                'Laporan customer baru',
                'Laporan terhadap '.$business->name.' perlu ditinjau.',
                route('admin.reports.show', $report),
                'flag',
            ));
        }

        return back()->with('success', 'Laporan diterima. Admin RANAYA akan meninjau laporan Anda.');
    }
}

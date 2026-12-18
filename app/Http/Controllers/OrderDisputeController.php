<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderDisputeController extends Controller
{
    public function store(Request $request, Order $order, OrderBusiness $part): RedirectResponse
    {
        Gate::authorize('view', $order);
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($part->order_id === $order->id, 404);
        abort_unless(
            in_array($part->status, [Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_COMPLETED], true),
            422,
            'Komplain hanya dapat diajukan untuk pesanan yang diproses, dikirim, atau selesai.'
        );

        if ($part->status === Order::STATUS_PROCESSING && $part->payment_status !== OrderBusiness::PAYMENT_PAID) {
            abort(422, 'Bagian pesanan belum dibayar.');
        }

        $alreadyOpen = OrderDispute::query()
            ->where('order_business_id', $part->id)
            ->whereIn('status', [OrderDispute::STATUS_OPEN, OrderDispute::STATUS_SELLER_RESPONDED])
            ->exists();

        if ($alreadyOpen) {
            return back()->with('error', 'Komplain untuk bagian pesanan ini masih aktif ditinjau.');
        }

        $validated = $request->validate([
            'reason' => ['required', Rule::in(array_keys(OrderDispute::reasonLabels()))],
            'description' => ['required', 'string', 'min:10', 'max:1500'],
            'resolution_type' => ['required', Rule::in(['refund', 'replace'])],
            'refund_method' => ['nullable', Rule::in([OrderDispute::REFUND_METHOD_BANK, OrderDispute::REFUND_METHOD_EWALLET])],
            'refund_provider' => ['nullable', 'string', 'max:80'],
            'refund_account_number' => ['nullable', 'string', 'max:60'],
            'refund_account_holder' => ['nullable', 'string', 'max:120'],
            'evidence' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'description.min' => 'Jelaskan kendala minimal 10 karakter.',
        ], [
            'reason' => 'alasan komplain',
            'description' => 'penjelasan kendala',
            'resolution_type' => 'solusi yang diharapkan',
            'evidence' => 'foto bukti',
        ]);

        $evidencePath = $request->hasFile('evidence')
            ? $request->file('evidence')->store('dispute-evidence', 'local')
            : null;

        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'order_business_id' => $part->id,
            'user_id' => $request->user()->id,
            'business_id' => $part->business_id,
            'reason' => $validated['reason'],
            'description' => $validated['description'],
            'evidence_path' => $evidencePath,
            'resolution_type' => $validated['resolution_type'],
            'refund_amount' => $validated['resolution_type'] === 'refund' ? $order->payableSubtotalForPart($part) : null,
            'refund_method' => $validated['refund_method'] ?? null,
            'refund_provider' => $validated['refund_provider'] ?? null,
            'refund_account_number' => $validated['refund_account_number'] ?? null,
            'refund_account_holder' => $validated['refund_account_holder'] ?? null,
            'status' => OrderDispute::STATUS_OPEN,
        ]);

        $part->business?->user?->notify(new SystemNotification(
            'Komplain baru pada pesanan '.$order->code,
            $request->user()->name.' mengajukan komplain: '.$dispute->reasonLabel().'. Segera berikan tanggapan.',
            route('umkm.orders.show', $order),
            'alert-triangle',
        ));

        User::query()->where('role', User::ROLE_ADMIN)->each(function (User $admin) use ($order, $dispute): void {
            $admin->notify(new SystemNotification(
                'Sengketa pesanan '.$order->code,
                'Komplain baru dibuka: '.$dispute->reasonLabel().'.',
                route('admin.disputes.index'),
                'shield-alert',
            ));
        });

        return back()->with('success', 'Komplain diajukan. UMKM dan admin RANAYA akan meninjaunya.');
    }

    public function showEvidence(Request $request, OrderDispute $dispute): StreamedResponse
    {
        $user = $request->user();
        $isOwner = $dispute->user_id === $user->id;
        $isBusinessOwner = $user->businessProfile !== null
            && $dispute->business_id === $user->businessProfile->id;

        abort_unless($user->isAdmin() || $isOwner || $isBusinessOwner, 403);
        abort_unless(filled($dispute->evidence_path), 404);

        $path = $dispute->evidence_path;
        $disk = Storage::disk('local');

        if (! $disk->exists($path) && Storage::disk('public')->exists($path)) {
            $disk = Storage::disk('public');
        }

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Disposition' => 'inline; filename="bukti-komplain-'.$dispute->id.'.'.pathinfo($path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

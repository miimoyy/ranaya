<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\PayoutRequest;
use App\Models\WalletTransaction;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PayoutController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = trim($request->string('q')->toString());

        $payouts = PayoutRequest::query()
            ->with(['business', 'processor'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(fn ($inner) => $inner
                    ->where('bank_name', 'like', $term)
                    ->orWhere('account_holder', 'like', $term)
                    ->orWhereHas('business', fn ($b) => $b->where('name', 'like', $term)));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.payouts.index', [
            'payouts' => $payouts,
            'status' => $status,
            'search' => $search,
            'counts' => [
                'all' => PayoutRequest::query()->count(),
                'pending' => PayoutRequest::query()->where('status', PayoutRequest::STATUS_PENDING)->count(),
                'approved' => PayoutRequest::query()->where('status', PayoutRequest::STATUS_APPROVED)->count(),
                'rejected' => PayoutRequest::query()->where('status', PayoutRequest::STATUS_REJECTED)->count(),
            ],
        ]);
    }

    public function approve(Request $request, PayoutRequest $payout): RedirectResponse
    {
        abort_unless($payout->status === PayoutRequest::STATUS_PENDING, 422, 'Pengajuan sudah diproses.');

        $payout->update([
            'status' => PayoutRequest::STATUS_APPROVED,
            'processed_by' => $request->user()->id,
            'processed_at' => now(),
            'admin_note' => $request->string('admin_note')->toString() ?: 'Dana telah ditransfer.',
        ]);

        AuditLog::record('payout.approved', $payout, ['amount' => $payout->amount]);

        $payout->business?->user?->notify(new SystemNotification(
            'Pencairan dana disetujui',
            'Dana sebesar '.rupiah($payout->amount).' telah ditransfer ke '.$payout->bank_name.' '.$payout->account_number.'.',
            route('umkm.wallet.index'),
            'check-circle-2',
        ));

        return back()->with('success', 'Pencairan dana ditandai berhasil ditransfer.');
    }

    public function reject(Request $request, PayoutRequest $payout): RedirectResponse
    {
        abort_unless($payout->status === PayoutRequest::STATUS_PENDING, 422, 'Pengajuan sudah diproses.');

        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'max:300'],
        ], [], ['admin_note' => 'alasan penolakan']);

        DB::transaction(function () use ($payout, $request, $validated): void {
            $business = BusinessProfile::query()->lockForUpdate()->findOrFail($payout->business_id);
            $newBalance = (float) $business->available_balance + (float) $payout->amount;

            $business->update(['available_balance' => $newBalance]);

            $payout->update([
                'status' => PayoutRequest::STATUS_REJECTED,
                'admin_note' => $validated['admin_note'],
                'processed_by' => $request->user()->id,
                'processed_at' => now(),
            ]);

            WalletTransaction::create([
                'business_id' => $business->id,
                'type' => WalletTransaction::TYPE_ESCROW_RELEASE,
                'amount' => $payout->amount,
                'balance_after' => $newBalance,
                'description' => 'Pengembalian saldo dari pencairan dana yang ditolak',
            ]);
        });

        AuditLog::record('payout.rejected', $payout, ['reason' => $validated['admin_note']]);

        $payout->business?->user?->notify(new SystemNotification(
            'Pencairan dana ditolak',
            'Saldo '.rupiah($payout->amount).' dikembalikan ke dompet toko. Alasan: '.$validated['admin_note'],
            route('umkm.wallet.index'),
            'x-circle',
        ));

        return back()->with('success', 'Pencairan ditolak dan saldo dikembalikan ke UMKM.');
    }
}

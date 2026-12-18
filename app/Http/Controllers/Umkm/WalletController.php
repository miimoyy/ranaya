<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\PayoutRequest;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WalletController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        return view('umkm.wallet.index', [
            'business' => $business,
            'transactions' => $business->walletTransactions()->with('order')->paginate(12),
            'payouts' => $business->payoutRequests()->latest()->take(10)->get(),
        ]);
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:10000'],
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:60'],
            'account_holder' => ['required', 'string', 'max:120'],
        ], [
            'amount.min' => 'Minimal penarikan dana Rp 10.000.',
        ], [
            'amount' => 'jumlah penarikan',
            'bank_name' => 'nama bank / e-wallet',
            'account_number' => 'nomor rekening',
            'account_holder' => 'nama pemilik rekening',
        ]);

        DB::transaction(function () use ($business, $validated): void {
            $locked = BusinessProfile::query()->lockForUpdate()->findOrFail($business->id);
            $amount = (float) $validated['amount'];

            if ((float) $locked->available_balance < $amount) {
                abort(422, 'Saldo siap tarik tidak mencukupi.');
            }

            $newAvailable = (float) $locked->available_balance - $amount;
            $locked->update(['available_balance' => $newAvailable]);

            PayoutRequest::create([
                'business_id' => $locked->id,
                'amount' => $amount,
                'bank_name' => $validated['bank_name'],
                'account_number' => $validated['account_number'],
                'account_holder' => $validated['account_holder'],
                'status' => PayoutRequest::STATUS_PENDING,
            ]);

            WalletTransaction::create([
                'business_id' => $locked->id,
                'type' => WalletTransaction::TYPE_WITHDRAW,
                'amount' => -$amount,
                'balance_after' => $newAvailable,
                'description' => "Pengajuan pencairan dana ke {$validated['bank_name']} {$validated['account_number']}",
            ]);
        });

        User::query()->where('role', User::ROLE_ADMIN)->each(function (User $admin) use ($business, $validated): void {
            $admin->notify(new SystemNotification(
                'Pengajuan pencairan dana UMKM',
                $business->name.' mengajukan pencairan '.rupiah($validated['amount']).'.',
                route('admin.payouts.index'),
                'wallet',
            ));
        });

        return back()->with('success', 'Pengajuan pencairan dana berhasil dikirim. Admin akan memprosesnya.');
    }
}

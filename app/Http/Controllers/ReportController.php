<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\Report;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

        if (! empty($validated['order_id'])) {
            $order = Order::query()->with(['items', 'voucher'])->findOrFail($validated['order_id']);

            $belongsToCustomer = $order->user_id === $request->user()->id;
            $part = $order->orderBusinesses()->where('business_id', $business->id)->first();

            if (! $belongsToCustomer || ! $part) {
                throw ValidationException::withMessages([
                    'order_id' => 'Pesanan yang dipilih tidak terkait dengan usaha ini.',
                ]);
            }

            // FR-38 0b: komplain atas bagian pesanan yang layak sengketa adalah
            // sengketa pesanan, bukan laporan umum. Arahkan ke alur OrderDispute
            // agar tampil di /admin/sengketa dengan aksi refund per bagian;
            // menu Laporan tetap untuk laporan non-sengketa.
            if ($this->isDisputeEligible($part)) {
                return $this->storeAsDispute($request, $order, $part, $validated);
            }
        }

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

    /**
     * Kelayakan sengketa sama dengan OrderDisputeController::store — bagian
     * yang diproses/dikirim/selesai; bagian yang masih diproses harus sudah dibayar.
     */
    private function isDisputeEligible(OrderBusiness $part): bool
    {
        if (! in_array($part->status, [Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_COMPLETED], true)) {
            return false;
        }

        return $part->status !== Order::STATUS_PROCESSING
            || $part->payment_status === OrderBusiness::PAYMENT_PAID;
    }

    /**
     * @param  array{business_id: int, order_id?: int|null, reason: string, description: string}  $validated
     */
    private function storeAsDispute(Request $request, Order $order, OrderBusiness $part, array $validated): RedirectResponse
    {
        $reasonMap = [
            Report::REASON_NOT_AS_DESCRIBED => 'tidak_sesuai',
            Report::REASON_POOR_QUALITY => 'barang_rusak',
            Report::REASON_FRAUD => 'lainnya',
            Report::REASON_UNTRUSTWORTHY => 'lainnya',
            Report::REASON_OTHER => 'lainnya',
        ];
        $disputeReason = $reasonMap[$validated['reason']] ?? 'lainnya';

        $description = trim($validated['description']);
        if ($disputeReason === 'lainnya' && $validated['reason'] !== Report::REASON_OTHER) {
            $description = 'Alasan laporan: '.Report::reasonLabels()[$validated['reason']].'. '.$description;
        }
        if (mb_strlen($description) < 10) {
            $description .= ' (dilaporkan melalui form laporan masalah pada halaman pesanan)';
        }

        try {
            $dispute = DB::transaction(function () use ($request, $order, $part, $disputeReason, $description): OrderDispute {
                $lockedPart = OrderBusiness::query()->lockForUpdate()->findOrFail($part->id);

                $alreadyOpen = OrderDispute::query()
                    ->where('order_business_id', $lockedPart->id)
                    ->whereIn('status', [OrderDispute::STATUS_OPEN, OrderDispute::STATUS_SELLER_RESPONDED])
                    ->exists();

                if ($alreadyOpen) {
                    throw new \RuntimeException('DISPUTE_ALREADY_OPEN');
                }

                return OrderDispute::create([
                    'order_id' => $order->id,
                    'order_business_id' => $lockedPart->id,
                    'user_id' => $request->user()->id,
                    'business_id' => $lockedPart->business_id,
                    'reason' => $disputeReason,
                    'description' => $description,
                    'resolution_type' => 'refund',
                    // FR-39: untuk pesanan simulasi gateway, refund_amount
                    // hanya nilai simulasi (tampilan) dan penyelesaian
                    // sengketa tidak melahirkan refund_due uang nyata.
                    'refund_amount' => $lockedPart->payment_status === OrderBusiness::PAYMENT_PAID
                        ? $order->payableSubtotalForPart($lockedPart)
                        : null,
                    'status' => OrderDispute::STATUS_OPEN,
                    'open_lock_key' => (string) $lockedPart->id,
                ]);
            });
        } catch (\RuntimeException|QueryException $e) {
            if (($e instanceof \RuntimeException && $e->getMessage() === 'DISPUTE_ALREADY_OPEN')
                || ($e instanceof QueryException && OrderDispute::isOpenLockUniqueViolation($e))) {
                throw ValidationException::withMessages([
                    'description' => 'Komplain untuk bagian pesanan ini masih aktif ditinjau. Pantau statusnya di Pusat Refund & Komplain.',
                ]);
            }

            if ($e instanceof QueryException) {
                Log::error('Gagal membuat sengketa dari laporan pesanan.', ['exception' => $e]);
            }

            throw $e;
        }

        $simulationNote = $order->isSandbox()
            ? ' Pesanan ini dibayar via simulasi gateway; bila disetujui, penyelesaian berupa refund simulasi — tidak ada dana yang ditransfer.'
            : '';

        $part->business?->user?->notify(new SystemNotification(
            'Komplain baru pada pesanan '.$order->code,
            $request->user()->name.' mengajukan komplain: '.$dispute->reasonLabel().'. Segera berikan tanggapan.'.$simulationNote,
            route('umkm.orders.show', $order),
            'alert-triangle',
        ));

        User::query()->where('role', User::ROLE_ADMIN)->each(function (User $admin) use ($order, $dispute, $simulationNote): void {
            $admin->notify(new SystemNotification(
                'Sengketa pesanan '.$order->code,
                'Komplain baru dibuka: '.$dispute->reasonLabel().'.'.$simulationNote,
                route('admin.disputes.index'),
                'shield-alert',
            ));
        });

        return back()->with('success', 'Komplain pesanan terkirim. UMKM dan admin RANAYA akan meninjaunya di menu Sengketa & Refund.');
    }
}

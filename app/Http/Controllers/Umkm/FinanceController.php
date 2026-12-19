<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\FinancialTransaction;
use App\Services\InsightService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(Request $request, InsightService $insights): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $transactions = $this->query($business->id, $request)
            ->paginate(12)
            ->withQueryString();

        return view('umkm.finance.index', [
            'business' => $business,
            'summary' => $insights->financeSummary($business),
            'transactions' => $transactions,
            'type' => $request->string('jenis')->toString(),
        ]);
    }

    public function pdf(Request $request, InsightService $insights)
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        return Pdf::loadView('pdf.umkm-finance', [
            'business' => $business,
            'summary' => $insights->financeSummary($business),
            'transactions' => $this->query($business->id, $request)->get(),
            'type' => $request->string('jenis')->toString(),
        ])->setPaper('a4')->download('laporan-keuangan-'.$business->slug.'.pdf');
    }

    private function query(int $businessId, Request $request)
    {
        return FinancialTransaction::query()
            ->where('business_id', $businessId)
            ->when($request->filled('jenis'), fn ($query) => $query->where('type', $request->string('jenis')))
            ->orderByDesc('date')
            ->orderByDesc('id');
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $validated = $request->validate([
            'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999'],
            'description' => ['required', 'string', 'max:200'],
            'date' => ['required', 'date', 'before_or_equal:today'],
        ], [
            'date.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
            'amount.integer' => 'Jumlah harus bilangan bulat rupiah (tanpa sen/desimal).',
            'amount.min' => 'Jumlah minimal Rp 1.',
        ], [
            'type' => 'jenis transaksi',
            'amount' => 'jumlah',
            'description' => 'keterangan',
            'date' => 'tanggal',
        ]);

        FinancialTransaction::create([...$validated, 'business_id' => $business->id]);

        return redirect()->route('umkm.finance.index')->with('success', 'Transaksi keuangan dicatat.');
    }

    public function destroy(Request $request, FinancialTransaction $transaction): RedirectResponse
    {
        abort_unless($transaction->business_id === $request->user()->businessProfile?->id, 403);

        $transaction->delete();

        return redirect()->route('umkm.finance.index')->with('success', 'Transaksi dihapus.');
    }
}

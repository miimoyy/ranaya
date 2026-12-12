<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\BusinessSanction;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $reports = Report::query()
            ->with(['business', 'customer', 'order'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('reason'), fn ($query) => $query->where('reason', $request->string('reason')))
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($inner) => $inner
                    ->whereHas('business', fn ($business) => $business->where('name', 'like', $term))
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $term)));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.reports.index', [
            'reports' => $reports,
            'status' => $request->string('status')->toString(),
            'reason' => $request->string('reason')->toString(),
            'search' => $request->string('q')->toString(),
            'statusLabels' => Report::statusLabels(),
            'reasonLabels' => Report::reasonLabels(),
        ]);
    }

    public function show(Report $report): View
    {
        $report->load(['business.user', 'customer', 'order', 'resolver']);

        return view('admin.reports.show', [
            'report' => $report,
            'reasonLabels' => Report::reasonLabels(),
        ]);
    }

    public function process(Request $request, Report $report): RedirectResponse
    {
        $note = $this->validatedNote($request);

        $report->update([
            'status' => Report::STATUS_PROCESSING,
            'admin_note' => $note,
            'resolved_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Laporan ditandai sedang diproses.');
    }

    public function reject(Request $request, Report $report): RedirectResponse
    {
        $note = $this->validatedNote($request);

        $report->update([
            'status' => Report::STATUS_REJECTED,
            'admin_note' => $note,
            'resolved_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Laporan ditolak dengan catatan admin.');
    }

    public function warn(Request $request, Report $report): RedirectResponse
    {
        $note = $this->validatedNote($request);

        DB::transaction(function () use ($report, $request, $note): void {
            $report->update([
                'status' => Report::STATUS_ACTIONED,
                'admin_note' => $note,
                'resolved_by' => $request->user()->id,
            ]);

            BusinessSanction::create([
                'business_id' => $report->business_id,
                'admin_id' => $request->user()->id,
                'report_id' => $report->id,
                'type' => BusinessSanction::TYPE_WARNING,
                'reason' => $note,
            ]);
        });

        return back()->with('success', 'Peringatan dicatat untuk UMKM.');
    }

    public function suspend(Request $request, Report $report): RedirectResponse
    {
        $note = $this->validatedNote($request);

        DB::transaction(function () use ($report, $request, $note): void {
            $business = BusinessProfile::query()->lockForUpdate()->findOrFail($report->business_id);

            $report->update([
                'status' => Report::STATUS_ACTIONED,
                'admin_note' => $note,
                'resolved_by' => $request->user()->id,
            ]);

            if (! $business->isSuspended()) {
                $business->update([
                    'status' => BusinessProfile::STATUS_SUSPENDED,
                    'suspension_reason' => $note,
                    'suspended_at' => now(),
                ]);
            }

            BusinessSanction::create([
                'business_id' => $business->id,
                'admin_id' => $request->user()->id,
                'report_id' => $report->id,
                'type' => BusinessSanction::TYPE_SUSPEND,
                'reason' => $note,
            ]);
        });

        return back()->with('success', 'UMKM ditangguhkan dan laporan ditindak.');
    }

    private function validatedNote(Request $request): string
    {
        return $request->validate([
            'admin_note' => ['required', 'string', 'max:1000'],
        ], [
            'admin_note.required' => 'Catatan admin wajib diisi untuk setiap tindakan.',
        ], ['admin_note' => 'catatan admin'])['admin_note'];
    }
}

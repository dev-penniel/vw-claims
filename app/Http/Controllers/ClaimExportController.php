<?php

namespace App\Http\Controllers;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClaimExportController extends Controller
{
    public function record(Claim $claim): StreamedResponse
    {
        Gate::authorize('view', $claim);

        $claim->load(['dealership', 'category', 'submitter', 'reviewer', 'documents', 'comments.user']);

        return $this->streamCsv('claim-'.$claim->reference.'.csv', [
            ['Claim record', $claim->reference],
            ['Dealership', $claim->dealership->name],
            ['Activity category', $claim->category->name],
            ['Activity', $claim->title],
            ['Activity date', $claim->event_date->format('Y-m-d')],
            ['Supplier', $claim->supplier_name],
            ['Expenditure (ZAR)', number_format($claim->expenditure_cents / 100, 2, '.', '')],
            ['Reimbursement percentage', $claim->reimbursement_percentage.'%'],
            ['Expected reimbursement (ZAR)', number_format($claim->expected_reimbursement_cents / 100, 2, '.', '')],
            ['Approved reimbursement (ZAR)', number_format(($claim->approved_amount_cents ?? 0) / 100, 2, '.', '')],
            ['Status', $claim->status->label()],
            ['Submitted by', $claim->submitter?->name],
            ['Submitted at', $claim->submitted_at?->format('Y-m-d H:i')],
            ['Reviewed by', $claim->reviewer?->name],
            ['Reviewed at', $claim->reviewed_at?->format('Y-m-d H:i')],
            ['Paid at', $claim->paid_at?->format('Y-m-d H:i')],
            [],
            ['Supporting documents'],
            ...$claim->documents->map(fn ($document) => [$document->typeLabel(), $document->original_name])->all(),
            [],
            ['Discussion'],
            ...$claim->comments->map(fn ($comment) => [$comment->created_at->format('Y-m-d H:i'), $comment->user?->name, $comment->body])->all(),
        ]);
    }

    public function adminClaims(Request $request): StreamedResponse
    {
        return $this->claimsExport($request, null);
    }

    public function dealerClaims(Request $request): StreamedResponse
    {
        return $this->claimsExport($request, $request->user()->dealership_id);
    }

    public function report(Request $request): StreamedResponse
    {
        $year = (int) $request->integer('year', Setting::financialYear());

        $rows = Dealership::query()
            ->with(['allocations', 'claims' => fn ($query) => $query->forYear($year)])
            ->orderBy('name')
            ->get()
            ->map(fn (Dealership $dealership) => [
                $dealership->code,
                $dealership->name,
                $dealership->province,
                number_format($dealership->allocatedCents($year) / 100, 2, '.', ''),
                number_format($dealership->approvedExpenditureCents($year) / 100, 2, '.', ''),
                number_format($dealership->committedExpenditureCents($year) / 100, 2, '.', ''),
                number_format($dealership->remainingCents($year) / 100, 2, '.', ''),
                $dealership->utilisationPercentage($year).'%',
                $dealership->claims->count(),
                $dealership->claims->whereIn('status', [ClaimStatus::Approved, ClaimStatus::Paid])->count(),
            ]);

        return $this->streamCsv('vwsa-marketing-fund-report-'.$year.'.csv', [
            ['VWSA Dealership Marketing Fund Report', $year],
            [],
            ['Code', 'Dealership', 'Province', 'Allocation (ZAR)', 'Approved spend (ZAR)', 'Committed (ZAR)', 'Remaining (ZAR)', 'Utilisation', 'Claims', 'Approved claims'],
            ...$rows->all(),
        ]);
    }

    private function claimsExport(Request $request, ?int $dealershipId): StreamedResponse
    {
        $query = Claim::query()->with(['dealership', 'category'])->latest();

        if ($dealershipId !== null) {
            $query->forDealership($dealershipId);
        }

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($query) use ($search) {
                $query->where('reference', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('supplier_name', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $rows = $query->get()->map(fn (Claim $claim) => [
            $claim->reference,
            $claim->dealership->name,
            $claim->category->name,
            $claim->title,
            $claim->event_date->format('Y-m-d'),
            $claim->supplier_name,
            number_format($claim->expenditure_cents / 100, 2, '.', ''),
            $claim->reimbursement_percentage.'%',
            number_format($claim->expected_reimbursement_cents / 100, 2, '.', ''),
            number_format(($claim->approved_amount_cents ?? 0) / 100, 2, '.', ''),
            $claim->status->label(),
            $claim->submitted_at?->format('Y-m-d H:i'),
        ]);

        return $this->streamCsv('vwsa-claims-'.now()->format('Ymd-His').'.csv', [
            ['Reference', 'Dealership', 'Category', 'Activity', 'Activity date', 'Supplier', 'Expenditure (ZAR)', 'Reimbursement %', 'Expected (ZAR)', 'Approved (ZAR)', 'Status', 'Submitted at'],
            ...$rows->all(),
        ]);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function streamCsv(string $filename, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Billing page 11 (owner, 28 Dec 2026): bills and Panel claims in the Ctrl K search box. Active branch only; each half
 * needs the permission of the page its rows open. Rows carry no identity number and no amount.
 */
final class BillingSearchService
{
    private const LIMIT = 8;

    public function __construct(private BranchAccessService $branches, private TransactionalActorAuthority $authority, private PanelClaimDirectoryService $claims) {}

    /** @return array{bills: list<array<string, string>>, claims: list<array<string, string>>} */
    public function search(User $actor, string $text): array
    {
        return DB::transaction(function () use ($actor, $text): array {
            $branch = $this->branches->activeBranch($actor);
            abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
            $bills = collect(['billing.view.branch', 'billing.summary.branch'])->first(fn (string $p): bool => $actor->can($p));
            $claims = $actor->can('panel.claims.manage.branch');
            abort_unless($bills !== null || $claims, 403);
            $actor = $this->authority->lock($actor, $branch, $bills ?? 'panel.claims.manage.branch');

            $like = $this->claims->likeTerm($text);
            // A 2-digit claim number is a whole number, never part of a name or an invoice number.
            $words = mb_strlen($text) >= 3;
            $patientIds = $this->patientIdsByIc($actor, $text);

            return [
                'bills' => $bills === null || ! $words ? [] : array_values(Invoice::query()->join('visits as v', 'v.id', '=', 'invoices.visit_id')->join('patients as p', 'p.id', '=', 'invoices.patient_id')
                    ->where('invoices.organisation_id', $actor->organisation_id)->where('invoices.branch_id', $branch->id)
                    ->whereColumn('invoices.current_visit_guard', 'v.id')->where('invoices.status', 'finalized')
                    ->where(fn ($any) => $any->whereRaw('lower(p.full_name) like ?', [$like])
                        ->orWhereRaw('lower(invoices.invoice_number) like ?', [$like])
                        ->orWhereRaw('lower(v.visit_number) like ?', [$like])
                        ->orWhereRaw('lower(v.coverage_member_reference) like ?', [$like])
                        ->orWhereIn('invoices.patient_id', $patientIds))
                    ->orderByDesc('invoices.id')->limit(self::LIMIT)->toBase()
                    ->get(['invoices.invoice_number', 'v.visit_number', 'v.status', 'v.coverage_type', 'v.coverage_panel_name_snapshot', 'p.full_name'])
                    ->map(fn (object $row): array => [
                        'patientName' => $row->full_name, 'invoiceNumber' => $row->invoice_number, 'visitNumber' => $row->visit_number,
                        'coverage' => $row->coverage_type === 'panel' ? (string) $row->coverage_panel_name_snapshot : 'Self-pay',
                        'status' => $row->status === Visit::STATUS_COMPLETED ? 'Completed' : 'Awaiting billing',
                        'href' => route('billing.show', $row->visit_number, false),
                    ])->all()),
                'claims' => ! $claims ? [] : array_values(PanelClaim::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where(function ($any) use ($like, $words, $text, $patientIds): void {
                        $any->whereIn('patient_id', $patientIds);
                        if (preg_match('/^(?:pcl-)?(\d{1,12})$/i', $text, $number) === 1) {
                            $any->orWhere('id', (int) $number[1]);
                        }
                        if ($words) {
                            foreach (['patient_name_snapshot', 'invoice_number', 'visit_number', 'member_reference'] as $column) {
                                $any->orWhereRaw("lower({$column}) like ?", [$like]);
                            }
                        }
                    })
                    ->orderByDesc('id')->limit(self::LIMIT)->get()
                    ->map(fn (PanelClaim $claim): array => [
                        'patientName' => $claim->patient_name_snapshot, 'claimNo' => (string) $claim->id, 'invoiceNumber' => $claim->invoice_number,
                        'panelName' => $claim->panel_name_snapshot, 'status' => PanelClaimDirectoryService::statusLabel($claim),
                        'href' => route('panel-claims.show', $claim, false),
                    ])->all()),
            ];
        });
    }

    /**
     * A full IC finds the patient's bills only for people who may already search patients by IC or see it on a bill or
     * claim. A merged record's bills are found by either record's IC.
     *
     * @return list<int>
     */
    private function patientIdsByIc(User $actor, string $text): array
    {
        $ic = str_replace([' ', '-'], '', $text);
        if (preg_match('/^\d{12}$/', $ic) !== 1
            || ! collect(['patients.search.organisation', 'billing.print.patient_identity.branch', 'panel.claims.patient_identity.view.branch'])->contains(fn (string $p): bool => $actor->can($p))) {
            return [];
        }
        $kept = DB::table('patient_identifiers as i')->join('patients as p', 'p.id', '=', 'i.patient_id')
            ->where('p.organisation_id', $actor->organisation_id)->where('i.identifier_type', 'nric')->where('i.normalized_value', $ic)
            ->selectRaw('coalesce(p.merged_into_patient_id, p.id) as id')->pluck('id');

        return array_values(DB::table('patients')->where('organisation_id', $actor->organisation_id)
            ->where(fn ($any) => $any->whereIn('id', $kept)->orWhereIn('merged_into_patient_id', $kept))->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }
}

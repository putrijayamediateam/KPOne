<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryHandoff;
use App\Domain\Clinical\Dispensary\Services\DispensingBillPreview;
use App\Domain\Visit\Billing\Models\CoverageAllocation;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Clinic operation (owner, 20 Dec 2026, from the prototype): when the CA confirms the bill of a Panel visit that went
 * through Dispensary, the Panel's share (the consultation, services and the medicines the Panel pays, capped at its limit
 * a visit) is proposed for them through ResponsibilityService, with the usual checks. Billing page 5 (owner, 24 Dec 2026,
 * card A): the system then approves it at once (marked approved automatically); the Panel Officer checks it on the claim.
 * Nothing happens when a Panel share already exists,
 * the person may not propose, or the proposal is refused; the Billing page then offers Propose as before.
 */
final class DispensingPanelShare
{
    public function __construct(private ResponsibilityService $responsibility, private FinancialLedger $ledger) {}

    public function proposeAfterFinalize(User $actor, Visit $visit, Invoice $invoice): void
    {
        $visit = $visit->fresh() ?? $visit;
        $invoice = $invoice->fresh() ?? $invoice;
        if ($visit->coverage_type !== 'panel' || $visit->panel_id === null || $invoice->status !== 'finalized'
                        || ! $actor->can('coverage.propose.branch') || CoverageAllocation::query()->where('current_invoice_guard', $invoice->id)->exists()) {
            return;
        }
        $case = DispensaryCase::query()->where('visit_id', $visit->id)->where('status', DispensaryCase::STATUS_COMPLETED)->first();
        $handoff = $case ? DispensaryHandoff::query()->where('dispensary_case_id', $case->id)->orderByDesc('attempt_number')->first() : null;
        if ($case === null || $handoff === null) {
            return;
        }
        $preview = app(DispensingBillPreview::class)->forHandoff($case, $handoff);
        $amount = min($preview['panelSen'], $this->ledger->state($invoice)['due_now']);
        if ($amount < 1) {
            return;
        }
        $patientLines = collect($preview['items'])->where('payer', DispensingBillPreview::PAYER_PATIENT)->count();
        $reason = 'Panel share from dispensing'.($patientLines ? '; the patient pays for '.$patientLines.' medicine'.($patientLines === 1 ? '' : 's') : '')
            .($preview['overLimitSen'] > 0 ? '; above the Panel limit a visit' : '').'.';

        try {
            $proposal = $this->responsibility->propose($actor, $visit, $invoice, 'panel', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version,
                'amount_sen' => (string) $amount, 'reason' => $reason, 'panel_id' => $visit->panel_id, 'member_reference' => $visit->coverage_member_reference]);
            // Billing page 5 (owner, 24 Dec 2026, card A): approved at once, so the visit can complete at the counter.
            $this->responsibility->approveAutomatically($actor, $visit, $invoice, $proposal->public_id);
        } catch (ValidationException|HttpExceptionInterface) {
            // Left to the Billing page's Propose, which shows the reason.
        }
    }
}

<?php

namespace App\Domain\Access;

final class BillingPermissions
{
    /** @return array<string, list<string>> */
    public static function roles(): array
    {
        $ca = ['billing.bill_to.view.branch', 'billing.bill_to.manage.branch', 'billing.view.branch', 'billing.build.branch', 'billing.finalize.branch', 'billing.print.branch', 'payments.add.branch', 'payments.reconcile.branch', 'coverage.propose.branch', 'coverage.approve.branch', 'outstanding.request.branch', 'outstanding.view.branch', 'visits.complete.branch', 'billing.adjustments.add.branch', 'billing.notes.view.branch', 'billing.notes.add.branch'];

        return [
            'administrator' => ['pricing.references.manage.organisation', 'prices.publish.organisation', 'panels.manage.organisation', 'payment_methods.manage.organisation'],
            'ca' => $ca,
            // Roles review (owner, 30 Nov 2026): the CA Supervisor no longer manages pricing references or publishes prices.
            'ca_supervisor' => [...$ca, 'billing.notes.retract.branch', 'billing.adjustments.override_limit.branch', 'billing.adjustments.reverse.branch', 'coverage.approve.branch', 'outstanding.approve.branch', 'payments.cash_closing.approve.branch', 'payments.refunds.record.branch'],
            'finance_officer' => ['billing.print.branch', 'billing.print.patient_identity.branch', 'billing.bill_to.view.branch', 'billing.bill_to.manage.branch', 'billing.notes.view.branch', 'billing.notes.add.branch', 'billing.notes.retract.branch', 'billing.adjustments.add.branch', 'billing.adjustments.override_limit.branch', 'billing.adjustments.reverse.branch', 'billing.summary.branch', 'billing.lines.view.branch', 'finance.work.view.branch', 'panel.invoices.export.branch', 'panel.remittances.record.branch', 'pricing.references.manage.organisation', 'panels.manage.organisation', 'payment_methods.manage.organisation', 'payments.reconcile.branch', 'prices.publish.organisation', 'payments.add.branch', 'payments.reverse.branch', 'invoices.void.branch', 'coverage.propose.branch', 'coverage.approve.branch', 'outstanding.view.branch', 'outstanding.request.branch', 'outstanding.approve.branch', 'payments.cash_closing.approve.branch', 'payments.cash_closing.start_date.manage.branch', 'payments.refunds.record.branch', 'payments.refunds.approve.branch', 'panel.claim_payments.reverse.branch', 'panel.claims.manage.branch', 'panel.claims.patient_identity.view.branch', 'panel.claims.clinical_filters.branch', 'panel.claims.adjustments.request.branch', 'panel.claims.adjustments.confirm.branch', 'panel.prices.approve.organisation', 'sales_targets.manage.organisation', 'insights.overview.view.organisation'],
            'panel_officer' => ['billing.bill_to.view.branch', 'billing.summary.branch', 'billing.lines.view.branch', 'panel.work.view.branch', 'panel.claims.manage.branch', 'panel.claims.clinical_filters.branch', 'panel.claims.patient_identity.view.branch', 'panel.invoices.export.branch', 'panel.remittances.record.branch', 'panels.manage.organisation', 'coverage.propose.branch', 'coverage.approve.branch', 'panel.claims.adjustments.request.branch', 'panel.claims.adjustments.confirm.branch', 'panel.prices.propose.organisation',
                // Owner, 28 Dec 2026: the Panel Officer changes every price of an item in Product & service.
                'pricing.references.manage.organisation', 'prices.publish.organisation'],
            'director' => ['billing.print.branch', 'billing.bill_to.view.branch', 'billing.bill_to.manage.branch', 'billing.notes.view.branch', 'billing.notes.add.branch', 'billing.notes.retract.branch', 'billing.adjustments.add.branch', 'billing.adjustments.override_limit.branch', 'billing.adjustments.reverse.branch', 'billing.summary.branch', 'billing.lines.view.branch', 'panel.work.view.branch', 'finance.work.view.branch', 'panel.invoices.export.branch', 'pricing.references.manage.organisation', 'prices.publish.organisation', 'panels.manage.organisation', 'payment_methods.manage.organisation', 'billing.approval_limits.manage.organisation', 'payments.reconcile.branch', 'coverage.approve.branch', 'outstanding.view.branch', 'outstanding.approve.branch', 'payments.cash_closing.approve.branch', 'payments.cash_closing.start_date.manage.branch', 'payments.refunds.approve.branch', 'panel.claim_payments.reverse.branch', 'panel.claims.manage.branch', 'panel.claims.patient_identity.view.branch', 'panel.claims.clinical_filters.branch', 'panel.claims.adjustments.request.branch', 'panel.claims.adjustments.confirm.branch', 'panel.prices.approve.organisation', 'sales_targets.manage.organisation', 'insights.overview.view.organisation'],
            // BIL-32 (owner decision 2026-11-22): the Branch Manager opens the cash closing pages read only.
            'branch_manager' => ['payments.cash_closing.view.branch'],
            // BIL-30 (owner P7, round 2): a Resident Doctor sees only their own monthly sales target.
            'resident_doctor' => ['sales_targets.view.own', 'billing.view_readonly.branch'],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::roles()))));
    }
}

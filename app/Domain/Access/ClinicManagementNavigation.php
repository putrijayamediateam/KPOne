<?php

namespace App\Domain\Access;

use App\Domain\Approvals\ApprovalSources;
use App\Models\User;

/** Read-only destinations; their existing controllers remain the authority for access and scope. */
final class ClinicManagementNavigation
{
    public function __construct(private BranchAccessService $branches, private BillingWorkAccess $billing, private ApprovalSources $approvals) {}

    /**
     * The hub's exact rows (ClinicManagementController).
     *
     * @return list<array{title: string, icon: string, links: list<array{title: string, description: string, href: string}>}>
     */
    public function groups(User $actor): array
    {
        return $this->build($actor, true);
    }

    /**
     * Clean Look shell menu: the same rows, built on every page, so it skips the one row check that needs the person's staff profile
     * (see hasDestinations). The hub page itself still uses the exact groups().
     *
     * @return list<array{title: string, icon: string, links: list<array{title: string, description: string, href: string}>}>
     */
    public function groupsForMenu(User $actor): array
    {
        return $this->build($actor, false);
    }

    /**
     * Whether the hub has anything for this person: the shell's menu flag, built on every page. It skips the one
     * row check that needs the person's staff profile (the approval inbox's branch assignment, AG-11), so ordinary
     * pages read no staff record for the menu; every person who may see the inbox also has other rows.
     */
    public function hasDestinations(User $actor): bool
    {
        return $this->build($actor, false) !== [];
    }

    /** @return list<array{title: string, icon: string, links: list<array{title: string, description: string, href: string}>}> */
    private function build(User $actor, bool $exact): array
    {
        $activeBranch = $this->branches->activeBranch($actor);
        $branch = $activeBranch !== null;
        $settings = $branch && $actor->can('catalogue.settings.manage.organisation');
        $panels = $actor->can('panels.manage.organisation');
        $display = $actor->can('queue_display.manage.organisation') || $actor->can('queue_display.manage.branch');
        $groups = [];
        $add = function (string $title, string $icon, array $rows) use (&$groups): void {
            $links = [];
            foreach ($rows as [$allowed, $label, $description, $route]) {
                if ($allowed) {
                    $links[] = ['title' => $label, 'description' => $description, 'href' => route($route, absolute: false)];
                }
            }
            if ($links !== []) {
                $groups[] = ['title' => $title, 'icon' => $icon, 'links' => $links];
            }
        };
        $add('In-clinic', 'clinic', [
            [$actor->hasAnyPermission($this->approvals->approvalPermissions()), 'Approvals & tasks', 'Everything waiting for your decision, with how long it has waited.', 'approvals.index'],
            [$settings, 'Business details', 'Manage organisation identity, branch contact details and the shared logo.', 'business-details.index'],
            [$actor->can('compliance.licences.manage.organisation') || $actor->can('compliance.fridge.manage.organisation') || $actor->can('compliance.fridge.record.branch') || $actor->can('compliance.fridge.review.branch'), 'Compliance & Quality', 'Clinic licences and the vaccine fridge log.', 'clinic-compliance.index'],
            [$settings, 'Registration settings', 'Set required details in registration.', 'registration-settings.index'],
            [$actor->can('public_checkin_links.manage.organisation') || $actor->can('public_checkin_links.manage.branch'), 'Check-in QR Links', 'Manage the public check-in QR links for your authorized branches.', 'public-checkin-links.index'],
            [$settings, 'Consultation settings', 'Manage preset diagnoses for consultations.', 'diagnosis-presets.index'],
            [$branch && $actor->can('clinical_suggestions.approve.organisation'), 'Review clinical suggestions', 'Review the diagnoses and phrases offered to doctors while they type.', 'suggestion-review.index'],
            // TRI-1b: the triage guideline (Director and HR Manager enter and approve, two people).
            [$actor->can('triage.guideline.manage.organisation'), 'Triage guideline', 'Enter and approve the signed triage guideline: red flags, yellow signs and limits.', 'triage-guideline.index'],
            [$panels, 'Panel Setup', 'Manage Panels, verification details and claim due rules.', 'panel-settings.index'],
            [$actor->can('payment_methods.manage.organisation'), 'Payment methods', 'Configure the payment methods available at checkout.', 'payment-methods.index'],
            [$actor->can('billing.approval_limits.manage.organisation'), 'Approval Limits', 'Manage the existing Panel and pay-later approval limits.', 'billing-approval-limits.index'],
            [$branch && $actor->can('visits.view.branch'), 'Patient Registration', 'Open the existing branch registration board.', 'registration.index'],
            [$branch && ($actor->can('queue.view.own') || $actor->can('queue.view.branch')), 'Consultation', 'Open your authorized consultation queue.', 'queue.index'],
            [$branch && $actor->can('public_intakes.review.branch'), 'Online Check-in Requests', 'Review patients who checked in by QR before they join the queue.', 'registration-review.index'],
        ]);
        $add('Inventory & services', 'inventory', [
            // Owner request 2026-11-29: one entry for both lists (Medicine and Service are tabs of the Catalogue). It opens the
            // Medicine tab when the person may manage medicines, otherwise the Service tab.
            [$actor->can('medicines.manage.organisation') || $actor->can('clinical_services.manage.organisation'), 'Catalogue', 'Manage medicines, clinical services and consultation tariffs.', $actor->can('medicines.manage.organisation') ? 'medicines.index' : 'clinical-services.index'],
            [$actor->can('pricing.references.manage.organisation'), 'Pricing', 'Manage charge definitions and governed price books.', 'pricing.index'],
            // CAT-12 (B.E.R.N.I.S.S for the owner; wording and group from Staff Experience): the price check page
            // shows results only with an active branch.
            [$branch && $actor->can('pricing.references.manage.organisation'), 'Price Check', 'See the price billing uses for every active item, with gaps flagged.', 'pricing.price-check'],
            [$settings, 'Prescribing Options', 'Configure shared prescribing options.', 'medicine-details.index'],
            [$settings, 'Suppliers', 'Manage supplier names and contact details.', 'supplier-settings.index'],
            [$branch && $actor->can('inventory.view.branch'), 'Inventory', 'Review stock, batches and movements for this branch.', 'inventory.index'],
            // Returns to check and Waiting for doctor's check are in no menu (owner, 29 Nov 2026); their pages, routes and permissions stay.
            [$branch && $actor->can('dispensary.settings.manage.branch'), 'Dispensary settings', 'Turn on the doctor\'s check of prepared medicine for this branch.', 'dispensary-settings.show'],
        ]);
        $add('Patients', 'patients', [
            [$actor->can('patients.search.organisation'), 'Patient records', 'Find patients within your existing access.', 'patients.index'],
            [$branch && $this->billing->finance($actor), 'Billing Desk', 'Review invoices and outstanding balances for this branch.', 'billing.work'],
            [$branch && $actor->can('outstanding.view.branch'), 'Bills to collect', 'Money patients still owe at this branch: approved pay later and money due on completed visits, oldest first.', 'billing.pay-later-collections'],
            [$branch && $actor->can('payments.reconcile.branch'), 'Card Terminal Reconciliation', 'Review the branch terminal closing and recorded payments.', 'payment-reconciliations.index'],
            [$branch && $actor->canAny(['payments.reconcile.branch', 'payments.cash_closing.view.branch']), 'Daily cash closing', 'Count the day\'s cash takings; someone else approves the closing.', 'cash-closings.index'],
        ]);
        $add('Queue', 'queue', [
            [$branch && $display, 'Waiting-room Display Settings', 'Manage rooms and waiting-room TV content.', 'queue-display.settings'],
            [$branch && ($display || $actor->can('queue.display.branch')), 'Waiting-room Display', 'Open the queue display for this branch.', 'queue-display.screen'],
        ]);
        $add('Reports', 'reports', [
            [$branch && $actor->can('reports.transactions.view.branch'), 'Receipt Detail Report', 'Reconcile branch receipt-date transactions with invoice-linked patient identities.', 'reports.transactions.index'],
            [$branch && $actor->can('reports.stock_movement.view.branch'), 'Stock movement summary', 'Review branch quantities and reconciled movements without valuation.', 'reports.stock-movement.index'],
            [$branch && $actor->can('reports.panel_summary.view.branch'), 'Panel summary', 'Review aggregate responsibility, claims and ageing for this branch.', 'reports.panel-summary.index'],
            [$branch && $actor->can('reports.daily_summary.view.branch'), 'Daily summary', 'Review receipt-date cash and non-cash with separately dated invoice responsibility.', 'reports.daily-summary.index'],
            [$branch && $actor->can('insights.overview.view.organisation'), 'Management Overview', 'Targets, Panel money owed, items waiting for a decision and the month so far, for every branch.', 'insights.overview'],
            [$branch && $actor->can('sales_targets.manage.organisation'), 'Sales targets', 'Set each month\'s sales target for every branch and doctor, and see how far each has reached.', 'sales-targets.index'],
            [$branch && $actor->can('reports.patient_billing.view.branch'), 'Invoice Detail Report', 'Reconcile patient invoices and current settlement for this branch.', 'patient-billing-report.index'],
            [$actor->can('insights.view.organisation'), 'Insights', 'Review existing aggregate clinic reports.', 'insights.today'],
        ]);
        $add('Panel', 'panel', [
            [$branch && $this->billing->panel($actor), 'Panel responsibility', 'Review Panel responsibility and approvals for this branch.', 'clinic.panel-responsibility'],
            [$branch && $actor->can('panel.claims.manage.branch'), 'Claim Management', 'Manage manual claims and their progress.', 'panel-claims.index'],
            // PNL-10 (B.E.R.N.I.S.S for the owner; Staff Experience agreed): each Panel page under its own permission.
            [$branch && $actor->can('panel.claims.manage.branch'), 'Claims follow-up', "Open claims with no action for their Panel's follow-up days.", 'panel-claims.follow-up'],
            [$branch && $actor->can('panel.remittances.record.branch'), 'Panel payments', "Record a Panel's payment and split it across its accepted claims.", 'panel-remittances.index'],
            [$branch && $actor->can('panel.claim_payments.reverse.branch'), 'Reverse a Panel Payment', 'Reverse a wrongly recorded Panel payment.', 'panel-payment-corrections.index'],
            [$branch && ($actor->can('panel.prices.propose.organisation') || $actor->can('panel.prices.approve.organisation')), 'Panel price changes', 'Propose a Panel price change, or approve one that someone else proposed.', 'panel-price-changes.index'],
            [$branch && ($actor->can('panel.prices.propose.organisation') || $actor->can('panel.prices.approve.organisation')), 'Panel medicine lists', "Upload a Panel's monthly medicine list, or approve one that someone else prepared.", 'panel-medicine-lists.index'],
            [$branch && $actor->can('panel.invoices.export.branch'), 'Panel invoices', 'Review the existing branch Panel invoice report.', 'panel-invoices.index'],
            [$panels, 'Claim Message Template', 'Manage the claim message in Panel Setup.', 'panel-settings.index'],
        ]);
        $add('Website', 'website', [
            [$branch && $actor->can('website.content.view.organisation'), 'Doctor profiles', 'Manual private public-profile drafts. Nothing is public yet.', 'website.doctors.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'Careers', 'Private careers content only. No applications or publishing.', 'website.careers.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'Promotions', 'Private manual offer drafts. No coupons or publishing.', 'website.promotions.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'Activities', 'Private activity drafts. Dates trigger nothing.', 'website.activities.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'Little Shield Programme', 'Private programme information only. No forms or publishing.', 'website.little-shield.index'],
            [$branch && $actor->can('website.releases.prepare.organisation'), 'Website releases', 'Private frozen content and Director approval. Nothing is public.', 'website.releases.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'FAQs', 'Private questions and answers. Nothing is public yet.', 'website.faqs.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'Service categories', 'Private category and subcategory drafts. Nothing is public yet.', 'website.categories.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'Website Services', 'Manual public-service drafts. No clinical or pricing connection.', 'website.services.index'],
            [$branch && $actor->can('website.content.view.organisation'), 'Branch public profiles', 'Edit private EN and BM website drafts. Nothing is public yet.', 'website.profiles'],
            [$branch && $actor->can('website.assets.manage.organisation'), 'Media library', 'Manage sanitised private website images and rights references.', 'website.media'],
        ]);
        // AG-11 (the owner's choice, 2026-11-07): the AI agent pages, each shown only to people who may open it.
        // The inbox lists the active branch's suggestions and opens only where the viewer is assigned today (ProposalInbox);
        // the registry and office are organisation-wide.
        $add('AI agents', 'agents', [
            [$actor->can('ai_agents.view.organisation'), 'All agents', 'See each AI agent, what it reads and its latest runs.', 'agents.index'],
            [$actor->can('ai_agents.view.organisation'), 'AI Agent Office', 'Watch the AI agents at work in the office view.', 'agents.office'],
            // AG-8's page lists every branch the viewer works at today, so it needs no active branch.
            [$actor->can('ai_daily_summary.view.branch'), 'AI daily summary', 'Read the 07:00 report and the 14:00 update from the AI agents.', 'agents.daily-summary'],
            [$activeBranch !== null && $actor->can('ai_proposals.view.branch') && (! $exact || $this->branches->hasEffectiveAssignment($actor, $activeBranch)), 'AI Approval Inbox', 'Approve or reject AI agent suggestions for this branch. Approving changes nothing in stock.', 'agents.inbox'],
        ]);
        $add('Documents', 'documents', [
            [$settings, 'Medical Certificate Template Previews', 'Review fixed English and Bahasa Melayu wording. No issuance.', 'medical-certificate-templates.index'],
        ]);
        $add('Staff & branches', 'staff', [
            [$branch && $actor->can('clinician_credentials.manage.organisation'), 'Clinician credentials', 'Verify professional names and MMC registration numbers.', 'clinician-credentials.index'],
            [$branch && $actor->can('staff.view.own') && $actor->can('encounters.view.own'), 'My clinician credentials', 'Review your own professional details.', 'clinician-credentials.own'],
            [$actor->can('hr.roster.manage.organisation') || $actor->can('hr.attendance.review.organisation') || $actor->can('hr.leave.manage.organisation'), 'Dashboard', 'Who is on duty today and the month at a glance, for HR.', 'hr.dashboard.index'],
            [$actor->can('hr.roster.view.own') || $actor->can('hr.roster.manage.organisation') || $actor->can('hr.roster.approve.organisation'), 'Roster', 'Plan branch shifts and see your own roster.', 'hr.roster.index'],
            [$actor->can('hr.leave.request.own') || $actor->can('hr.leave.approve.organisation') || $actor->can('hr.leave.manage.organisation'), 'Leave', 'Apply for leave, approve requests and see who is away.', 'hr.leave.index'],
            [$actor->can('hr.attendance.clock.own') || $actor->can('hr.attendance.review.organisation'), 'Attendance', 'Clock in and out, correct your times and review attendance.', 'hr.attendance.index'],
            [$actor->can('hr.records.view.own') || $actor->can('hr.records.view.organisation'), 'Staff files', 'Your HR details, and staff files for HR.', 'hr.records.index'],
            [$actor->can('hr.credentials.view.own') || $actor->can('hr.credentials.manage.organisation'), 'Credentials', 'Your certificates and renewals, and the credentials register for HR.', 'hr.credentials.index'],
            [$actor->can('hr.sops.acknowledge.own') || $actor->can('hr.sops.manage.organisation'), 'Standard Operating Procedures', 'SOPs to read for your role, and who has acknowledged them for HR.', 'hr.sops.index'],
            [$actor->can('hr.memos.read.own') || $actor->can('hr.memos.publish.organisation'), 'Memos', 'Memos from HR to read, and who has read them for HR.', 'hr.memos.index'],
            [$actor->can('hr.records.view.own') || $actor->can('hr.letters.issue.organisation'), 'Letters', 'Letters HR issued to you, and letter templates and issued letters for HR.', 'hr.letters.index'],
            [$actor->can('hr.appraisal.view.own') || $actor->can('hr.appraisal.manage.organisation'), 'Appraisals', 'Your appraisals, and appraisal cycles and criteria for HR.', 'hr.appraisals.index'],
            [$actor->can('hr.incidents.report.own') || $actor->can('hr.incidents.manage.organisation'), 'Incidents', 'Report a workplace incident, and handle reports for HR.', 'hr.incidents.index'],
            [$actor->can('hr.open_shifts.request.own') || $actor->can('hr.open_shifts.manage.organisation'), 'Open shifts', 'Post shifts for locums, or ask for one as a locum.', 'hr.open-shifts.index'],
            [$actor->can('hr.locum_pay.view.own') || $actor->can('hr.locum_pay.manage.organisation') || $actor->can('hr.locum_pay.finance.organisation'), 'Locum pay', 'Locum pay statements from approved shifts and confirmed rates; payment is recorded, never made.', 'hr.locum-pay.index'],
            [$actor->can('hr.labour_cost.view.organisation'), 'Labour cost', 'Pay, employer contributions and locum pay by branch and month, from approved pay runs. Read only.', 'hr.labour-cost.index'],
            [$actor->can('hr.discipline.manage.organisation'), 'Discipline', 'Restricted discipline cases: allegation, show-cause letters, replies and outcome.', 'hr.discipline.index'],
            [$actor->can('hr.claims.submit.own') || $actor->can('hr.claims.approve.organisation') || $actor->can('hr.claims.pay.organisation') || $actor->can('hr.claims.manage.organisation'), 'Staff claims', 'Claim back what you paid for the clinic; approvals, payments recorded and settings for HR and Finance.', 'hr.claims.index'],
            [$actor->can('hr.payroll.prepare.organisation') || $actor->can('hr.payroll.export.organisation'), 'Payroll', 'Payroll runs, pay profiles, statutory tables and exports, each checked by a second person.', 'hr.payroll.index'],
            [$actor->can('hr.applications.manage.organisation'), 'Job applications', 'Open positions and the applications sent from the public form.', 'hr.applications.index'],
            [$actor->can('hr.messages.receive.own') || $actor->can('hr.messages.manage.organisation'), 'Messages', 'Choose how KPJaya tells you about your leave, roster, payslip and claims; channel settings for HR.', 'hr.messages.index'],
            [$actor->can('staff.view.own') || $actor->can('staff.view.branch') || $actor->can('staff.view.organisation'), 'Staff', 'Review staff within your existing access.', 'staff.index'],
            [$actor->can('branches.view.branch') || $actor->can('branches.view.organisation'), 'Branches', 'Review the clinic locations you may access.', 'branches.index'],
            [$actor->can('access.view.organisation'), 'User Access Management', 'Review existing roles and permissions.', 'access-control.index'],
            [$actor->can('audit.view.organisation'), 'Audit logs', 'Review authorized administrative and security activity.', 'audit-logs.index'],
        ]);

        return $groups;
    }
}

<?php

namespace Tests\Feature\Billing;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Services\BillingDirectoryService;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Patient billing "Waiting to pay": a read-only list from the same Awaiting billing read the Registration tab uses.
 * It follows the viewer's own permissions and active branch, and carries only a short name and the queue number.
 */
class WaitingToPayTest extends BillingTestCase
{
    public function test_it_lists_the_branch_awaiting_billing_visits_with_a_short_name_for_those_who_may_see_the_board(): void
    {
        [, , $visit] = $this->finalizedFixture();

        foreach (['ca', 'ca_supervisor', 'finance_officer', 'panel_officer', 'director'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $mayView = $actor->can('visits.view.branch') && $actor->can('billing.view.branch');

            $this->get(route('billing.show', $visit))->assertOk()->assertInertia(fn (Assert $page) => $mayView
                ? $page->component('Billing/Show')
                    ->has('billing.waitingToPay.rows')
                    ->where('billing.waitingToPay.rows.0.visitNumber', $visit->visit_number)
                    ->where('billing.waitingToPay.rows.0.current', true)
                    ->where('billing.waitingToPay.rows.0.billingUrl', route('billing.show', $visit))
                    ->missing('billing.waitingToPay.rows.0.patientName')
                    ->missing('billing.waitingToPay.rows.0.patientNumber')
                : $page->component('Billing/Show')->where('billing.waitingToPay', null), $role);
        }
    }

    public function test_the_old_payments_address_opens_the_same_bill_with_its_waiting_to_pay_list(): void
    {
        // Owner, 24 Dec 2026 (pick A): one bill pop-up, so both addresses carry the same bill.
        [, , $visit] = $this->finalizedFixture();
        $this->get(route('billing.payments', $visit))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('billing.waitingToPay'));
    }

    public function test_another_branch_never_sees_this_branchs_visits_in_the_list(): void
    {
        [, , $visit] = $this->finalizedFixture();
        $other = Branch::query()->where('organisation_id', $visit->organisation_id)->where('id', '<>', $visit->branch_id)->firstOrFail();
        $actor = $this->actor('ca', $other);
        $this->selectBranch($actor, $other);

        $list = app(BillingDirectoryService::class)->waitingToPay($actor, $visit);

        $this->assertNotNull($list);
        $this->assertSame(0, $list['total']);
        $this->assertSame([], $list['rows']);
    }

    public function test_a_viewer_without_the_board_permissions_gets_no_list(): void
    {
        [, , $visit] = $this->finalizedFixture();
        $actor = $this->actor('resident_doctor');
        $this->selectBranch($actor);

        $this->assertNull(app(BillingDirectoryService::class)->waitingToPay($actor, $visit));
    }
}

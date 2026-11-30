<?php

namespace Tests\Feature\Reports;

use App\Domain\Visit\Billing\Models\PaymentMethod;
use App\Domain\Visit\Billing\Services\PaymentService;
use Illuminate\Support\Str;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Clean Look Stage 3: the report tables show a Total row taken from the report's own `totals` (computed on the server
 * across every page, nothing summed in the browser). This pins the contract the page relies on: a total is found by its
 * column heading (Receipt Detail Report by two explicit aliases), and it equals the column's sum for a hand-checked example.
 */
class ReportTotalsRowContractTest extends BillingTestCase
{
    /** @return array<string, mixed> */
    private function filters(): array
    {
        $date = now()->setTimezone($this->branch->timezone)->toDateString();

        return ['expected_branch_id' => $this->branch->id, 'from' => $date, 'to' => $date];
    }

    public function test_totals_are_keyed_by_column_heading_and_match_the_hand_checked_sums(): void
    {
        // One 100.00 invoice paid 25.00 in cash and 18.00 by card: received 43.00 in total.
        [, $ca, $visit, $invoice] = $this->finalizedFixture(10000);
        foreach ([['SYN-CASH', 'Cash', 'cash'], ['SYN-CARD', 'Card', 'non_cash']] as [$code, $name, $class]) {
            (new PaymentMethod)->forceFill(['organisation_id' => $this->organisation->id, 'code' => $code, 'name' => $name, 'classification' => $class, 'is_active' => true])->save();
        }
        foreach ([['SYN-CASH', 2500], ['SYN-CARD', 1800]] as [$method, $amount]) {
            app(PaymentService::class)->add($ca, $visit, $invoice->refresh(), ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'amount_sen' => $amount, 'method' => $method, 'idempotency_key' => (string) Str::uuid()]);
        }
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);

        // Daily summary: every total key is a column heading, and the totals are the column sums.
        $daily = $this->postJson(route('reports.daily-summary.run'), $this->filters())->assertOk()->json('result');
        $this->assertSame([], array_values(array_diff(array_keys($daily['totals']), $daily['columns'])));
        $this->assertSame('25.00', $daily['totals']['Cash original (receipt date, MYR)']);
        $this->assertSame('18.00', $daily['totals']['Non-cash original (receipt date, MYR)']);
        $this->assertSame('43.00', $daily['totals']['Total received (Cash + Non-cash) (receipt date, MYR)']);
        $column = array_search('Total received (Cash + Non-cash) (receipt date, MYR)', $daily['columns'], true);
        $this->assertSame('43.00', $daily['rows'][0][$column]);

        // Panel summary: every total key is a column heading (an empty period still returns its totals).
        $panel = $this->postJson(route('reports.panel-summary.run'), $this->filters())->assertOk()->json('result');
        $this->assertSame([], array_values(array_diff(array_keys($panel['totals']), $panel['columns'])));

        // Receipt Detail Report: the two aliased columns find their totals, and the amounts add up to the same 43.00.
        $transactions = $this->postJson(route('reports.transactions.run'), $this->filters())->assertOk()->json('result');
        $this->assertCount(2, $transactions['rows']);
        foreach (['Original receipts (MYR)' => 'Original receipt (MYR)', 'Reversed receipts (MYR)' => 'Reversed (MYR)', 'Net received (MYR)' => 'Net received (MYR)', 'Refunded after completion (MYR)' => 'Refunded after completion (MYR)'] as $totalKey => $columnHeading) {
            $this->assertArrayHasKey($totalKey, $transactions['totals']);
            $this->assertContains($columnHeading, $transactions['columns']);
        }
        $this->assertSame('43.00', $transactions['totals']['Original receipts (MYR)']);
        $this->assertSame('0.00', $transactions['totals']['Reversed receipts (MYR)']);
        $original = array_search('Original receipt (MYR)', $transactions['columns'], true);
        $this->assertSame('43.00', number_format(array_sum(array_map(fn (array $row): float => (float) $row[$original], $transactions['rows'])), 2, '.', ''));
    }
}

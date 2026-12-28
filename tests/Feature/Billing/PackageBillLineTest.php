<?php

namespace Tests\Feature\Billing;

use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\TreatmentPlan;
use App\Domain\Clinical\Models\TreatmentPlanServiceOrder;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
use App\Domain\Clinical\Services\CompleteConsultationService;
use App\Domain\Clinical\Services\ReopenConsultationCheckoutService;
use App\Domain\Shared\Services\ClinicInsightsReportService;
use App\Domain\Shared\Services\ClinicInsightsService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\InvoiceLine;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Billing\Services\BillingBuilderService;
use App\Domain\Visit\Billing\Services\IssuedBillingDocumentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PKG-4b (owner, 14 Dec 2026): a complete package is one bill line at the package price, its items at RM 0.00 with their
 * share of the price, and anything beyond the package on its own line at the item's own price. Less than the package, an
 * archived package or one with no price bills every item at its own price.
 */
class PackageBillLineTest extends BillingTestCase
{
    public function test_a_complete_package_is_one_line_with_items_at_zero_and_the_extra_at_its_own_price(): void
    {
        [$invoice, $a, $b, $package] = $this->bill(performedB: '1');

        $lines = InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('id')->get();
        $this->assertSame(['consultation', 'package', 'service', 'service', 'service'], $lines->pluck('line_type')->all());
        $this->assertSame(4000 + 2500 + 1000, $invoice->total_sen);
        [, $packageLine, $first, $second, $extra] = $lines->all();
        $this->assertSame([$package->id, 2500, null], [$packageLine->catalogue_package_id, $packageLine->line_total_sen, $packageLine->package_share_sen]);
        $this->assertSame(['1.000', 0, $package->id, 625], [$first->quantity, $first->line_total_sen, $first->catalogue_package_id, $first->package_share_sen]);
        $this->assertSame(['1.000', 0, $package->id, 1875], [$second->quantity, $second->line_total_sen, $second->catalogue_package_id, $second->package_share_sen]);
        $this->assertSame(['1.000', 1000, null, null], [$extra->quantity, $extra->line_total_sen, $extra->catalogue_package_id, $extra->package_share_sen]);
        $this->assertStringEndsWith(':extra', (string) $extra->source_key);
        $this->assertSame(['finalized', 'Package'], [$invoice->status, IssuedBillingDocumentService::category('package', null)]);
        // The commit-time reconciliation proves every line, the RM 0.00 items and the split quantity included.
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_less_than_the_package_bills_every_item_at_its_own_price(): void
    {
        [$invoice] = $this->bill(performedB: '0');

        $this->assertSame(4000 + 2 * 1000, $invoice->total_sen);
        $this->assertSame(0, InvoiceLine::query()->where('invoice_id', $invoice->id)->whereNotNull('catalogue_package_id')->count());
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_the_database_refuses_an_item_at_zero_marked_with_a_package_that_is_not_on_the_bill(): void
    {
        [$invoice, , , $package] = $this->bill(performedB: '0');
        $line = InvoiceLine::query()->where('invoice_id', $invoice->id)->where('line_type', 'service')->sole();
        DB::table('invoice_lines')->insert([...collect($line->getAttributes())->except(['id', 'created_at', 'updated_at'])->all(),
            'public_id' => (string) Str::uuid(), 'source_key' => $line->source_key.':extra', 'quantity' => '1.000', 'unit_price_sen' => 0, 'line_total_sen' => 0,
            'catalogue_package_id' => $package->id, 'package_share_sen' => 0]);

        $this->expectExceptionMessage('Invoice typed source or price mismatch');
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_an_archived_package_or_one_with_no_price_bills_items_at_their_own_prices(): void
    {
        [$archived] = $this->bill(performedB: '1', archive: true);
        $this->assertSame(4000 + 2 * 1000 + 3000, $archived->total_sen);
        $this->assertSame(0, InvoiceLine::query()->where('invoice_id', $archived->id)->where('line_type', 'package')->count());
    }

    public function test_a_package_without_a_price_bills_items_at_their_own_prices(): void
    {
        [$unpriced] = $this->bill(performedB: '1', priced: false);
        $this->assertSame(4000 + 2 * 1000 + 3000, $unpriced->total_sen);
    }

    public function test_sales_rankings_count_package_items_at_their_share_so_they_add_up_to_the_bill(): void
    {
        // PKG-4c: before, the items counted at RM 0.00 and the rankings fell RM 25.00 short of the bill.
        [$invoice] = $this->bill(performedB: '1');
        $director = $this->actor('director');
        $this->selectBranch($director);
        $today = now()->setTimezone($this->branch->timezone)->toDateString();
        $report = app(ClinicInsightsReportService::class)->report($director, 'sales', 'all', $today, $today, null)['report'];

        $this->assertSame($invoice->total_sen, array_sum(array_column($report['services'], 'salesSen')));
        // Owner, 28 Dec 2026: the package is also ranked, once, at its own price.
        $package = [['name' => 'Synthetic bill package', 'salesSen' => 2500, 'unitsSold' => 1.0, 'patients' => 1]];
        $this->assertSame($package, $report['packages']);
        $sold = app(ClinicInsightsService::class)->today($director)['rankings']['packages'];
        $this->assertSame([['Synthetic bill package', 2500, 1.0, 1]], array_map(fn (array $row): array => [$row['name'], $row['salesSen'], $row['unitsSold'], $row['patients']], $sold));
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    /** @return array{Invoice, ClinicalServiceCatalogueItem, ClinicalServiceCatalogueItem, CataloguePackage} */
    private function bill(string $performedB, bool $archive = false, bool $priced = true): array
    {
        [$doctor, $ca, $visit, $queue, , $book] = $this->billingFixture();
        $this->selectBranch($doctor, $visit->branch);
        app(ReopenConsultationCheckoutService::class)->reopen($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'visit_lock_version' => $visit->lock_version, 'checkout_lock_version' => 1]);
        $encounter = $visit->clinicalEncounter;
        $plan = TreatmentPlan::factory()->create(['organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'clinical_encounter_id' => $encounter->id, 'created_by_user_id' => $doctor->id, 'updated_by_user_id' => $doctor->id]);
        $a = ClinicalServiceCatalogueItem::factory()->create(['organisation_id' => $visit->organisation_id]);
        $b = ClinicalServiceCatalogueItem::factory()->create(['organisation_id' => $visit->organisation_id]);
        $this->price($book, $this->charge($a), 1000, $doctor->id);
        $this->price($book, $this->charge($b), 3000, $doctor->id);
        $director = $this->actor('director');
        $this->selectBranch($director, $visit->branch);
        $package = app(PackageCatalogueService::class)->save($director, null, ['idempotency_key' => (string) Str::uuid(), 'code' => 'PKG-BILL', 'display_name' => 'Synthetic bill package', 'rule_min_age' => 18, 'diagnosis_ids' => [],
            'items' => [['type' => 'service', 'public_id' => $a->public_id, 'quantity' => '1'], ['type' => 'service', 'public_id' => $b->public_id, 'quantity' => '1']]]);
        if ($priced) {
            $this->price($book, ChargeDefinition::query()->where('catalogue_package_id', $package->id)->sole(), 2500, $doctor->id);
        }
        $orders = [];
        foreach ([[$a, '2.000', 1], [$b, '1.000', 2]] as [$item, $quantity, $position]) {
            $orders[] = TreatmentPlanServiceOrder::factory()->create(['clinical_service_catalogue_item_id' => $item->id, 'organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'treatment_plan_id' => $plan->id,
                'quantity_ordered' => $quantity, 'position' => $position, 'catalogue_package_id' => $package->id, 'recorded_by_user_id' => $doctor->id, 'updated_by_user_id' => $doctor->id]);
        }
        if ($archive) {
            DB::table('catalogue_packages')->where('id', $package->id)->update(['is_active' => false]);
        }
        $this->selectBranch($doctor, $visit->branch);
        app(CompleteConsultationService::class)->complete($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'visit_lock_version' => $visit->lock_version, 'queue_lock_version' => $queue->refresh()->lock_version, 'encounter_lock_version' => $encounter->lock_version, 'lock_version' => $plan->lock_version, 'service_deliveries' => [
            ['order_public_id' => $orders[0]->public_id, 'disposition' => 'performed', 'quantity_performed' => '2'],
            ['order_public_id' => $orders[1]->public_id, 'disposition' => $performedB === '0' ? 'not_performed' : 'performed', 'quantity_performed' => $performedB],
        ]]);
        $this->selectBranch($ca, $visit->branch);
        $invoice = app(BillingBuilderService::class)->build($ca, $visit, ['expected_branch_id' => $visit->branch_id, 'lock_version' => null]);

        return [app(BillingBuilderService::class)->finalize($ca, $visit, $invoice, ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version]), $a, $b, $package];
    }

    private function charge(ClinicalServiceCatalogueItem $item): ChargeDefinition
    {
        $charge = new ChargeDefinition;
        $charge->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $item->organisation_id, 'code' => 'SVC-'.Str::upper(Str::random(5)), 'type' => 'service', 'display_name' => $item->display_name,
            'unit' => $item->order_unit, 'source_key' => 'service:'.$item->id, 'clinical_service_catalogue_item_id' => $item->id, 'is_active' => true])->save();

        return $charge;
    }

    private function price(PriceBook $book, ChargeDefinition $charge, int $sen, int $by): void
    {
        (new PriceEntry)->forceFill(['organisation_id' => $book->organisation_id, 'price_book_id' => $book->id, 'charge_definition_id' => $charge->id, 'version' => 1, 'unit_price_sen' => $sen, 'effective_at' => now()->subMinute(), 'published_by_user_id' => $by])->save();
    }
}

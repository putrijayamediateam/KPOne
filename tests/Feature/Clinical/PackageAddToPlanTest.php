<?php

namespace Tests\Feature\Clinical;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Models\TreatmentPlanMedicineOrder;
use App\Domain\Clinical\Models\TreatmentPlanServiceOrder;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
use App\Domain\Clinical\Packages\PackageSuggestions;
use App\Domain\Clinical\Services\PatientAllergyService;
use App\Domain\Clinical\Services\TreatmentPlanService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Services\PricePublicationService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PKG-4a (owner, 14 Dec 2026): a package's medicines carry default directions agreed with a doctor, and Add package
 * puts the package's contents into the treatment plan, each order marked with its package. Billing is PKG-4b.
 */
class PackageAddToPlanTest extends ClinicalTestCase
{
    private User $director;

    private PriceBook $book;

    private MedicineCatalogueItem $medicine;

    private ClinicalServiceCatalogueItem $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->director = $this->actor('director');
        $this->selectBranch($this->director);
        $references = app(PricingReferenceAdministrationService::class);
        $this->book = $references->createPriceBook($this->director, null, ['name' => 'Synthetic self-pay', 'price_tier' => 'self_pay']);
        $this->service = ClinicalServiceCatalogueItem::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'SYN-LAB',
            'display_name' => 'Synthetic lipid profile', 'created_by_user_id' => $this->director->id, 'updated_by_user_id' => $this->director->id]);
        $this->medicine = new MedicineCatalogueItem;
        $this->medicine->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'code' => 'SYN-MED',
            'display_name' => 'Synthetic tablet', 'strength_text' => '500 mg', 'dosage_form' => 'Tablet', 'order_unit' => 'tablet',
            'authorisation_class' => MedicineCatalogueItem::AUTHORISATION_DOCTOR_REQUIRED, 'is_active' => true,
            'default_dosage_amount' => 2, 'default_dosage_unit' => 'tablet', 'default_frequency' => 'Three times daily', 'default_duration' => '5 days',
            'default_instruction' => 'After food', 'created_by_user_id' => $this->director->id, 'updated_by_user_id' => $this->director->id])->save();
        $this->publish($references->createServiceCharge($this->director, $this->service, ['code' => 'SYN-LAB', 'display_name' => 'Synthetic lipid profile']), 5000);
        $this->publish($references->createMedicineCharge($this->director, $this->medicine, ['code' => 'SYN-MED', 'display_name' => 'Synthetic tablet']), 20);
    }

    private function publish(ChargeDefinition $charge, int $sen): void
    {
        $version = (int) DB::table('price_entries')->where('price_book_id', $this->book->id)->where('charge_definition_id', $charge->id)->max('version');
        app(PricePublicationService::class)->publish($this->director, $this->book, $charge, $sen, $version, $this->branch->id, true);
    }

    /** @param array<string, mixed> $directions */
    private function package(array $directions = [], string $code = 'PKG-HTN'): CataloguePackage
    {
        return app(PackageCatalogueService::class)->save($this->director, null, [
            'idempotency_key' => (string) Str::uuid(), 'code' => $code, 'display_name' => "Synthetic {$code}", 'rule_min_age' => 18, 'diagnosis_ids' => [],
            'items' => [['type' => 'service', 'public_id' => $this->service->public_id, 'quantity' => '1'],
                ['type' => 'medicine', 'public_id' => $this->medicine->public_id, 'quantity' => '30', ...$directions]],
        ]);
    }

    /** @return array{User, Visit} */
    private function consultation(): array
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $visit->patient->forceFill(['date_of_birth' => now('Asia/Kuala_Lumpur')->subYears(45)->toDateString()])->save();
        $this->startEncounter($doctor, $visit, $queue);
        $allergies = app(PatientAllergyService::class);
        $profile = $allergies->declareNoKnown($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'profile_lock_version' => null]);
        $allergies->review($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'profile_lock_version' => $profile->lock_version]);

        return [$doctor, $visit->refresh()];
    }

    /** @return array<string, mixed> */
    private function plan(CataloguePackage $package, ?string $packageId = 'self'): array
    {
        $mark = $packageId === 'self' ? $package->public_id : $packageId;

        return ['expected_branch_id' => $this->branch->id, 'lock_version' => null,
            'medicines' => [['public_id' => null, 'catalogue_public_id' => $this->medicine->public_id, 'package_public_id' => $mark, 'quantity_ordered' => '30',
                'dosage' => '1 tablet', 'frequency' => 'Twice daily', 'duration' => null, 'route' => null, 'administration_instruction' => null, 'indication' => null, 'precaution' => null]],
            'services' => [['public_id' => null, 'catalogue_public_id' => $this->service->public_id, 'package_public_id' => $mark, 'quantity_ordered' => '1', 'clinical_instruction' => null]],
        ];
    }

    public function test_a_package_medicine_keeps_its_directions_and_a_service_carries_none(): void
    {
        $package = $this->package(['dosage_amount' => '1', 'dosage_unit' => 'tablet', 'frequency' => 'Twice daily', 'duration' => ' ', 'instruction' => 'Before bed']);
        $items = $package->items()->get()->keyBy(fn ($item): string => $item->medicine_catalogue_item_id ? 'medicine' : 'service');

        $this->assertSame(['1.000', 'tablet', 'Twice daily', null, 'Before bed'],
            [$items['medicine']->dosage_amount, $items['medicine']->dosage_unit, $items['medicine']->frequency, $items['medicine']->duration, $items['medicine']->instruction]);
        $this->assertNull($items['service']->frequency);

        // Re-saving the same directions changes nothing.
        $same = app(PackageCatalogueService::class)->save($this->director, $package, [
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, 'code' => 'PKG-HTN', 'display_name' => 'Synthetic PKG-HTN', 'rule_min_age' => 18, 'diagnosis_ids' => [],
            'items' => [['type' => 'service', 'public_id' => $this->service->public_id, 'quantity' => '1'],
                ['type' => 'medicine', 'public_id' => $this->medicine->public_id, 'quantity' => '30', 'dosage_amount' => '1', 'dosage_unit' => 'tablet', 'frequency' => 'Twice daily', 'instruction' => 'Before bed']],
        ]);
        $this->assertSame(1, $same->lock_version);

        // A dose needs its unit.
        $this->expectException(ValidationException::class);
        $this->package(['dosage_amount' => '1'], 'PKG-BAD');
    }

    public function test_suggested_contents_use_the_package_directions_first_then_the_medicine_defaults(): void
    {
        [$doctor, $visit] = $this->consultation();
        $this->publish(ChargeDefinition::query()->where('catalogue_package_id', $this->package(['frequency' => 'Twice daily'])->id)->sole(), 9000);
        $encounter = $visit->clinicalEncounter()->with(['visit.patient', 'visit.branch', 'diagnoses'])->sole();

        $card = app(PackageSuggestions::class)->forEncounter($doctor, $encounter, true, null)[0];
        $this->assertSame([['publicId' => $this->service->public_id, 'code' => 'SYN-LAB', 'displayName' => 'Synthetic lipid profile', 'unit' => $this->service->order_unit, 'quantity' => '1']], $card['services']);
        $medicine = $card['medicines'][0];
        $this->assertSame([$this->medicine->public_id, '30', 'Twice daily', '5 days', 'After food'],
            [$medicine['publicId'], $medicine['usualQuantity'], $medicine['defaultFrequency'], $medicine['defaultDuration'], $medicine['defaultInstruction']]);
        $this->assertSame('tablet', $medicine['defaultDosageUnit']);

        // A package whose item left the catalogue cannot be ordered, so it is not suggested.
        $this->medicine->forceFill(['is_active' => false])->save();
        $this->assertSame([], app(PackageSuggestions::class)->forEncounter($doctor, $encounter, true, null));
    }

    public function test_saving_the_plan_marks_each_order_with_its_package_and_the_mark_survives_later_saves(): void
    {
        [$doctor, $visit] = $this->consultation();
        $package = $this->package();

        $plan = app(TreatmentPlanService::class)->save($doctor, $visit, $this->plan($package));
        $medicine = TreatmentPlanMedicineOrder::query()->where('treatment_plan_id', $plan->id)->sole();
        $service = TreatmentPlanServiceOrder::query()->where('treatment_plan_id', $plan->id)->sole();
        $this->assertSame([$package->id, $package->id], [$medicine->catalogue_package_id, $service->catalogue_package_id]);
        $this->assertSame([$package->public_id], AuditLog::query()->where('event', 'treatment_plan.created')->latest('id')->value('metadata')['packages_added']);

        // A later save of the existing orders keeps the mark, whatever the payload says.
        app(TreatmentPlanService::class)->save($doctor, $visit->refresh(), ['expected_branch_id' => $this->branch->id, 'lock_version' => $plan->lock_version,
            'medicines' => [['public_id' => $medicine->public_id, 'package_public_id' => null, 'quantity_ordered' => '30', 'dosage' => '2 tablets', 'frequency' => 'Twice daily',
                'duration' => null, 'route' => null, 'administration_instruction' => null, 'indication' => null, 'precaution' => null]],
            'services' => [['public_id' => $service->public_id, 'quantity_ordered' => '1', 'clinical_instruction' => null]]]);
        $this->assertSame($package->id, $medicine->refresh()->catalogue_package_id);

        $this->actingAs($doctor)->get(route('encounters.show', $visit))->assertOk()
            ->assertInertia(fn ($page) => $page->where('clinical.treatmentPlan.medicines.0.packageName', 'Synthetic PKG-HTN')
                ->where('clinical.treatmentPlan.services.0.packagePublicId', $package->public_id));
    }

    public function test_a_mark_for_an_item_outside_the_package_or_an_archived_package_is_refused(): void
    {
        [$doctor, $visit] = $this->consultation();
        $package = $this->package();
        $other = app(PackageCatalogueService::class)->save($this->director, null, [
            'idempotency_key' => (string) Str::uuid(), 'code' => 'PKG-LAB', 'display_name' => 'Synthetic lab only', 'diagnosis_ids' => [],
            'items' => [['type' => 'service', 'public_id' => $this->service->public_id, 'quantity' => '1']],
        ]);

        foreach ([$other->public_id, (string) Str::uuid()] as $mark) {
            try {
                app(TreatmentPlanService::class)->save($doctor, $visit->refresh(), $this->plan($package, $mark));
                $this->fail('A wrong package mark was stored.');
            } catch (ValidationException $refused) {
                $this->assertArrayHasKey('medicines', $refused->errors());
            }
        }

        app(PackageCatalogueService::class)->setActive($this->director, $package, false, ['lock_version' => 1, 'idempotency_key' => (string) Str::uuid()]);
        $this->expectException(ValidationException::class);
        app(TreatmentPlanService::class)->save($doctor, $visit->refresh(), $this->plan($package->refresh()));
    }
}

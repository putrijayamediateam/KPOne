<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\DiagnosisPreset;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
use App\Domain\Clinical\Packages\PackageSuggestions;
use App\Domain\Clinical\Services\ClinicalEncounterService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Services\PricePublicationService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PKG-3 (owner, 14 Dec 2026; PACKAGE-DESIGN.md sections 1 and 4): rules-only package suggestions for the attending
 * doctor on the Consultation page. Self-pay visits, priced packages, at most five, most rules matched first.
 */
class PackageSuggestionsTest extends ClinicalTestCase
{
    private User $director;

    private PriceBook $book;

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
        $charge = $references->createServiceCharge($this->director, $this->service, ['code' => 'SYN-LAB', 'display_name' => 'Synthetic lipid profile']);
        $this->publish($charge, 5000);
    }

    private function publish(ChargeDefinition $charge, int $sen): void
    {
        $version = (int) DB::table('price_entries')->where('price_book_id', $this->book->id)->where('charge_definition_id', $charge->id)->max('version');
        app(PricePublicationService::class)->publish($this->director, $this->book, $charge, $sen, $version, $this->branch->id, true);
    }

    /** @param array<string, mixed> $rules */
    private function package(string $code, array $rules, ?int $priceSen = 4000): CataloguePackage
    {
        $package = app(PackageCatalogueService::class)->save($this->director, null, [
            'idempotency_key' => (string) Str::uuid(), 'code' => $code, 'display_name' => "Synthetic {$code}",
            'items' => [['type' => 'service', 'public_id' => $this->service->public_id, 'quantity' => '1']],
            'diagnosis_ids' => [], ...$rules,
        ]);
        if ($priceSen !== null) {
            $this->publish(ChargeDefinition::query()->where('catalogue_package_id', $package->id)->sole(), $priceSen);
        }

        return $package;
    }

    private function preset(string $name, ?string $code = null): int
    {
        $preset = new DiagnosisPreset;
        $preset->forceFill(['organisation_id' => $this->organisation->id, 'name' => $name, 'normalized_name' => mb_strtolower($name),
            'icd10_code' => $code, 'status' => 'approved', 'created_by_user_id' => $this->director->id])->save();

        return $preset->id;
    }

    /** A serving consultation: a 45-year-old woman, BMI 31.2, diagnosed "Type 2  diabetes" (E11). @return array{User, Visit, ClinicalEncounter} */
    private function consultation(): array
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $visit->patient->forceFill(['date_of_birth' => now('Asia/Kuala_Lumpur')->subYears(45)->subDay()->toDateString(), 'sex' => 'female'])->save();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        app(ClinicalEncounterService::class)->update($doctor, $visit->refresh(), $this->aggregate($encounter->refresh(), [
            'vitals' => ['weight_kg' => 80, 'height_cm' => 160],
            'diagnoses' => [['diagnosis_text' => ' Type 2   DIABETES ', 'diagnosis_code' => null, 'code_system' => null, 'is_primary' => true]],
        ]));

        return [$doctor, $visit->refresh(), $encounter->refresh()];
    }

    /** @return list<array<string, mixed>> */
    private function cards(User $doctor, Visit $visit): array
    {
        $cards = [];
        $this->actingAs($doctor)->get(route('encounters.show', $visit))->assertOk()
            ->assertInertia(function (Assert $page) use (&$cards): void {
                $cards = $page->toArray()['props']['clinical']['packageSuggestions'];
            });

        return $cards;
    }

    public function test_matching_priced_packages_are_suggested_with_their_reasons_most_rules_first(): void
    {
        [$doctor, $visit] = $this->consultation();
        $this->package('PKG-ONE', ['rule_min_age' => 40]);
        $this->package('PKG-ALL', ['rule_min_age' => 40, 'rule_max_age' => 60, 'rule_sex' => 'female', 'rule_min_bmi' => 30,
            'diagnosis_ids' => [$this->preset('Type 2 diabetes', 'E11')]], 3500);

        $cards = $this->cards($doctor, $visit);
        $this->assertSame(['PKG-ALL', 'PKG-ONE'], array_column($cards, 'code'));
        $this->assertSame(['Age 45', 'Female', 'BMI 31.2', 'Diagnosis: Type 2 diabetes'], $cards[0]['reasons']);
        $this->assertSame([3500, 1500, ['Synthetic lipid profile']], [$cards[0]['priceSen'], $cards[0]['savingSen'], $cards[0]['contents']]);
        $this->assertSame(['Age 45'], $cards[1]['reasons']);
    }

    public function test_packages_that_miss_a_rule_have_no_rules_no_price_or_are_archived_are_not_suggested(): void
    {
        [$doctor, $visit] = $this->consultation();
        $this->package('PKG-MALE', ['rule_sex' => 'male']);
        $this->package('PKG-YOUNG', ['rule_max_age' => 30]);
        $this->package('PKG-THIN', ['rule_max_bmi' => 25]);
        $this->package('PKG-DX', ['diagnosis_ids' => [$this->preset('Asthma', 'J45')]]);
        $this->package('PKG-NORULE', []);
        $this->package('PKG-NOPRICE', ['rule_min_age' => 18], null);
        $archived = $this->package('PKG-OLD', ['rule_min_age' => 18]);
        app(PackageCatalogueService::class)->setActive($this->director, $archived, false, ['lock_version' => 1, 'idempotency_key' => (string) Str::uuid()]);
        // Not lower than the item: still suggested (the owner allowed such a price), with no saving shown.
        $this->package('PKG-DEAR', ['rule_min_age' => 18], 6000);

        $cards = $this->cards($doctor, $visit);
        $this->assertSame(['PKG-DEAR'], array_column($cards, 'code'));
        $this->assertNull($cards[0]['savingSen']);
    }

    public function test_a_diagnosis_matches_by_its_icd10_code_too_and_at_most_five_are_shown(): void
    {
        [$doctor, $visit, $encounter] = $this->consultation();
        app(ClinicalEncounterService::class)->update($doctor, $visit, $this->aggregate($encounter, [
            'diagnoses' => [['diagnosis_text' => 'Synthetic other wording', 'diagnosis_code' => 'e11', 'code_system' => 'ICD-10', 'is_primary' => true]],
        ]));
        // Two rules, so it ranks above the five one-rule packages and the sixth package is cut.
        $this->package('PKG-CODE', ['rule_min_age' => 18, 'diagnosis_ids' => [$this->preset('Diabetes mellitus type 2', 'E11')]]);
        foreach (range(1, 5) as $n) {
            $this->package("PKG-AGE{$n}", ['rule_min_age' => 18]);
        }

        $cards = $this->cards($doctor, $visit->refresh());
        $this->assertCount(PackageSuggestions::MAX, $cards);
        $this->assertSame(['PKG-CODE', ['Age 45', 'Diagnosis: Diabetes mellitus type 2']], [$cards[0]['code'], $cards[0]['reasons']]);
        $this->assertNotContains('PKG-AGE5', array_column($cards, 'code'));
    }

    public function test_panel_visits_other_people_and_a_consultation_not_being_acted_on_get_none(): void
    {
        [$doctor, $visit, $encounter] = $this->consultation();
        $this->package('PKG-ANY', ['rule_min_age' => 18]);
        $suggestions = app(PackageSuggestions::class);
        $encounter->load(['visit.patient', 'visit.branch', 'diagnoses']);

        $this->assertCount(1, $suggestions->forEncounter($doctor, $encounter, true, 31.3));
        $this->assertSame([], $suggestions->forEncounter($doctor, $encounter, false, 31.3));
        $this->assertSame([], $suggestions->forEncounter($this->director, $encounter, true, 31.3));
        $encounter->visit->setAttribute('coverage_type', 'panel');
        $this->assertSame([], $suggestions->forEncounter($doctor, $encounter, true, 31.3));
    }
}

<?php

namespace App\Domain\Clinical\Packages;

use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\EncounterDiagnosis;
use App\Domain\Clinical\Services\TreatmentPlanDirectoryService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * PKG-3 (owner, 14 Dec 2026; PACKAGE-DESIGN.md sections 1 and 4): soft package suggestions for the attending doctor on
 * the Consultation page. Rules only, no AI: the same inputs always give the same answer. Self-pay visits only, and only
 * packages with a price at this branch. Nothing is stored and nothing reaches the patient.
 */
final class PackageSuggestions
{
    public const MAX = 5;

    public function __construct(private PackagePrices $prices) {}

    /**
     * @param  bool  $canAct  the consultation is in progress and may be acted on (ClinicalEncounterDirectoryService)
     * @return list<array<string, mixed>>
     */
    public function forEncounter(User $actor, ClinicalEncounter $encounter, bool $canAct, ?float $bmi): array
    {
        $visit = $encounter->visit;
        // The doctor only: the attending clinician, while the consultation is theirs to act on. Panel visits keep
        // item-by-item billing (owner, 14 Dec 2026), so they get no package suggestions.
        if (! $canAct || $actor->id !== $encounter->attending_clinician_user_id || $visit->coverage_type === 'panel') {
            return [];
        }
        $patient = $visit->patient;
        $age = $patient->date_of_birth === null ? null
            : CarbonImmutable::parse($patient->date_of_birth->toDateString())->diff(CarbonImmutable::now($visit->branch->timezone)->startOfDay())->y;
        $codes = $encounter->diagnoses->map(fn (EncounterDiagnosis $d): string => mb_strtolower(trim((string) $d->diagnosis_code)))->filter()->values()->all();
        $names = $encounter->diagnoses->map(fn (EncounterDiagnosis $d): string => $this->normalise($d->diagnosis_text))->filter()->values()->all();

        $cards = $this->cards($encounter, fn (CataloguePackage $package): ?array => $this->match($package, $age, $patient->sex, $bmi, $codes, $names));
        // Most rules matched first; then by name, so the order never changes between loads.
        usort($cards, fn (array $a, array $b): int => [count($b['reasons']), $a['name']] <=> [count($a['reasons']), $b['name']]);

        return array_slice($cards, 0, self::MAX);
    }

    /**
     * PKG-5: every package that could be ordered at this Self-pay visit, whatever its rules, for Iris to choose from. The
     * caller holds the consultation authority (ConsultationHelper locks it); Panel visits get none.
     *
     * @return list<array<string, mixed>>
     */
    public function orderable(ClinicalEncounter $encounter): array
    {
        return $encounter->visit->coverage_type === 'panel' ? [] : $this->cards($encounter, fn (): array => []);
    }

    /**
     * Cards for the active packages that have a price at this branch and whose items are all still in the catalogue.
     *
     * @param  callable(CataloguePackage): ?list<string>  $reasons  null leaves the package out
     * @return list<array<string, mixed>>
     */
    private function cards(ClinicalEncounter $encounter, callable $reasons): array
    {
        $visit = $encounter->visit;
        $books = $this->prices->selfPayBooks($encounter->organisation_id);
        $branchBook = $books->first(fn (PriceBook $book): bool => $book->branch_id === $visit->branch_id);
        $clinicWide = $books->first(fn (PriceBook $book): bool => $book->branch_id === null);
        if ($branchBook === null && $clinicWide === null) {
            return [];
        }

        $packages = CataloguePackage::query()->where('organisation_id', $encounter->organisation_id)->where('is_active', true)
            ->with(['items.service', 'items.medicine', 'diagnoses:id,name,normalized_name,icd10_code'])
            ->orderBy('display_name')->get();
        $charges = ChargeDefinition::query()->where('organisation_id', $encounter->organisation_id)
            ->where('type', 'package')->where('is_active', true)->pluck('id', 'catalogue_package_id');

        $cards = [];
        foreach ($packages as $package) {
            $why = $reasons($package);
            $chargeId = $charges->get($package->id);
            if ($why === null || $chargeId === null) {
                continue;
            }
            // A package with an item no longer in the catalogue cannot be ordered, so it is not suggested.
            if ($package->items->contains(fn (CataloguePackageItem $item): bool => ! (bool) ($item->service ?? $item->medicine)?->is_active)) {
                continue;
            }
            // Billing's order: the branch's own Self-pay book, then the clinic-wide one.
            $price = ($branchBook ? $this->prices->current($chargeId, $branchBook) : null)
                ?? ($clinicWide ? $this->prices->current($chargeId, $clinicWide) : null);
            if ($price === null) {
                continue; // A package with no price at this branch is never suggested there.
            }
            $items = $this->prices->itemsTotal($package, $branchBook ?? $clinicWide, $books);
            $cards[] = [
                'publicId' => $package->public_id, 'code' => $package->code, 'name' => $package->display_name,
                'doctorNote' => $package->doctor_note,
                'contents' => $package->items->map(fn (CataloguePackageItem $item): string => trim(
                    (string) ($item->service ?? $item->medicine)?->display_name
                    .(rtrim(rtrim((string) $item->quantity, '0'), '.') === '1' ? '' : ' × '.rtrim(rtrim((string) $item->quantity, '0'), '.'))
                ))->values()->all(),
                'priceSen' => $price['amountSen'],
                'savingSen' => $items['totalSen'] !== null && $items['totalSen'] > $price['amountSen'] ? $items['totalSen'] - $price['amountSen'] : null,
                'reasons' => $why,
                // PKG-4a: what Add package puts into the treatment plan, in the medicine search's own shape.
                'medicines' => $package->items->whereNotNull('medicine_catalogue_item_id')->map(fn (CataloguePackageItem $item): array => $this->medicine($item))->values()->all(),
                'services' => $package->items->whereNotNull('clinical_service_catalogue_item_id')->map(fn (CataloguePackageItem $item): array => [
                    'publicId' => $item->service->public_id, 'code' => $item->service->code, 'displayName' => $item->service->display_name,
                    'unit' => $item->service->order_unit, 'quantity' => $this->number($item->quantity),
                ])->values()->all(),
            ];
        }

        return $cards;
    }

    /**
     * Every rule a package sets must match; a package with no rules is never suggested automatically.
     *
     * @param  array<int, string>  $codes
     * @param  array<int, string>  $names
     * @return list<string>|null the reasons shown to the doctor, or null when it does not match
     */
    private function match(CataloguePackage $package, ?int $age, ?string $sex, ?float $bmi, array $codes, array $names): ?array
    {
        $reasons = [];
        if ($package->rule_min_age !== null || $package->rule_max_age !== null) {
            if ($age === null || ($package->rule_min_age !== null && $age < $package->rule_min_age) || ($package->rule_max_age !== null && $age > $package->rule_max_age)) {
                return null;
            }
            $reasons[] = "Age {$age}";
        }
        if ($package->rule_sex !== null) {
            if ($sex !== $package->rule_sex) {
                return null;
            }
            $reasons[] = $sex === 'female' ? 'Female' : 'Male';
        }
        if ($package->rule_min_bmi !== null || $package->rule_max_bmi !== null) {
            if ($bmi === null || ($package->rule_min_bmi !== null && $bmi < (float) $package->rule_min_bmi) || ($package->rule_max_bmi !== null && $bmi > (float) $package->rule_max_bmi)) {
                return null;
            }
            $reasons[] = 'BMI '.number_format($bmi, 1);
        }
        if ($package->diagnoses->isNotEmpty()) {
            $hit = $package->diagnoses->first(fn ($preset): bool => in_array($preset->normalized_name, $names, true)
                || ($preset->icd10_code !== null && in_array(mb_strtolower(trim($preset->icd10_code)), $codes, true)));
            if ($hit === null) {
                return null;
            }
            $reasons[] = 'Diagnosis: '.$hit->name;
        }

        return $reasons === [] ? null : $reasons;
    }

    /**
     * A package medicine as the medicine search presents it, with the package's own quantity and directions first
     * (owner, 14 Dec 2026: agreed with a doctor before the package is set up) and the medicine's defaults after.
     *
     * @return array<string, mixed>
     */
    private function medicine(CataloguePackageItem $item): array
    {
        $own = $item->dosage_amount !== null;

        return [
            ...TreatmentPlanDirectoryService::presentMedicine($item->medicine),
            'usualQuantity' => $this->number($item->quantity),
            'defaultDosageAmount' => $own ? $this->number($item->dosage_amount) : $item->medicine->default_dosage_amount,
            'defaultDosageUnit' => $own ? $item->dosage_unit : $item->medicine->default_dosage_unit,
            'defaultFrequency' => $item->frequency ?? $item->medicine->default_frequency,
            'defaultDuration' => $item->duration ?? $item->medicine->default_duration,
            'defaultInstruction' => $item->instruction ?? $item->medicine->default_instruction,
        ];
    }

    private function number(mixed $value): string
    {
        return rtrim(rtrim((string) $value, '0'), '.');
    }

    /** The diagnosis presets' own normalisation (DiagnosisPresetSettingsService): single spaces, trimmed, lower case. */
    private function normalise(?string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $name) ?? ''));
    }
}

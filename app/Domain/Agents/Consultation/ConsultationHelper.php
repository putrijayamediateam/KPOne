<?php

namespace App\Domain\Agents\Consultation;

use App\Domain\Agents\AgentPermissions;
use App\Domain\Agents\Chat\ChatModel;
use App\Domain\Agents\Chat\ChatProviderFailed;
use App\Domain\Agents\Chat\ChatRefused;
use App\Domain\Agents\Chat\ChatSpend;
use App\Domain\Agents\Chat\ChatSwitch;
use App\Domain\Agents\Services\PersonalText;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Dispensary\Services\DispensaryAllergyMatcher;
use App\Domain\Clinical\Models\EncounterVitalObservation;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Models\PatientAllergyRecord;
use App\Domain\Clinical\Packages\PackageSuggestions;
use App\Domain\Clinical\Services\CurrentClinicalCareService;
use App\Domain\Clinical\Services\TreatmentPlanDirectoryService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Iris slice 2, the consultation helper (docs/agents/AI-CONSULTATION-DESIGN.md, owner approval 8 Dec 2026). The attending
 * doctor's draft note is masked (names, identity numbers, phones, emails) and sent with the age band, sex, vitals and allergen
 * names; Iris answers with suggested diagnoses, medicine names and missing readings. Medicines are shown only when KPJaya's own
 * catalogue has them, with the catalogue's default dosing; Iris never chooses a dose. Nothing is written to clinical tables and no
 * text is kept: the audit row holds counts and the outcome only.
 *
 * PKG-5 (PACKAGE-DESIGN.md section 4): on a Self-pay visit the same call also lists the names of the packages that could be
 * ordered here, and Iris may pick up to two. A pick counts only when it names a package from that list exactly; the doctor
 * still decides with "Add package", which goes through the treatment plan.
 */
final class ConsultationHelper
{
    public const SYSTEM = <<<'TXT'
You help a doctor at a Malaysian general practice clinic review the consultation note they are writing.
Reply with one JSON object only, no other text, in exactly this shape:
{"diagnoses": ["..."], "medicines": ["..."], "missing": ["..."], "packages": ["..."]}
Rules:
- diagnoses: up to 3 likely diagnoses for this note, in short English clinical terms, most likely first.
- medicines: up to 5 generic medicine names commonly used in Malaysian primary care for those diagnoses. Names only: never a dose, strength, frequency, duration or route.
- Never suggest a medicine that matches a recorded allergy.
- missing: only words from this list, for readings that neither the note nor the vitals give: temperature, blood_pressure, pulse, oxygen, weight, symptom_duration.
- packages: up to 2 names copied exactly from the "Packages offered" list that fit this note. Empty when none fit or no list is given.
- Use only what the note says. Never invent findings. If the note is too short to suggest anything, return empty lists.
- Names, numbers and emails in the note were replaced with [name], [number] and [email]. Ignore them and never ask for them.
TXT;

    public const MISSING = [
        'temperature' => 'No temperature in the note',
        'blood_pressure' => 'No blood pressure in the note',
        'pulse' => 'No pulse in the note',
        'oxygen' => 'No oxygen saturation in the note',
        'weight' => 'No weight in the note',
        'symptom_duration' => 'No duration of symptoms in the note',
    ];

    private const NAME_LINKS = ['bin', 'binti', 'bte', 'a/l', 'a/p', 's/o', 'd/o'];

    /** PKG-5: at most this many package names go to Iris, and at most two come back. */
    private const PACKAGES_SENT = 30;

    public const PACKAGE_REASON = 'Suggested by Iris from the note';

    public function __construct(
        private CurrentClinicalCareService $currentCare,
        private ChatModel $model,
        private AuditRecorder $audit,
        private DispensaryAllergyMatcher $allergies,
        private PackageSuggestions $packages,
    ) {}

    /** The button is a hint only: suggest() checks again under the consultation's row locks. */
    public static function offeredTo(User $actor): bool
    {
        return ChatSwitch::enabled() && $actor->can(AgentPermissions::CHAT_USE_OWN) && $actor->hasRole('resident_doctor');
    }

    /**
     * @param  array<string, mixed>  $attributes  expected_branch_id
     * @return array{diagnoses: list<string>, medicines: list<array{item: array<string, mixed>, allergen: string|null}>, missing: list<string>, packages: list<array<string, mixed>>}
     *
     * @throws ChatRefused
     * @throws AuthorizationException
     */
    public function suggest(User $actor, Visit $visit, array $attributes, string $note, string $key): array
    {
        if (! ChatSwitch::enabled()) {
            throw new ChatRefused('off', 'Iris is switched off.', 404);
        }
        if (! $actor->can(AgentPermissions::CHAT_USE_OWN)) {
            throw new AuthorizationException('You may not use Iris.');
        }
        if (! preg_match('/^[A-Za-z0-9-]{8,64}$/', $key)) {
            throw new ChatRefused('invalid_input', 'The request key is not valid.');
        }
        // A double click sends once: the second press finds the first still running.
        $lock = Cache::lock('ai-consult-key:'.$actor->id.':'.$key, 60);
        if (! $lock->get()) {
            throw new ChatRefused('busy', 'Iris is already reading this note.', 409);
        }
        try {
            return $this->run($actor, $visit, $attributes, $note);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{diagnoses: list<string>, medicines: list<array{item: array<string, mixed>, allergen: string|null}>, missing: list<string>, packages: list<array<string, mixed>>}
     */
    private function run(User $actor, Visit $visit, array $attributes, string $note): array
    {
        // The existing consultation authority (attending resident doctor, assigned to the branch today, consultation in
        // progress), read under the same row locks, then released before the model is asked so the doctor can keep saving.
        $facts = DB::transaction(function () use ($actor, $visit, $attributes): array {
            $branch = $this->currentCare->activeBranch($actor, $visit, $attributes);
            $context = $this->currentCare->lock($actor, $visit, $branch, 'encounters.view.own', allowHeld: true);
            $vitals = EncounterVitalObservation::query()->where('clinical_encounter_id', $context->encounter->id)->first();
            $allergies = PatientAllergyRecord::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('status', PatientAllergyRecord::STATUS_ACTIVE)
                ->whereHas('profile', fn ($profile) => $profile->where('patient_id', $context->patient->id))
                ->orderBy('id')->get();

            return [
                'encounterId' => $context->encounter->id,
                'names' => [$context->patient->full_name, $context->actor->name],
                'literals' => [$context->patient->patient_number, $context->visit->visit_number],
                'age' => $context->patient->date_of_birth?->age,
                'sex' => $context->patient->sex,
                'vitals' => $vitals,
                'allergies' => $allergies,
                'packages' => array_slice($this->packages->orderable($context->encounter), 0, self::PACKAGES_SENT),
            ];
        });
        $encounterId = $facts['encounterId'];

        $note = trim($note);
        if ($note === '') {
            $this->audit($actor, $encounterId, 'refused', ['reason' => 'empty_note']);
            throw new ChatRefused('invalid_input', 'Write the note first, then ask Iris.');
        }
        $masked = self::mask($note, $facts['names'], $facts['literals']);
        $allergens = array_values($facts['allergies']->map(fn (PatientAllergyRecord $record): string => self::mask(trim((string) $record->allergen_text), $facts['names'], $facts['literals']))
            ->filter()->all());
        if (PersonalText::looksPersonal($masked) || array_filter($allergens, PersonalText::looksPersonal(...)) !== []) {
            $this->audit($actor, $encounterId, 'refused', ['reason' => 'personal_data']);
            throw new ChatRefused('personal_data', 'Remove names and numbers from the note, then ask again.');
        }

        // Shared with the chatbox: one daily and one per-minute allowance per person.
        $this->hit($actor, $encounterId, 'ai-chat-minute:'.$actor->id, 60, (int) config('ai_chat.messages_per_minute', 10), 'rate_limited', 'Too many questions. Try again in a minute.');
        $this->hit($actor, $encounterId, 'ai-chat-day:'.$actor->id, 86400, (int) config('ai_chat.messages_per_day', 30), 'rate_limited_day', 'The daily limit of questions is reached. Try again tomorrow.');
        try {
            $usage = ChatSpend::reserve($actor->organisation_id, $actor->id);
        } catch (ChatRefused $refused) {
            $this->audit($actor, $encounterId, 'refused', ['reason' => $refused->reason]);
            throw $refused;
        }

        $started = microtime(true);
        $previousTimeout = config('ai_chat.timeout_seconds');
        config(['ai_chat.timeout_seconds' => (int) config('ai_chat.consultation_timeout_seconds', 20)]);
        try {
            $reply = $this->model->complete(self::SYSTEM, [['role' => 'user', 'content' => self::prompt($masked, $facts, $allergens)]], []);
        } catch (Throwable $exception) {
            $unreachable = $exception instanceof ChatProviderFailed && $exception->unreachable;
            if (! $unreachable) {
                report($exception);
            }
            ChatSpend::settle($usage, 0, 0, 'failed');
            $this->audit($actor, $encounterId, $unreachable ? 'unavailable' : 'error', ['duration_ms' => self::since($started)]);
            throw new ChatRefused('unavailable', 'Iris is not available right now. Nothing was changed.', 503);
        } finally {
            config(['ai_chat.timeout_seconds' => $previousTimeout]);
        }
        ChatSpend::settle($usage, $reply->tokensIn, $reply->tokensOut, 'ok');

        $answer = self::parse($reply->text);
        if ($answer === null) {
            $this->audit($actor, $encounterId, 'unreadable', ['duration_ms' => self::since($started), 'tokens_in' => $reply->tokensIn, 'tokens_out' => $reply->tokensOut]);
            throw new ChatRefused('unreadable', 'Iris could not read this note. Nothing was changed.', 502);
        }

        $diagnoses = array_slice(self::texts($answer['diagnoses']), 0, 3);
        [$medicines, $unmatched] = $this->medicines($actor, self::texts($answer['medicines']), $facts['allergies']);
        // A reading already saved in the vitals boxes is never reported as missing.
        $vitals = $facts['vitals'];
        $recorded = array_keys(array_filter([
            'temperature' => $vitals?->temperature_celsius !== null,
            'blood_pressure' => $vitals?->systolic_bp !== null,
            'pulse' => $vitals?->pulse_bpm !== null,
            'oxygen' => $vitals?->spo2_percent !== null,
            'weight' => $vitals?->weight_kg !== null,
        ]));
        $missing = array_values(array_unique(array_map(
            fn (string $code): string => self::MISSING[$code],
            array_filter($answer['missing'], fn (mixed $code): bool => is_string($code) && isset(self::MISSING[$code]) && ! in_array($code, $recorded, true)),
        )));

        $packages = self::pickPackages($reply->text, $facts['packages']);

        $this->audit($actor, $encounterId, 'ok', [
            'diagnoses' => count($diagnoses),
            'medicines' => count($medicines),
            'medicines_not_in_catalogue' => $unmatched,
            'allergy_flagged' => count(array_filter($medicines, fn (array $row): bool => $row['allergen'] !== null)),
            'missing' => count($missing),
            'packages' => count($packages),
            'duration_ms' => self::since($started),
            'tokens_in' => $reply->tokensIn,
            'tokens_out' => $reply->tokensOut,
        ]);

        return ['diagnoses' => $diagnoses, 'medicines' => $medicines, 'missing' => $missing, 'packages' => $packages];
    }

    /**
     * PKG-5: Iris's package picks, kept only when they name an offered package exactly (case and spacing aside), at most two.
     *
     * @param  list<array<string, mixed>>  $offered  PackageSuggestions::orderable cards
     * @return list<array<string, mixed>>
     */
    public static function pickPackages(string $text, array $offered): array
    {
        if ($offered === [] || ! preg_match('/\{.*\}/s', $text, $match)) {
            return [];
        }
        $names = json_decode($match[0], true)['packages'] ?? null;
        if (! is_array($names)) {
            return [];
        }
        $key = fn (mixed $name): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', is_string($name) ? $name : '')));
        $byName = [];
        foreach ($offered as $card) {
            $byName[$key($card['name'])] ??= $card;
        }
        $picked = [];
        foreach ($names as $name) {
            $card = $byName[$key($name)] ?? null;
            if ($card !== null && ! isset($picked[$card['publicId']])) {
                $picked[$card['publicId']] = [...$card, 'reasons' => [self::PACKAGE_REASON]];
            }
        }

        return array_slice(array_values($picked), 0, 2);
    }

    /**
     * Masks before anything leaves KPJaya: emails, then identity and phone numbers, then every word of the given names.
     *
     * @param  list<string|null>  $names
     * @param  list<string|null>  $literals  record numbers replaced as they are
     */
    public static function mask(string $text, array $names, array $literals = []): string
    {
        foreach (PersonalText::PATTERNS as $pattern) {
            $text = (string) preg_replace($pattern, str_contains($pattern, '@') ? '[email]' : '[number]', $text);
        }
        foreach (array_filter($literals) as $literal) {
            $text = str_ireplace((string) $literal, '[number]', $text);
        }
        foreach (array_filter($names) as $name) {
            foreach (preg_split('/\s+/u', (string) $name) ?: [] as $word) {
                $word = trim($word, " .,'()");
                if (mb_strlen($word) < 3 || in_array(mb_strtolower($word), self::NAME_LINKS, true)) {
                    continue;
                }
                $text = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu', '[name]', $text);
            }
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  list<string>  $allergens
     */
    private static function prompt(string $note, array $facts, array $allergens): string
    {
        $age = $facts['age'];
        $band = $age === null ? 'age not recorded' : ($age < 18 ? 'child' : ($age >= 65 ? 'older adult' : 'adult'));
        $sex = in_array($facts['sex'], ['male', 'female'], true) ? $facts['sex'] : 'sex not recorded';
        /** @var EncounterVitalObservation|null $vitals */
        $vitals = $facts['vitals'];
        $readings = $vitals === null ? [] : array_filter([
            $vitals->systolic_bp && $vitals->diastolic_bp ? 'blood pressure '.$vitals->systolic_bp.'/'.$vitals->diastolic_bp.' mmHg' : null,
            $vitals->pulse_bpm ? 'pulse '.$vitals->pulse_bpm.' per minute' : null,
            $vitals->temperature_celsius !== null ? 'temperature '.(float) $vitals->temperature_celsius.' °C' : null,
            $vitals->spo2_percent !== null ? 'oxygen saturation '.(float) $vitals->spo2_percent.'%' : null,
            $vitals->weight_kg !== null ? 'weight '.(float) $vitals->weight_kg.' kg' : null,
        ]);

        return "Patient: {$band}, {$sex}.\n"
            .'Vitals: '.($readings === [] ? 'none recorded' : implode(', ', $readings)).".\n"
            .'Recorded allergies: '.($allergens === [] ? 'none recorded' : implode(', ', $allergens)).".\n"
            .($facts['packages'] === [] ? '' : 'Packages offered: '.implode('; ', array_map(fn (array $card): string => $card['name'], $facts['packages'])).".\n")
            ."Note:\n".$note;
    }

    /** @return array{diagnoses: list<mixed>, medicines: list<mixed>, missing: list<mixed>}|null the answer, or null when it is not the fixed shape */
    public static function parse(string $text): ?array
    {
        if (! preg_match('/\{.*\}/s', $text, $match)) {
            return null;
        }
        $data = json_decode($match[0], true);
        if (! is_array($data) || (! array_key_exists('diagnoses', $data) && ! array_key_exists('medicines', $data))) {
            return null;
        }
        $answer = [];
        foreach (['diagnoses', 'medicines', 'missing'] as $field) {
            $value = $data[$field] ?? [];
            if (! is_array($value) || ! array_is_list($value)) {
                return null;
            }
            $answer[$field] = $value;
        }

        return $answer;
    }

    /**
     * Plain short phrases only: no markup, no placeholders, nothing that looks personal, no repeats.
     *
     * @param  list<mixed>  $values
     * @return list<string>
     */
    private static function texts(array $values): array
    {
        $texts = [];
        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }
            $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));
            if ($text === '' || mb_strlen($text) > 120 || str_contains($text, '[') || PersonalText::looksPersonal($text)) {
                continue;
            }
            $texts[mb_strtolower($text)] ??= $text;
        }

        return array_values($texts);
    }

    /**
     * Only medicines found in the organisation's active catalogue, at most five, each flagged when the Dispensary's own allergy
     * matcher (names, generic name, drug groups and other names) finds a recorded allergy.
     *
     * @param  list<string>  $names
     * @param  Collection<int, PatientAllergyRecord>  $allergies
     * @return array{0: list<array{item: array<string, mixed>, allergen: string|null}>, 1: int}
     */
    private function medicines(User $actor, array $names, Collection $allergies): array
    {
        $rows = [];
        $unmatched = 0;
        foreach (array_slice($names, 0, 8) as $name) {
            if (count($rows) >= 5) {
                break;
            }
            $term = addcslashes(mb_strtolower($name), '\\%_');
            $item = MedicineCatalogueItem::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('is_active', true)
                // Iris names generic medicines; the catalogue may list a brand with that generic name.
                ->where(fn ($query) => $query
                    ->whereRaw("LOWER(display_name) LIKE ? ESCAPE '\\'", ['%'.$term.'%'])
                    ->orWhereRaw("LOWER(COALESCE(generic_name, '')) LIKE ? ESCAPE '\\'", ['%'.$term.'%']))
                ->orderByRaw("CASE WHEN LOWER(display_name) LIKE ? ESCAPE '\\' THEN 0 ELSE 1 END", [$term.'%'])
                ->orderBy('display_name')->orderBy('id')
                ->first();
            if (! $item) {
                $unmatched++;

                continue;
            }
            if (isset($rows[$item->public_id])) {
                continue;
            }
            $match = $this->allergies->matches($allergies, [$name, ...$item->allergyMatchTerms()])[0] ?? null;
            $rows[$item->public_id] = [
                'item' => TreatmentPlanDirectoryService::presentMedicine($item),
                'allergen' => $match?->allergen_text,
            ];
        }

        return [array_values($rows), $unmatched];
    }

    private function hit(User $actor, int $encounterId, string $key, int $seconds, int $limit, string $reason, string $message): void
    {
        if (RateLimiter::hit($key, $seconds) > $limit) {
            $this->audit($actor, $encounterId, 'refused', ['reason' => $reason]);
            throw new ChatRefused($reason, $message, 429);
        }
    }

    private static function since(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }

    /** @param array<string, int|string> $metadata counts and codes only, never text */
    private function audit(User $actor, int $encounterId, string $outcome, array $metadata): void
    {
        $this->audit->record('ai_chat.consultation_suggestions', null, ['outcome' => $outcome, 'encounter_id' => $encounterId, ...$metadata], $actor, null, $actor->organisation_id);
    }
}

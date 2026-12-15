<?php

namespace App\Domain\Clinical\Packages;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\DiagnosisPreset;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Organisation\Models\Organisation;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * PKG-1 (owner, 14 Dec 2026; docs/teams/catalogue-settings/PACKAGE-DESIGN.md): the Director and the Administrator set up
 * packages, their contents and the rules that decide when the doctor is shown one. Prices come in PKG-2.
 */
final class PackageCatalogueService
{
    public const PERMISSION = 'catalogue.packages.manage.organisation';

    /** PKG-4a: a package medicine's default directions (the medicine catalogue's own default fields). */
    public const DIRECTIONS = ['dosage_amount', 'dosage_unit', 'frequency', 'duration', 'instruction'];

    public const PUBLISH_PERMISSION = 'prices.publish.organisation';

    public const MAX_ITEMS = 20;

    public function __construct(private AuditRecorder $audit, private PackagePrices $prices) {}

    /** @return array<string, mixed> */
    public function page(User $actor): array
    {
        // PKG-2 (owner, 14 Dec 2026): package prices are published like every price, so the price publishers (the
        // Finance Officer among them) open this page too; only package managers change contents and rules.
        $canManage = $actor->can(self::PERMISSION);
        $canPublish = $actor->can(self::PUBLISH_PERMISSION);
        if (! $canManage && ! $canPublish) {
            throw new AuthorizationException('You may not open packages.');
        }
        $this->authorizeActive($actor);
        $org = $actor->organisation_id;
        $books = $this->prices->selfPayBooks($org);
        $charges = ChargeDefinition::query()->where('organisation_id', $org)->where('type', 'package')->get(['id', 'public_id', 'catalogue_package_id'])->keyBy('catalogue_package_id');
        $packages = CataloguePackage::query()->where('organisation_id', $org)
            ->with(['items.service:id,public_id,code,display_name,order_unit', 'items.medicine:id,public_id,code,display_name,order_unit', 'diagnoses:id,name'])
            ->orderByDesc('is_active')->orderBy('display_name')->get();

        return [
            'packages' => $packages->map(fn (CataloguePackage $package): array => [
                ...$this->row($package),
                ...$this->priceRow($package, $charges->get($package->id), $books),
            ])->values()->all(),
            'canManage' => $canManage,
            'canPublish' => $canPublish,
            'priceBooks' => $books->map(fn (PriceBook $book): array => ['publicId' => $book->public_id, 'name' => $book->name, 'branchId' => $book->branch_id])->values()->all(),
            'options' => $canManage ? [
                'services' => ClinicalServiceCatalogueItem::query()->where('organisation_id', $org)->where('is_active', true)
                    ->orderBy('display_name')->get(['public_id', 'code', 'display_name', 'order_unit'])
                    ->map(fn ($s): array => ['type' => 'service', 'publicId' => $s->public_id, 'code' => $s->code, 'name' => $s->display_name, 'unit' => $s->order_unit])->values()->all(),
                'medicines' => MedicineCatalogueItem::query()->where('organisation_id', $org)->where('is_active', true)
                    ->orderBy('display_name')->get(['public_id', 'code', 'display_name', 'order_unit'])
                    ->map(fn ($m): array => ['type' => 'medicine', 'publicId' => $m->public_id, 'code' => $m->code, 'name' => $m->display_name, 'unit' => $m->order_unit])->values()->all(),
                'diagnoses' => DiagnosisPreset::query()->where('organisation_id', $org)->where('is_active', true)->where('status', 'approved')
                    ->orderBy('name')->get(['id', 'name'])->map(fn ($d): array => ['id' => $d->id, 'name' => $d->name])->values()->all(),
            ] : ['services' => [], 'medicines' => [], 'diagnoses' => []],
        ];
    }

    /** @param array<string, mixed> $attributes */
    public function save(User $actor, ?CataloguePackage $package, array $attributes): CataloguePackage
    {
        $this->authorize($actor);
        $data = $this->validate($attributes, $package !== null);
        $values = $this->values($data);
        $hash = hash('sha256', json_encode([$package?->public_id, $data['lock_version'] ?? null, $values, $data['items'], $data['diagnosis_ids']], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $package, $data, $values, $hash): CataloguePackage {
            $this->lockOrganisation($actor);
            if ($replayed = $this->replay($actor, $data['idempotency_key'], $hash)) {
                return $replayed;
            }
            $locked = $package ? $this->lockPackage($actor, $package) : null;
            if ($locked && $locked->lock_version !== (int) $data['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => 'This package changed after the page was opened. Reload and review it before saving.']);
            }
            $this->assertUniqueCode($actor->organisation_id, $values['code'], $locked?->id);
            if ($locked === null && ChargeDefinition::query()->where('organisation_id', $actor->organisation_id)->whereRaw('LOWER(code) = ?', [Str::lower($values['code'])])->exists()) {
                // The package's price record takes the package code, and price record codes are unique.
                throw ValidationException::withMessages(['code' => 'This code is already used by another price record. Choose another code.']);
            }
            $items = $this->resolveItems($actor, $data['items']);
            $diagnoses = $this->resolveDiagnoses($actor, $data['diagnosis_ids']);

            $before = $locked ? $this->snapshot($locked) : null;
            $after = $this->proposed($values, $items, $diagnoses);
            $changed = $before === null ? array_keys($after) : array_keys(array_filter($after, fn (mixed $value, string $key): bool => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));
            $target = $locked ?? new CataloguePackage;
            if ($changed !== []) {
                $target->forceFill([
                    ...($locked ? [] : ['public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'is_active' => true, 'created_by_user_id' => $actor->id]),
                    ...$values,
                    'lock_version' => $locked ? $locked->lock_version + 1 : 1,
                    'updated_by_user_id' => $actor->id,
                ])->save();
                // The contents are replaced as a whole; PKG-4 copies them into each visit, so history never reads them.
                CataloguePackageItem::query()->where('catalogue_package_id', $target->id)->delete();
                foreach ($items as $position => $item) {
                    (new CataloguePackageItem)->forceFill(['catalogue_package_id' => $target->id, ...$item, 'position' => $position + 1])->save();
                }
                $target->diagnoses()->sync($diagnoses);
                $this->syncCharge($actor, $target, $locked === null);
                $this->audit->record($before === null ? 'catalogue_package.created' : 'catalogue_package.updated', $target, [
                    'package_public_id' => $target->public_id, 'changed_fields' => $changed, 'record_version' => $target->lock_version,
                ], $actor, organisationId: $actor->organisation_id);
            }
            $this->remember($actor, $data['idempotency_key'], $hash, $target);

            return $target;
        }, 3);
    }

    /** @param array<string, mixed> $attributes */
    public function setActive(User $actor, CataloguePackage $package, bool $active, array $attributes): CataloguePackage
    {
        $this->authorize($actor);
        $data = Validator::make($attributes, ['lock_version' => ['required', 'integer', 'min:1'], 'idempotency_key' => ['required', 'uuid']])->validate();
        $hash = hash('sha256', json_encode([$package->public_id, (int) $data['lock_version'], $active], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $package, $active, $data, $hash): CataloguePackage {
            $this->lockOrganisation($actor);
            if ($replayed = $this->replay($actor, $data['idempotency_key'], $hash)) {
                return $replayed;
            }
            $locked = $this->lockPackage($actor, $package);
            if ($locked->lock_version !== (int) $data['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => 'This package changed after the page was opened. Reload and review it before saving.']);
            }
            if ($locked->is_active !== $active) {
                $locked->forceFill(['is_active' => $active, 'lock_version' => $locked->lock_version + 1, 'updated_by_user_id' => $actor->id])->save();
                $this->audit->record($active ? 'catalogue_package.activated' : 'catalogue_package.archived', $locked, [
                    'package_public_id' => $locked->public_id, 'changed_fields' => ['is_active'], 'record_version' => $locked->lock_version,
                ], $actor, organisationId: $actor->organisation_id);
            }
            $this->remember($actor, $data['idempotency_key'], $hash, $locked);

            return $locked;
        }, 3);
    }

    /** @return array<string, mixed> */
    private function row(CataloguePackage $package): array
    {
        return [
            'publicId' => $package->public_id, 'code' => $package->code, 'name' => $package->display_name,
            'doctorNote' => $package->doctor_note, 'isActive' => $package->is_active, 'lockVersion' => $package->lock_version,
            'rules' => [
                'minAge' => $package->rule_min_age, 'maxAge' => $package->rule_max_age, 'sex' => $package->rule_sex,
                'minBmi' => $package->rule_min_bmi === null ? null : (float) $package->rule_min_bmi,
                'maxBmi' => $package->rule_max_bmi === null ? null : (float) $package->rule_max_bmi,
                'diagnoses' => $package->diagnoses->map(fn (DiagnosisPreset $d): array => ['id' => $d->id, 'name' => $d->name])->values()->all(),
            ],
            'items' => $package->items->map(function (CataloguePackageItem $item): array {
                $source = $item->service ?? $item->medicine;

                return [
                    'type' => $item->service ? 'service' : 'medicine', 'publicId' => $source?->public_id, 'code' => $source?->code,
                    'name' => $source?->display_name,
                    'unit' => $source?->order_unit, 'quantity' => rtrim(rtrim((string) $item->quantity, '0'), '.'),
                    'dosageAmount' => $item->dosage_amount === null ? null : rtrim(rtrim((string) $item->dosage_amount, '0'), '.'),
                    'dosageUnit' => $item->dosage_unit, 'frequency' => $item->frequency, 'duration' => $item->duration, 'instruction' => $item->instruction,
                ];
            })->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function validate(array $attributes, bool $existing): array
    {
        $validator = Validator::make($attributes, [
            'idempotency_key' => ['required', 'uuid'],
            'lock_version' => [$existing ? 'required' : 'prohibited', 'integer', 'min:1'],
            'code' => ['required', 'string', 'max:32', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/'],
            'display_name' => ['required', 'string', 'max:120'],
            'doctor_note' => ['nullable', 'string', 'max:500'],
            'rule_min_age' => ['nullable', 'integer', 'min:0', 'max:130'],
            'rule_max_age' => ['nullable', 'integer', 'min:0', 'max:130', Rule::when(fn ($input): bool => $input->rule_min_age !== null, 'gte:rule_min_age')],
            'rule_sex' => ['nullable', Rule::in(['female', 'male'])],
            'rule_min_bmi' => ['nullable', 'numeric', 'between:10,80'],
            'rule_max_bmi' => ['nullable', 'numeric', 'between:10,80', Rule::when(fn ($input): bool => $input->rule_min_bmi !== null, 'gte:rule_min_bmi')],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.type' => ['required', Rule::in(['service', 'medicine'])],
            'items.*.public_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
            // PKG-4a: a medicine's default directions, agreed with a doctor; empty falls back to the medicine's own defaults.
            'items.*.dosage_amount' => ['nullable', 'numeric', 'gt:0', 'max:1000000', 'required_with:items.*.dosage_unit'],
            'items.*.dosage_unit' => ['nullable', 'string', 'max:100', 'required_with:items.*.dosage_amount'],
            'items.*.frequency' => ['nullable', 'string', 'max:200'],
            'items.*.duration' => ['nullable', 'string', 'max:100'],
            'items.*.instruction' => ['nullable', 'string', 'max:200'],
            'diagnosis_ids' => ['present', 'array', 'max:20'],
            'diagnosis_ids.*' => ['integer', 'distinct'],
        ], [
            'items.required' => 'Add at least one service or medicine to the package.',
            'items.min' => 'Add at least one service or medicine to the package.',
            'items.*.dosage_amount.required_with' => 'Give the dose amount with its unit.',
            'items.*.dosage_unit.required_with' => 'Give the dose unit with its amount.',
            'rule_max_age.gte' => 'The highest age must not be lower than the lowest age.',
            'rule_max_bmi.gte' => 'The highest BMI must not be lower than the lowest BMI.',
        ]);
        $validator->after(function ($validator) use ($attributes): void {
            $keys = array_map(fn (array $item): string => ($item['type'] ?? '').':'.($item['public_id'] ?? ''), array_filter((array) ($attributes['items'] ?? []), 'is_array'));
            if (count($keys) !== count(array_unique($keys))) {
                $validator->errors()->add('items', 'Each service or medicine may appear once; change its quantity instead.');
            }
        });

        return $validator->validate();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data): array
    {
        $note = trim((string) ($data['doctor_note'] ?? ''));
        $bmi = fn (string $key): ?string => isset($data[$key]) ? number_format((float) $data[$key], 1, '.', '') : null;

        return [
            'code' => Str::upper(trim($data['code'])), 'display_name' => trim($data['display_name']), 'doctor_note' => $note === '' ? null : $note,
            'rule_min_age' => isset($data['rule_min_age']) ? (int) $data['rule_min_age'] : null,
            'rule_max_age' => isset($data['rule_max_age']) ? (int) $data['rule_max_age'] : null,
            'rule_sex' => $data['rule_sex'] ?? null, 'rule_min_bmi' => $bmi('rule_min_bmi'), 'rule_max_bmi' => $bmi('rule_max_bmi'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function resolveItems(User $actor, array $items): array
    {
        $resolved = [];
        foreach ($items as $index => $item) {
            $model = $item['type'] === 'service' ? ClinicalServiceCatalogueItem::class : MedicineCatalogueItem::class;
            $id = $model::query()->where('organisation_id', $actor->organisation_id)->where('public_id', $item['public_id'])->where('is_active', true)->value('id');
            if ($id === null) {
                throw ValidationException::withMessages(["items.$index.public_id" => 'Choose an active service or medicine from this clinic\'s catalogue.']);
            }
            $resolved[] = [
                'clinical_service_catalogue_item_id' => $item['type'] === 'service' ? $id : null,
                'medicine_catalogue_item_id' => $item['type'] === 'medicine' ? $id : null,
                'quantity' => number_format((float) $item['quantity'], 3, '.', ''),
                ...$this->directions($item['type'] === 'medicine' ? $item : []),
            ];
        }

        return $resolved;
    }

    /**
     * A medicine's default directions in their stored form; services carry none.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, ?string>
     */
    private function directions(array $item): array
    {
        $text = fn (string $key): ?string => ($value = trim((string) ($item[$key] ?? ''))) === '' ? null : $value;
        $amount = $item['dosage_amount'] ?? null;

        return [
            'dosage_amount' => $amount === null || $amount === '' ? null : number_format((float) $amount, 3, '.', ''),
            'dosage_unit' => $text('dosage_unit'), 'frequency' => $text('frequency'), 'duration' => $text('duration'), 'instruction' => $text('instruction'),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function resolveDiagnoses(User $actor, array $ids): array
    {
        $found = DiagnosisPreset::query()->where('organisation_id', $actor->organisation_id)->whereIn('id', $ids)
            ->where('is_active', true)->where('status', 'approved')->pluck('id')->all();
        if (count($found) !== count($ids)) {
            throw ValidationException::withMessages(['diagnosis_ids' => 'Choose diagnoses from the approved diagnosis list.']);
        }

        return array_map('intval', $ids);
    }

    /** @return array<string, mixed> */
    private function snapshot(CataloguePackage $package): array
    {
        return $this->proposed(
            $package->only(['code', 'display_name', 'doctor_note', 'rule_min_age', 'rule_max_age', 'rule_sex', 'rule_min_bmi', 'rule_max_bmi']),
            $package->items()->get()->map(fn (CataloguePackageItem $item): array => ['clinical_service_catalogue_item_id' => $item->clinical_service_catalogue_item_id,
                'medicine_catalogue_item_id' => $item->medicine_catalogue_item_id, 'quantity' => (string) $item->quantity,
                ...$this->directions($item->only(self::DIRECTIONS))])->values()->all(),
            array_values(array_map('intval', $package->diagnoses()->pluck('diagnosis_presets.id')->all())),
        );
    }

    /**
     * The comparable shape of a package, so a save that changes nothing writes nothing.
     *
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $items
     * @param  list<int>  $diagnoses
     * @return array<string, mixed>
     */
    private function proposed(array $values, array $items, array $diagnoses): array
    {
        $bmi = fn (mixed $value): ?string => $value === null ? null : number_format((float) $value, 1, '.', '');
        sort($diagnoses);

        return [
            'code' => $values['code'], 'display_name' => $values['display_name'], 'doctor_note' => $values['doctor_note'],
            'rules' => [$values['rule_min_age'] === null ? null : (int) $values['rule_min_age'], $values['rule_max_age'] === null ? null : (int) $values['rule_max_age'],
                $values['rule_sex'], $bmi($values['rule_min_bmi']), $bmi($values['rule_max_bmi']), array_map('intval', $diagnoses)],
            'items' => array_map(fn (array $item): array => [$item['clinical_service_catalogue_item_id'], $item['medicine_catalogue_item_id'],
                number_format((float) $item['quantity'], 3, '.', ''), ...array_map(fn (string $key): mixed => $item[$key] ?? null, self::DIRECTIONS)], $items),
        ];
    }

    private function replay(User $actor, string $key, string $hash): ?CataloguePackage
    {
        $command = DB::table('catalogue_package_commands')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->lockForUpdate()->first();
        if ($command === null) {
            return null;
        }
        if ($command->payload_hash !== $hash) {
            throw ValidationException::withMessages(['package' => 'This request key was already used with different details. Reload before saving.']);
        }

        return CataloguePackage::query()->whereKey($command->catalogue_package_id)->firstOrFail();
    }

    private function remember(User $actor, string $key, string $hash, CataloguePackage $package): void
    {
        DB::table('catalogue_package_commands')->insert(['organisation_id' => $actor->organisation_id, 'idempotency_key' => $key,
            'payload_hash' => $hash, 'catalogue_package_id' => $package->id, 'created_at' => now()->utc()]);
    }

    private function authorize(User $actor): void
    {
        Gate::forUser($actor)->authorize(self::PERMISSION);
        $this->authorizeActive($actor);
    }

    private function authorizeActive(User $actor): void
    {
        if (! $actor->is_active || ! $actor->organisation_id) {
            throw new AuthorizationException('You may not manage packages.');
        }
    }

    /**
     * PKG-2: every package has one Charge Definition, made with the package and renamed with it, so its price is
     * published, kept in history and audited like every other price. The package row is already locked here.
     */
    private function syncCharge(User $actor, CataloguePackage $package, bool $created): void
    {
        if ($created) {
            $charge = new ChargeDefinition;
            $charge->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'code' => $package->code,
                'type' => 'package', 'display_name' => $package->display_name, 'unit' => 'package',
                'catalogue_package_id' => $package->id, 'source_key' => 'package:'.$package->id, 'is_active' => true])->save();

            return;
        }
        $charge = ChargeDefinition::query()->where('catalogue_package_id', $package->id)->lockForUpdate()->firstOrFail();
        if ($charge->display_name !== $package->display_name) {
            $charge->forceFill(['display_name' => $package->display_name])->save();
        }
    }

    /**
     * @param  Collection<int, PriceBook>  $books
     * @return array{chargePublicId:string|null, prices:array<string, array<string, mixed>>}
     */
    private function priceRow(CataloguePackage $package, ?ChargeDefinition $charge, Collection $books): array
    {
        $prices = [];
        foreach ($books as $book) {
            $items = $this->prices->itemsTotal($package, $book, $books);
            $prices[$book->public_id] = [
                'current' => $charge ? $this->prices->current($charge->id, $book) : null,
                'version' => $charge ? $this->prices->version($charge->id, $book) : 0,
                'itemsTotalSen' => $items['totalSen'],
                'missing' => $items['missing'],
            ];
        }

        return ['chargePublicId' => $charge?->public_id, 'prices' => $prices];
    }

    private function lockOrganisation(User $actor): void
    {
        Organisation::query()->whereKey($actor->organisation_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
    }

    private function lockPackage(User $actor, CataloguePackage $package): CataloguePackage
    {
        return CataloguePackage::query()->whereKey($package->id)->where('organisation_id', $actor->organisation_id)->lockForUpdate()->firstOrFail();
    }

    private function assertUniqueCode(int $organisationId, string $code, ?int $exceptId): void
    {
        $exists = CataloguePackage::query()->where('organisation_id', $organisationId)->whereRaw('LOWER(code) = ?', [Str::lower($code)])
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['code' => 'A package with this code already exists.']);
        }
    }
}

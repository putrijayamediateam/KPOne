<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\StaffAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Organisation;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner, 28 Dec 2026: every price of a medicine, a service or the consultation is seen and changed on the item itself in
 * Product & service: Self-pay (one price for all branches), one price for every Panel, and the cost price typed by hand.
 * A change takes effect at once, or on a chosen later date, with no second person. Each price stays an append-only
 * PriceEntry, so a built bill never changes and the history is complete.
 */
final class ItemPriceService
{
    public const PERMISSION = 'prices.publish.organisation';

    public const EVERY_PANEL_MESSAGE = 'Enter a price for every Panel. Type 0.00 if this is free.';

    public const CHANGED_MESSAGE = 'Someone changed these prices. Close this box, check the new prices and try again.';

    private const LABELS = ['self_pay' => 'Self-pay price', 'cost' => 'Cost price'];

    public function __construct(
        private readonly PricingReferenceAdministrationService $references,
        private readonly TransactionalActorAuthority $authority,
        private readonly AuditRecorder $audit,
        private readonly StaffAccessService $staff,
    ) {}

    /** The catalogue item behind a price card address ("consultation", "medicine:<uuid>" or "service:<uuid>"); null is the consultation. */
    public function find(User $actor, string $key): MedicineCatalogueItem|ClinicalServiceCatalogueItem|null
    {
        if ($key === 'consultation') {
            return null;
        }
        [$type, $publicId] = explode(':', $key, 2);

        return ($type === 'medicine' ? MedicineCatalogueItem::query() : ClinicalServiceCatalogueItem::query())
            ->where('organisation_id', $actor->organisation_id)->where('public_id', $publicId)->firstOrFail();
    }

    /**
     * The price card of each item, keyed by its charge source key. Null for a person who may not change prices.
     *
     * @param  Collection<int, covariant MedicineCatalogueItem|ClinicalServiceCatalogueItem|null>  $items  null is the consultation
     * @param  array<int, int|null>  $averageMilliSen  average cost of stock received per order unit, by medicine id
     * @return array<string, array<string, mixed>>
     */
    public function cards(User $actor, Branch $branch, Collection $items, array $averageMilliSen = []): array
    {
        if (! $actor->can(self::PERMISSION)) {
            return [];
        }
        $keys = $items->map(fn ($item): string => self::sourceKey($item));
        $charges = $this->charges($actor, $keys->all());
        $books = $this->books($actor);
        $panels = $this->panels($actor);
        $entries = PriceEntry::query()->where('organisation_id', $actor->organisation_id)
            ->whereIn('charge_definition_id', $charges->pluck('id'))->whereIn('price_book_id', $books->pluck('id'))
            ->orderByDesc('effective_at')->orderByDesc('id')->get()->groupBy('charge_definition_id');
        $names = $this->staff->visibleUsers($actor)->whereIn('id', $entries->flatten()->pluck('published_by_user_id')->unique()->values())->pluck('name', 'id');
        $now = CarbonImmutable::now('UTC');
        $day = fn (PriceEntry $entry): string => self::effectiveAt($entry)->setTimezone($branch->timezone)->format('j M Y');

        $cards = [];
        foreach ($items as $item) {
            $key = self::sourceKey($item);
            $charge = $charges->get($key);
            /** @var Collection<int, PriceEntry> $own */
            $own = $charge === null ? collect() : $entries->get($charge->id, collect());
            $current = $this->current($own, $now);
            $row = function (string $rowKey, string $label, ?string $note = null) use ($books, $own, $current, $now, $day): array {
                $book = $books->get(self::scope($rowKey));
                $entry = $book === null ? null : $current->get($book->id);
                $later = $book === null ? null : $own->where('price_book_id', $book->id)
                    ->filter(fn (PriceEntry $e): bool => self::effectiveAt($e)->greaterThan($now) && $e->version > ($entry->version ?? 0))->last();

                return [
                    'key' => $rowKey, 'label' => $label, 'note' => $note,
                    'sen' => $entry?->unit_price_sen,
                    'version' => $book === null ? 0 : (int) $own->where('price_book_id', $book->id)->max('version'),
                    'later' => $later === null ? null : ['sen' => $later->unit_price_sen, 'label' => $day($later)],
                ];
            };
            $average = $item instanceof MedicineCatalogueItem ? ($averageMilliSen[$item->id] ?? null) : null;
            $clinic = [$row('self_pay', self::LABELS['self_pay'], 'All branches')];
            if ($item !== null) {
                $clinic[] = $row('cost', self::LABELS['cost'], $average === null ? null : 'Average of stock received RM '.number_format($average / 100_000, 2));
            }
            $panelRows = $panels->map(fn (Panel $panel): array => $row('panel:'.$panel->id, $panel->name))->values()->all();
            $self = $clinic[0]['sen'];
            $cost = $clinic[1]['sen'] ?? null;
            $label = $books->mapWithKeys(fn (PriceBook $book): array => [$book->id => self::LABELS[self::rowKey($book)] ?? $book->panel->name ?? 'All Panels (old)']);

            $cards[$key] = [
                'id' => $item === null ? 'consultation' : ($item instanceof MedicineCatalogueItem ? 'medicine:' : 'service:').$item->public_id,
                'name' => $item === null ? ($charge->display_name ?? 'Consultation fee') : $item->display_name,
                'unit' => self::unit($item),
                'billable' => $charge !== null && $charge->is_active,
                'checks' => $this->checks($charge, self::unit($item), $self, $cost, array_column($panelRows, 'sen')),
                'clinic' => $clinic,
                'margin' => $self !== null && $self > 0 && $cost !== null ? (int) round(($self - $cost) / $self * 100) : null,
                'panels' => $panelRows,
                'history' => $own->map(fn (PriceEntry $entry): array => [
                    'id' => $entry->id,
                    'who' => $label[$entry->price_book_id],
                    'sen' => $entry->unit_price_sen,
                    'starts' => $day($entry),
                    'by' => $names[$entry->published_by_user_id] ?? 'Staff member',
                    'status' => match (true) {
                        $current->get($entry->price_book_id)?->id === $entry->id => $books->firstWhere('id', $entry->price_book_id)->is_active ? 'in_use' : 'not_in_use',
                        $entry->version < ($current->get($entry->price_book_id)->version ?? 0) => self::effectiveAt($entry)->greaterThan($now) ? 'not_in_use' : 'replaced',
                        default => 'scheduled',
                    },
                ])->values()->all(),
                'branchId' => $branch->id,
                'today' => $now->setTimezone($branch->timezone)->toDateString(),
            ];
        }

        return $cards;
    }

    /**
     * "Prices to check": the active items a bill would refuse or that look wrong, by charge source key.
     *
     * @param  'medicine'|'service'  $type  services include the consultation
     * @return list<string>
     */
    public function attention(User $actor, string $type): array
    {
        if (! $actor->can(self::PERMISSION)) {
            return [];
        }
        $items = ($type === 'medicine' ? MedicineCatalogueItem::query() : ClinicalServiceCatalogueItem::query())
            ->where('organisation_id', $actor->organisation_id)->where('is_active', true)->get(['id', 'order_unit'])->all();
        $items = collect($type === 'service' ? [...$items, null] : $items);
        $charges = $this->charges($actor, $items->map(fn ($item): string => self::sourceKey($item))->all());
        $books = $this->books($actor)->where('is_active', true);
        $scopeOf = $books->mapWithKeys(fn (PriceBook $book): array => [$book->id => self::rowKey($book)]);
        $panelKeys = $this->panels($actor)->map(fn (Panel $panel): string => 'panel:'.$panel->id);
        $prices = [];
        foreach (DB::table('price_entries')->where('organisation_id', $actor->organisation_id)->whereIn('charge_definition_id', $charges->pluck('id'))
            ->whereIn('price_book_id', $books->pluck('id'))->where('effective_at', '<=', now()->utc())->orderBy('version')
            ->get(['charge_definition_id', 'price_book_id', 'unit_price_sen']) as $entry) {
            $prices[$entry->charge_definition_id][$scopeOf[$entry->price_book_id]] = (int) $entry->unit_price_sen;
        }

        return array_values($items->filter(function ($item) use ($charges, $prices, $panelKeys): bool {
            $charge = $charges->get(self::sourceKey($item));
            $own = $charge === null ? [] : ($prices[$charge->id] ?? []);

            return $this->checks($charge, self::unit($item), $own['self_pay'] ?? null, $own['cost'] ?? null, $panelKeys->map(fn (string $key): ?int => $own[$key] ?? null)->all()) !== [];
        })->map(fn ($item): string => self::sourceKey($item))->all());
    }

    /**
     * Save the changed prices of one item together, all or nothing.
     *
     * @param  list<array{key: string, sen: int, version: int}>  $amounts
     * @param  string|null  $date  today (at once) or a later day, which starts at 00:00 branch time
     */
    public function save(User $actor, MedicineCatalogueItem|ClinicalServiceCatalogueItem|null $item, array $amounts, ?string $date, mixed $expectedBranchId, ?bool $billable = null): void
    {
        $branch = $this->authority->branch($actor, $expectedBranchId);
        $today = CarbonImmutable::now($branch->timezone)->toDateString();
        if ($date !== null && $date < $today) {
            throw ValidationException::withMessages(['date' => 'Choose today or a later date.']);
        }
        $effectiveAt = $date === null || $date === $today ? CarbonImmutable::now('UTC') : CarbonImmutable::parse($date, $branch->timezone)->startOfDay()->utc();

        DB::transaction(function () use ($actor, $item, $amounts, $effectiveAt, $branch, $billable): void {
            Organisation::query()->whereKey($actor->organisation_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $actor = $this->authority->lock($actor, $branch, self::PERMISSION);
            if (! $actor->can(PricingReferenceAdministrationService::PERMISSION)) {
                throw new AuthorizationException('You may not perform this operation.');
            }
            $key = self::sourceKey($item);
            $charge = ChargeDefinition::query()->where('organisation_id', $actor->organisation_id)->where('source_key', $key)->lockForUpdate()->first();
            if ($charge === null && $amounts !== []) {
                $charge = match (true) {
                    $item === null => $this->references->createConsultationCharge($actor, ['code' => 'CONSULTATION', 'display_name' => 'Consultation fee']),
                    $item instanceof MedicineCatalogueItem => $this->references->createMedicineCharge($actor, $item, ['code' => $item->code, 'display_name' => $item->display_name]),
                    default => $this->references->createServiceCharge($actor, $item, ['code' => $item->code, 'display_name' => $item->display_name]),
                };
            }
            if ($amounts !== []) {
                $this->write($actor, $branch, $charge, $item !== null, $amounts, $effectiveAt);
            }
            if ($charge !== null && $billable !== null && $billable !== (bool) $charge->is_active) {
                $billable ? $this->references->activateCharge($actor, $charge) : $this->references->deactivateCharge($actor, $charge);
            }
        }, 3);
    }

    /** The same price for every active Panel that has none for this item yet (imports and trial data). Returns how many. */
    public function priceEveryPanel(User $actor, MedicineCatalogueItem|ClinicalServiceCatalogueItem|null $item, int $sen, int $branchId): int
    {
        $charge = $this->charges($actor, [self::sourceKey($item)])->first();
        $priced = PriceEntry::query()->where('charge_definition_id', $charge?->id)->pluck('price_book_id');
        $books = $this->books($actor);
        $amounts = [];
        foreach ($this->panels($actor) as $panel) {
            $key = 'panel:'.$panel->id;
            if (! $books->has($key) || ! $priced->contains($books[$key]->id)) {
                $amounts[] = ['key' => $key, 'sen' => $sen, 'version' => 0];
            }
        }
        if ($amounts !== []) {
            $this->save($actor, $item, $amounts, null, $branchId);
        }

        return count($amounts);
    }

    /** @param  list<array{key: string, sen: int, version: int}>  $amounts */
    private function write(User $actor, Branch $branch, ChargeDefinition $charge, bool $hasCost, array $amounts, CarbonImmutable $effectiveAt): void
    {
        $panels = $this->panels($actor)->keyBy(fn (Panel $panel): string => 'panel:'.$panel->id);
        $books = $this->books($actor, lock: true);
        $typed = [];
        foreach ($amounts as $amount) {
            $key = $amount['key'];
            if ($key !== 'self_pay' && ! ($key === 'cost' && $hasCost) && ! $panels->has($key)) {
                throw ValidationException::withMessages(['price' => self::CHANGED_MESSAGE]);
            }
            $typed[$key] = ['sen' => ExactMoney::sen($amount['sen'], 'price'), 'version' => $amount['version']];
        }
        // Every Panel has its own price: none may be left empty once an item is priced.
        $errors = [];
        foreach ($panels as $key => $panel) {
            $book = $books->get(self::scope($key));
            if (! isset($typed[$key]) && ($book === null || ! PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $charge->id)->exists())) {
                $errors[$key] = 'Enter a price for this Panel.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($typed as $key => $amount) {
            $book = $books->get(self::scope($key)) ?? $this->createBook($actor, $key, $panels->get($key));
            if (! $book->is_active) {
                $book = $this->references->activatePriceBook($actor, $book);
            }
            $version = (int) PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $charge->id)->max('version');
            if ($version !== $amount['version']) {
                throw ValidationException::withMessages(['price' => self::CHANGED_MESSAGE]);
            }
            $entry = new PriceEntry;
            $entry->forceFill([
                'organisation_id' => $actor->organisation_id, 'price_book_id' => $book->id, 'charge_definition_id' => $charge->id,
                'unit_price_sen' => $amount['sen'], 'version' => $version + 1, 'effective_at' => $effectiveAt, 'published_by_user_id' => $actor->id,
            ])->save();
            $this->audit->record('billing.price_published', $entry, ['record_version' => $entry->version, 'price' => self::scope($key)], $actor, $branch);
        }
    }

    private function createBook(User $actor, string $key, ?Panel $panel): PriceBook
    {
        return $this->references->createPriceBook($actor, null, match (true) {
            $panel !== null => ['name' => mb_substr($panel->name, 0, 150), 'price_tier' => 'panel', 'panel_id' => $panel->id],
            $key === 'cost' => ['name' => 'Cost price', 'price_tier' => 'cost'],
            default => ['name' => 'Self-pay', 'price_tier' => 'self_pay'],
        });
    }

    /**
     * @param  array<int, int|null>  $panelSen
     * @return list<string>
     */
    private function checks(?ChargeDefinition $charge, string $unit, ?int $self, ?int $cost, array $panelSen): array
    {
        if ($charge === null) {
            return ['no_charge'];
        }

        return array_keys(array_filter([
            'charge_inactive' => ! $charge->is_active,
            'no_self_pay' => $self === null,
            'unit_differs' => $charge->unit !== $unit,
            'no_panel' => in_array(null, $panelSen, true),
            'zero_price' => $self === 0 || in_array(0, $panelSen, true),
            'below_cost' => $self !== null && $self > 0 && $cost !== null && $self < $cost,
        ]));
    }

    /**
     * The entry billing uses in each book now: the highest version already in effect (PriceResolutionService).
     *
     * @param  Collection<int, PriceEntry>  $entries
     * @return Collection<int, PriceEntry>
     */
    private function current(Collection $entries, CarbonImmutable $now): Collection
    {
        return $entries->filter(fn (PriceEntry $entry): bool => self::effectiveAt($entry)->lessThanOrEqualTo($now))
            ->sortByDesc('version')->unique('price_book_id')->keyBy('price_book_id');
    }

    /** @return Collection<int, Panel> */
    private function panels(User $actor): Collection
    {
        return Panel::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    /** @return Collection<string, PriceBook> the clinic-wide books by scope key */
    private function books(User $actor, bool $lock = false): Collection
    {
        return PriceBook::query()->where('organisation_id', $actor->organisation_id)->whereNull('branch_id')->where('currency', 'MYR')
            ->with('panel:id,name')->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('scope_key');
    }

    /**
     * @param  array<int, string>  $keys
     * @return Collection<string, ChargeDefinition>
     */
    private function charges(User $actor, array $keys): Collection
    {
        return ChargeDefinition::query()->where('organisation_id', $actor->organisation_id)->whereIn('source_key', $keys)
            ->get(['id', 'source_key', 'display_name', 'unit', 'is_active'])->keyBy('source_key');
    }

    public static function sourceKey(MedicineCatalogueItem|ClinicalServiceCatalogueItem|null $item): string
    {
        return $item === null ? 'consultation' : ($item instanceof MedicineCatalogueItem ? 'medicine:' : 'service:').$item->id;
    }

    private static function unit(MedicineCatalogueItem|ClinicalServiceCatalogueItem|null $item): string
    {
        // Billing bills the consultation in the unit 'consultation' (BillingSourceService).
        return $item === null ? 'consultation' : (string) $item->order_unit;
    }

    private static function scope(string $rowKey): string
    {
        return $rowKey === 'self_pay' ? 'organisation' : $rowKey;
    }

    private static function rowKey(PriceBook $book): string
    {
        return $book->scope_key === 'organisation' ? 'self_pay' : $book->scope_key;
    }

    private static function effectiveAt(PriceEntry $entry): CarbonImmutable
    {
        // Timestamps are stored in UTC (AGENTS.md); read the stored value as UTC.
        return CarbonImmutable::parse((string) $entry->getRawOriginal('effective_at'), 'UTC');
    }
}

<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * PNL-MED-2 read side: one list's lines grouped by match key (To match, Matched, Not medicines), and the lookup page
 * (each Panel's list in force, side by side for one of our medicines). Reads only; matches are saved by
 * PanelMedicineMatchService.
 */
final class PanelMedicineMatchPage
{
    public const PER_PAGE = 25;

    public const TABS = ['to_match', 'matched', 'not_medicine'];

    public const LOOKUP_PERMISSION = 'panel.work.view.branch';

    public function __construct(private BranchAccessService $branches, private StaffAccessService $staff, private PanelMedicineMatchService $matches) {}

    /** @return array<string, mixed> */
    public function lines(User $actor, PanelMedicineList $list, string $tab, string $search, int $page): array
    {
        $branch = $this->branch($actor);
        abort_unless($actor->can(PanelMedicineListService::PROPOSE) || $actor->can(PanelMedicineListService::APPROVE), 403);
        abort_unless($list->organisation_id === $actor->organisation_id, 404);
        $list->loadMissing('panel:id,name');

        // One entry per key; the first line read gives the name shown, and every sheet it appears on is listed.
        $groups = [];
        $rules = PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->orderBy('sheet')->orderBy('line')
            ->toBase()->get(['sheet', 'panel_code', 'name', 'generic_name', 'strength', 'unit']);
        foreach ($rules as $rule) {
            $key = PanelMedicineMatch::keyFor($rule->panel_code, (string) $rule->name, $rule->strength);
            $groups[$key] ??= ['key' => $key, 'code' => $rule->panel_code, 'name' => $rule->name, 'generic' => $rule->generic_name, 'strength' => $rule->strength, 'unit' => $rule->unit, 'sheets' => []];
            $groups[$key]['sheets'][PanelMedicineFormats::label((string) $rule->sheet)] = true;
        }
        $saved = PanelMedicineMatch::query()->where('panel_id', $list->panel_id)->whereIn('match_key', array_keys($groups))->with('medicine:id,public_id,code,display_name,strength_text')
            ->get()->keyBy('match_key');
        $bucket = fn (array $g): string => match ($saved->get($g['key'])?->kind) {
            'medicine' => 'matched', 'not_medicine' => 'not_medicine', default => 'to_match',
        };
        $counts = array_fill_keys(self::TABS, 0);
        foreach ($groups as $g) {
            $counts[$bucket($g)]++;
        }
        $needle = mb_strtolower(trim($search));
        $shown = array_values(array_filter($groups, fn (array $g): bool => $bucket($g) === $tab
            && ($needle === '' || str_contains(mb_strtolower($g['name'].' '.$g['code'].' '.$g['generic']), $needle))));
        $pages = max(1, (int) ceil(count($shown) / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $names = $this->names($actor, $saved->pluck('matched_by_user_id'));

        return [
            'branch' => ['id' => $branch->id],
            'list' => ['id' => $list->public_id, 'panel' => $list->panel->name, 'month' => $list->list_month->format('F Y'), 'status' => $list->status],
            'tab' => $tab,
            'search' => $search,
            'counts' => $counts,
            'lines' => array_map(function (array $g) use ($saved, $names, $actor): array {
                $match = $saved->get($g['key']);

                return [
                    'key' => $g['key'],
                    'code' => $g['code'],
                    'name' => $g['name'],
                    'generic' => $g['generic'],
                    'strength' => $g['strength'],
                    'unit' => $g['unit'],
                    'sheets' => array_keys($g['sheets']),
                    'lockVersion' => $match->lock_version ?? 0,
                    'medicine' => $match?->medicine === null ? null : PanelMedicineMatchService::shape($match->medicine),
                    'matchedBy' => $match === null ? null : ($names[$match->matched_by_user_id] ?? 'Staff'),
                    'suggestions' => $match === null ? $this->matches->suggest($actor->organisation_id, $g['name'], $g['generic'], $g['strength']) : [],
                ];
            }, array_slice($shown, ($page - 1) * self::PER_PAGE, self::PER_PAGE)),
            'pagination' => ['page' => $page, 'pages' => $pages, 'total' => count($shown)],
            'can' => ['match' => $actor->can(PanelMedicineListService::PROPOSE)],
        ];
    }

    /**
     * Draft, waiting and in-force lists that still have lines nobody has matched, with how many (counted once per key).
     *
     * @return list<array{id: string, panel: string, month: string, count: int}>
     */
    public function unmatched(User $actor): array
    {
        $branch = $this->branch($actor);
        abort_unless($actor->can(PanelMedicineListService::PROPOSE) || $actor->can(PanelMedicineListService::APPROVE), 403);
        $lists = PanelMedicineList::query()->where('organisation_id', $actor->organisation_id)
            ->where(fn ($w) => $w->whereIn('status', ['draft', 'waiting'])->orWhereIn('id', $this->inForce($actor, $branch)->pluck('id')))
            ->with('panel:id,name')->orderByDesc('list_month')->orderByDesc('id')->get();
        $known = PanelMedicineMatch::query()->whereIn('panel_id', $lists->pluck('panel_id'))->toBase()->get(['panel_id', 'match_key'])
            ->map(fn (object $m): string => $m->panel_id.'|'.$m->match_key)->flip();
        $lines = PanelMedicineRule::query()->whereIn('panel_medicine_list_id', $lists->pluck('id'))->toBase()->distinct()
            ->get(['panel_medicine_list_id', 'panel_code', 'name', 'strength'])->groupBy('panel_medicine_list_id');
        $out = [];
        foreach ($lists as $list) {
            $count = $lines->get($list->id, collect())->map(fn (object $r): string => PanelMedicineMatch::keyFor($r->panel_code, (string) $r->name, $r->strength))
                ->unique()->reject(fn (string $key): bool => $known->has($list->panel_id.'|'.$key))->count();
            if ($count > 0) {
                $out[] = ['id' => $list->public_id, 'panel' => $list->panel->name, 'month' => $list->list_month->format('M Y'), 'count' => $count];
            }
        }

        return $out;
    }

    /** @return Collection<int, PanelMedicineList> each Panel's list in force today, keyed by Panel id */
    private function inForce(User $actor, Branch $branch): Collection
    {
        return PanelMedicineList::query()->where('organisation_id', $actor->organisation_id)->where('status', 'approved')
            ->where('effective_from', '<=', CarbonImmutable::now((string) $branch->timezone)->toDateString())
            ->with('panel:id,name')->orderByDesc('effective_from')->get()->unique('panel_id')->keyBy('panel_id');
    }

    /**
     * The lookup: our medicines whose name or code holds the words typed, each with every Panel's lines for it in the
     * list in force today; then Panel lines with those words that nobody has matched yet.
     *
     * @return array<string, mixed>
     */
    public function lookup(User $actor, string $search): array
    {
        $branch = $this->branch($actor);
        abort_unless($actor->can(self::LOOKUP_PERMISSION), 403);
        $inForce = $this->inForce($actor, $branch);
        $out = ['search' => $search, 'panels' => $inForce->map(fn (PanelMedicineList $l): array => [
            'panel' => $l->panel->name, 'month' => $l->list_month->format('M Y'), 'effectiveFrom' => $l->effective_from?->format('j M Y'),
        ])->sortBy('panel')->values()->all(), 'medicines' => [], 'unmatched' => []];
        if (mb_strlen(trim($search)) < 2 || $inForce->isEmpty()) {
            return $out;
        }

        $found = $this->matches->search($actor, $search);
        $ids = MedicineCatalogueItem::query()->where('organisation_id', $actor->organisation_id)->whereIn('public_id', array_column($found, 'id'))->pluck('id', 'public_id');
        $saved = PanelMedicineMatch::query()->whereIn('panel_id', $inForce->keys())->where('kind', 'medicine')->whereIn('medicine_catalogue_item_id', $ids->values())->get();
        $keys = [];
        foreach ($saved as $match) {
            $keys[$match->panel_id][] = $match->match_key;
        }
        $rulesFor = $this->rulesForKeys($inForce, $keys);
        foreach ($found as $medicine) {
            $panels = [];
            foreach ($saved->where('medicine_catalogue_item_id', $ids[$medicine['id']] ?? 0) as $match) {
                $list = $inForce[$match->panel_id];
                foreach ($rulesFor[$match->panel_id][$match->match_key] ?? [] as $rule) {
                    $panels[$list->panel->name][] = $this->present($rule);
                }
            }
            ksort($panels);
            $out['medicines'][] = [...$medicine, 'panels' => collect($panels)->map(fn (array $lines, string $panel): array => ['panel' => $panel, 'lines' => $lines])->values()->all()];
        }

        $like = '%'.addcslashes(mb_strtolower(trim($search)), '%_\\').'%';
        $loose = PanelMedicineRule::query()->whereIn('panel_medicine_list_id', $inForce->pluck('id'))
            ->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(panel_code) LIKE ?', [$like])->orWhereRaw('LOWER(generic_name) LIKE ?', [$like]))
            ->orderBy('name')->limit(60)->get();
        $listPanel = $inForce->mapWithKeys(fn (PanelMedicineList $l): array => [$l->id => $l->panel_id]);
        $matchedKeys = PanelMedicineMatch::query()->whereIn('panel_id', $inForce->keys())->get(['panel_id', 'match_key'])
            ->map(fn (PanelMedicineMatch $m): string => $m->panel_id.'|'.$m->match_key)->flip();
        foreach ($loose as $rule) {
            $panelId = $listPanel[$rule->panel_medicine_list_id];
            if (! $matchedKeys->has($panelId.'|'.PanelMedicineMatch::keyFor($rule->panel_code, $rule->name, $rule->strength)) && count($out['unmatched']) < 20) {
                $out['unmatched'][] = ['panel' => $inForce[$panelId]->panel->name, ...$this->present($rule)];
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, PanelMedicineList>  $inForce  keyed by Panel id
     * @param  array<int, list<string>>  $keys  match keys per Panel id
     * @return array<int, array<string, list<PanelMedicineRule>>>
     */
    private function rulesForKeys(Collection $inForce, array $keys): array
    {
        $out = [];
        foreach ($keys as $panelId => $panelKeys) {
            $wanted = array_flip($panelKeys);
            $codes = [];
            $names = [];
            foreach ($panelKeys as $key) {
                [$type, $value] = array_pad(explode(':', $key, 2), 2, '');
                if ($type === 'code') {
                    $codes[] = $value;
                } else {
                    $names[] = explode('|', $value)[0];
                }
            }
            // Narrow by code or first word of the name in SQL, then compare the exact key in PHP.
            $rules = PanelMedicineRule::query()->where('panel_medicine_list_id', $inForce[$panelId]->id)
                ->where(function ($w) use ($codes, $names): void {
                    foreach ($codes as $code) {
                        $w->orWhereRaw('LOWER(TRIM(panel_code)) = ?', [$code]);
                    }
                    foreach ($names as $name) {
                        $w->orWhereRaw('LOWER(name) LIKE ?', [addcslashes(explode(' ', $name)[0], '%_\\').'%']);
                    }
                })->orderBy('sheet')->orderBy('line')->limit(500)->get();
            foreach ($rules as $rule) {
                $key = PanelMedicineMatch::keyFor($rule->panel_code, $rule->name, $rule->strength);
                if (isset($wanted[$key])) {
                    $out[$panelId][$key][] = $rule;
                }
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function present(PanelMedicineRule $rule): array
    {
        $money = fn (?int $sen): ?string => $sen === null ? null : 'RM '.number_format($sen / 100, 2);
        $trim = fn (?string $q): ?string => $q === null ? null : (str_contains($q, '.') ? rtrim(rtrim($q, '0'), '.') : $q);

        return [
            'sheet' => PanelMedicineFormats::label($rule->sheet), 'code' => $rule->panel_code, 'name' => $rule->name, 'strength' => $rule->strength,
            'unit' => $rule->unit, 'diagnosis' => $rule->diagnosis, 'limits' => $rule->limitsSummary(),
            // The same limits one by one, for the side-by-side table.
            'price' => $money($rule->price_limit_sen), 'priceSen' => $rule->price_limit_sen,
            'qty' => $trim($rule->qty_ordinary_non_chronic), 'maxQty' => $trim($rule->max_quantity),
            'perClaim' => $money($rule->claim_limit_sen), 'supplement' => $rule->is_supplement,
        ];
    }

    /**
     * @param  iterable<int, int|null>  $ids
     * @return array<int, string>
     */
    private function names(User $actor, iterable $ids): array
    {
        $ids = collect($ids)->filter()->unique()->values();

        return $ids->isEmpty() ? [] : $this->staff->visibleUsers($actor)->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    private function branch(User $actor): Branch
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);

        return $branch;
    }
}

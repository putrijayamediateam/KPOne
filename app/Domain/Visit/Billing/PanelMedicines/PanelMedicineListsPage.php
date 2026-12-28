<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * PNL-MED-1 read side: the Panel medicine lists, and one list with what changed against the list in force before it.
 * Reads only; every write goes through PanelMedicineListService.
 */
final class PanelMedicineListsPage
{
    public const PER_PAGE = 50;

    private const TABS = ['added', 'changed', 'removed'];

    private const LABELS = [
        'panel_code' => 'Code', 'name' => 'Name', 'generic_name' => 'Generic name', 'strength' => 'Strength', 'unit' => 'Unit',
        'diagnosis' => 'Diagnosis', 'diagnosis_code' => 'Diagnosis code', 'price_limit_sen' => 'Price limit', 'max_quantity' => 'Max qty',
        'qty_ordinary_chronic' => 'Qty ordinary chronic', 'qty_ordinary_non_chronic' => 'Qty ordinary non-chronic',
        'qty_vip_chronic' => 'Qty VIP chronic', 'qty_vip_non_chronic' => 'Qty VIP non-chronic', 'claim_limit_sen' => 'Claim limit',
        'is_supplement' => 'Supplement', 'details' => 'Other details',
    ];

    public function __construct(private BranchAccessService $branches, private StaffAccessService $staff, private PanelMedicineMatchPage $matches) {}

    /** @return array<string, mixed> */
    public function index(User $actor, string $search = ''): array
    {
        $branch = $this->branch($actor);
        $today = CarbonImmutable::now((string) $branch->timezone)->toDateString();
        $lists = PanelMedicineList::query()->where('organisation_id', $actor->organisation_id)->with('panel:id,name')
            ->with('sheets:id,panel_medicine_list_id,sheet')->orderByRaw("CASE status WHEN 'waiting' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")->orderByDesc('id')->limit(100)->get();
        $inForce = PanelMedicineList::query()->where('organisation_id', $actor->organisation_id)->where('status', 'approved')
            ->where('effective_from', '<=', $today)
            ->orderByDesc('effective_from')->get(['id', 'panel_id'])->unique('panel_id')->pluck('id')->all();
        $names = $this->names($actor, $lists->flatMap(fn (PanelMedicineList $l): array => [$l->created_by_user_id, $l->decided_by_user_id]));

        return [
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'can' => ['propose' => $actor->can(PanelMedicineListService::PROPOSE), 'approve' => $actor->can(PanelMedicineListService::APPROVE)],
            'panels' => Panel::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Panel $p): array => ['id' => $p->id, 'name' => $p->name])->all(),
            'lists' => $lists->map(fn (PanelMedicineList $l): array => [
                'id' => $l->public_id,
                'panel' => $l->panel->name,
                'month' => $l->list_month->format('M Y'),
                'status' => $l->status,
                'statusLabel' => PanelMedicineList::STATUSES[$l->status],
                'inForce' => in_array($l->id, $inForce, true),
                'replaced' => $l->status === 'approved' && $l->effective_from?->toDateString() <= $today && ! in_array($l->id, $inForce, true),
                'effectiveFrom' => $l->effective_from?->format('j M Y'),
                'sheets' => $l->sheets->map(fn (PanelMedicineListSheet $s): string => PanelMedicineFormats::exists($s->sheet) ? PanelMedicineFormats::sheet($s->sheet)['title'] : $s->sheet)->all(),
                'createdBy' => $names[$l->created_by_user_id] ?? 'Staff',
                'decidedBy' => $l->decided_by_user_id === null ? null : ($names[$l->decided_by_user_id] ?? 'Staff'),
            ])->all(),
            'sheets' => PanelMedicineFormats::forPage(),
            'lookup' => $actor->can(PanelMedicineMatchPage::LOOKUP_PERMISSION) ? $this->matches->lookup($actor, $search) : null,
        ];
    }

    /**
     * The lists page as it is drawn behind one list's pop-up.
     *
     * @return array<string, mixed>
     */
    public function behind(User $actor): array
    {
        return $this->index($actor) + ['unmatched' => $this->matches->unmatched($actor)];
    }

    /** @return array<string, mixed> */
    public function show(User $actor, PanelMedicineList $list, string $tab, ?string $sheet, int $page): array
    {
        $branch = $this->branch($actor);
        abort_unless($list->organisation_id === $actor->organisation_id, 404);
        $tab = in_array($tab, self::TABS, true) ? $tab : 'added';
        $sheet = $sheet !== null && PanelMedicineFormats::exists($sheet) ? $sheet : null;
        $tz = (string) $branch->timezone;
        $list->load('panel:id,name');
        $sheets = PanelMedicineListSheet::query()->where('panel_medicine_list_id', $list->id)->get()->keyBy('sheet');
        $base = $this->base($list);
        $baseSheets = $base === null ? collect() : PanelMedicineListSheet::query()->where('panel_medicine_list_id', $base->id)->get()->keyBy('sheet');

        // Compare sheet by sheet: lines added, changed (same line key, a field differs) and removed.
        $summary = [];
        $changes = [];
        foreach (PanelMedicineFormats::keys() as $key) {
            if (! $sheets->has($key) && ! $baseSheets->has($key)) {
                continue;
            }
            $mine = $sheets->has($key) ? $this->rules($list->id, $key) : collect();
            $theirs = $base !== null && $baseSheets->has($key) ? $this->rules($base->id, $key) : collect();
            $added = $mine->diffKeys($theirs);
            $removed = $theirs->diffKeys($mine);
            $changed = $mine->intersectByKeys($theirs)->map(fn (PanelMedicineRule $r, string $k): array => ['rule' => $r, 'fields' => $this->differences($theirs[$k], $r)])
                ->filter(fn (array $c): bool => $c['fields'] !== []);
            $summary[] = [
                'sheet' => $key, 'label' => PanelMedicineFormats::label($key),
                'uploaded' => $sheets->has($key), 'lines' => $sheets->get($key)->row_count ?? 0, 'baseLines' => $baseSheets->get($key)->row_count ?? 0,
                'added' => $added->count(), 'changed' => $changed->count(), 'removed' => $removed->count(),
            ];
            if ($sheet === null || $sheet === $key) {
                $rows = match ($tab) {
                    'added' => $added->map(fn (PanelMedicineRule $r): array => ['rule' => $r, 'fields' => []]),
                    'removed' => $removed->map(fn (PanelMedicineRule $r): array => ['rule' => $r, 'fields' => []]),
                    default => $changed,
                };
                foreach ($rows as $row) {
                    $changes[] = ['sheet' => $key, ...$row];
                }
            }
        }
        $total = count($changes);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $isPreparer = $list->created_by_user_id === $actor->id || $list->submitted_by_user_id === $actor->id
            || $sheets->contains(fn (PanelMedicineListSheet $s): bool => $s->uploaded_by_user_id === $actor->id);
        $propose = $actor->can(PanelMedicineListService::PROPOSE);
        $approve = $actor->can(PanelMedicineListService::APPROVE);
        $names = $this->names($actor, collect([$list->created_by_user_id, $list->submitted_by_user_id, $list->decided_by_user_id, ...$sheets->pluck('uploaded_by_user_id')]));
        $at = static fn (?CarbonImmutable $t): ?string => $t?->setTimezone($tz)->format('j M Y, g:i A');

        return [
            'branch' => ['id' => $branch->id],
            'list' => [
                'id' => $list->public_id,
                'panel' => $list->panel->name,
                'month' => $list->list_month->format('F Y'),
                'monthStart' => $list->list_month->toDateString(),
                'status' => $list->status,
                'statusLabel' => PanelMedicineList::STATUSES[$list->status],
                'lockVersion' => $list->lock_version,
                'effectiveFrom' => $list->effective_from?->format('j M Y'),
                'createdBy' => $names[$list->created_by_user_id] ?? 'Staff',
                'submittedBy' => $list->submitted_by_user_id === null ? null : ($names[$list->submitted_by_user_id] ?? 'Staff'),
                'submittedAt' => $at($list->submitted_at),
                'decidedBy' => $list->decided_by_user_id === null ? null : ($names[$list->decided_by_user_id] ?? 'Staff'),
                'decidedAt' => $at($list->decided_at),
                'decisionNote' => $list->status === 'rejected' ? $list->decision_note : null,
            ],
            'base' => $base === null ? null : ['id' => $base->public_id, 'month' => $base->list_month->format('F Y'), 'effectiveFrom' => $base->effective_from?->format('j M Y')],
            'uploaded' => $sheets->map(fn (PanelMedicineListSheet $s): array => [
                'sheet' => $s->sheet, 'label' => PanelMedicineFormats::label($s->sheet), 'fileName' => $s->file_name, 'lines' => $s->row_count,
                'uploadedBy' => $names[$s->uploaded_by_user_id] ?? 'Staff', 'uploadedAt' => $at($s->uploaded_at),
            ])->values()->all(),
            'summary' => $summary,
            'tab' => $tab,
            'sheet' => $sheet,
            'changes' => array_map(fn (array $c): array => $this->present($c['sheet'], $c['rule'], $c['fields']), array_slice($changes, ($page - 1) * self::PER_PAGE, self::PER_PAGE)),
            'pagination' => ['page' => $page, 'pages' => $pages, 'total' => $total],
            'sheets' => PanelMedicineFormats::forPage(),
            'can' => [
                'upload' => $propose && $list->status === 'draft',
                'submit' => $propose && $list->status === 'draft' && $sheets->isNotEmpty(),
                'discard' => $propose && $list->status === 'draft',
                'withdraw' => $propose && $list->status === 'waiting' && $list->submitted_by_user_id === $actor->id,
                'decide' => $approve && $list->status === 'waiting' && ! $isPreparer,
                'preparedByMe' => $isPreparer,
            ],
        ];
    }

    /**
     * The list this one is compared with: for an approved list, the approved list before it; otherwise the latest
     * approved list of the Panel.
     */
    private function base(PanelMedicineList $list): ?PanelMedicineList
    {
        return PanelMedicineList::query()->where('panel_id', $list->panel_id)->where('status', 'approved')->whereKeyNot($list->id)
            ->when($list->status === 'approved', fn ($q) => $q->where('effective_from', '<', $list->effective_from))
            ->orderByDesc('effective_from')->first();
    }

    /** @return Collection<string, PanelMedicineRule> */
    private function rules(int $listId, string $sheet): Collection
    {
        return PanelMedicineRule::query()->where('panel_medicine_list_id', $listId)->where('sheet', $sheet)->orderBy('line')->get()->keyBy('row_key');
    }

    /** @return list<array{label: string, before: string, after: string}> */
    private function differences(PanelMedicineRule $before, PanelMedicineRule $after): array
    {
        $out = [];
        foreach (PanelMedicineCsv::FIELDS as $field) {
            $old = $this->value($before, $field);
            $new = $this->value($after, $field);
            if ($old !== $new) {
                $out[] = ['label' => self::LABELS[$field], 'before' => $old === '' ? '(none)' : $old, 'after' => $new === '' ? '(none)' : $new];
            }
        }

        return $out;
    }

    private function value(PanelMedicineRule $rule, string $field): string
    {
        $value = $rule->getAttribute($field);

        return match (true) {
            $value === null => '',
            in_array($field, ['price_limit_sen', 'claim_limit_sen'], true) => 'RM '.number_format(((int) $value) / 100, 2),
            $field === 'is_supplement' => $value ? 'Yes' : 'No',
            $field === 'details' => collect((array) $value)->map(fn ($v, $k): string => $k.': '.$v)->implode(' · '),
            str_starts_with($field, 'qty_') || $field === 'max_quantity' => rtrim(rtrim((string) $value, '0'), '.'),
            default => (string) $value,
        };
    }

    /**
     * @param  list<array{label: string, before: string, after: string}>  $fields
     * @return array<string, mixed>
     */
    private function present(string $sheet, PanelMedicineRule $rule, array $fields): array
    {
        $limits = $rule->limitsSummary();

        return [
            'key' => $sheet.'|'.$rule->row_key,
            'sheet' => PanelMedicineFormats::label($sheet),
            'code' => $rule->panel_code,
            'name' => $rule->name,
            'strength' => $rule->strength,
            'diagnosis' => $rule->diagnosis,
            'limits' => $limits,
            'fields' => $fields,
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
        abort_unless($actor->can(PanelMedicineListService::PROPOSE) || $actor->can(PanelMedicineListService::APPROVE), 403);

        return $branch;
    }
}

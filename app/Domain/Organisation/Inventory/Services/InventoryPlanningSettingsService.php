<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Owner, 18 Dec 2026: the weekly purchase budget (RM 2,500 to start) and each branch's stock target in days of use (21), set by
 * the Finance Officer (the purchase order approvers: the Finance Officer and the Director). The budget only warns; it never
 * blocks an approval.
 */
final class InventoryPlanningSettingsService
{
    public const DEFAULT_BUDGET_SEN = 250000;

    public const DEFAULT_TARGET_DAYS = 21;

    public const PERMISSION = ProcurementService::APPROVE_PERMISSION;

    public function __construct(private InventoryAuthorityService $authority, private AuditRecorder $audit) {}

    /** @return array{weeklyBudgetSen: int, branchTargetDays: int, lockVersion: int} */
    public function current(int $organisationId): array
    {
        $row = DB::table('inventory_planning_settings')->where('organisation_id', $organisationId)->first();

        return [
            'weeklyBudgetSen' => $row === null ? self::DEFAULT_BUDGET_SEN : (int) $row->weekly_budget_sen,
            'branchTargetDays' => $row === null ? self::DEFAULT_TARGET_DAYS : (int) $row->branch_target_days,
            'lockVersion' => $row === null ? 0 : (int) $row->lock_version,
        ];
    }

    /**
     * The budget box on the purchase orders page, for holders of the cost permission only (it is money): the budget, the
     * estimated total of orders approved since Monday 00:00 in the branch's time zone (lines with no estimate count as 0),
     * and whether this person may change the settings.
     *
     * @return array{weeklySen: int, approvedThisWeekSen: int, weekFrom: string, branchTargetDays: int, lockVersion: int, canChange: bool}
     */
    public function budget(User $actor, string $timezone): array
    {
        $organisationId = (int) $actor->organisation_id;
        $settings = $this->current($organisationId);
        $monday = CarbonImmutable::now($timezone)->startOfWeek(CarbonInterface::MONDAY);
        $used = (int) DB::table('inventory_purchase_orders as po')->join('inventory_purchase_order_lines as line', 'line.purchase_order_id', '=', 'po.id')
            ->where('po.organisation_id', $organisationId)->whereNotNull('po.approved_at')->where('po.approved_at', '>=', $monday->utc()->toDateTimeString())
            ->where('po.status', '<>', 'cancelled')->whereNotNull('line.estimated_unit_cost_sen')
            ->sum(DB::raw('ROUND(line.ordered_quantity * line.estimated_unit_cost_sen)'));

        return ['weeklySen' => $settings['weeklyBudgetSen'], 'approvedThisWeekSen' => $used, 'weekFrom' => $monday->format('j M'),
            'branchTargetDays' => $settings['branchTargetDays'], 'lockVersion' => $settings['lockVersion'], 'canChange' => $actor->can(self::PERMISSION)];
    }

    /**
     * Saving the values already saved returns them unchanged, so a retried save is harmless; any other change needs the
     * current version.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{weeklyBudgetSen: int, branchTargetDays: int, lockVersion: int}
     */
    public function update(User $actor, array $attributes): array
    {
        $data = Validator::make($attributes, [
            'weekly_budget_rm' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'branch_target_days' => ['required', 'integer', 'between:1,90'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ], [
            'weekly_budget_rm.*' => 'Enter the weekly budget in ringgit, for example 2500.',
            'branch_target_days.*' => 'Enter a number of days from 1 to 90.',
        ])->validate();
        [$whole, $cents] = array_pad(explode('.', (string) $data['weekly_budget_rm']), 2, '0');
        $budget = (int) $whole * 100 + (int) str_pad($cents, 2, '0');
        $days = (int) $data['branch_target_days'];

        try {
            return DB::transaction(function () use ($actor, $data, $budget, $days): array {
                $locked = $this->authority->lockForOrganisation($actor, self::PERMISSION);
                $organisationId = (int) $locked->organisation_id;
                $row = DB::table('inventory_planning_settings')->where('organisation_id', $organisationId)->lockForUpdate()->first();
                $now = $this->current($organisationId);
                if ($budget === $now['weeklyBudgetSen'] && $days === $now['branchTargetDays']) {
                    return $now;
                }
                if ((int) $data['lock_version'] !== $now['lockVersion']) {
                    throw ValidationException::withMessages(['lock_version' => 'Someone else changed these settings. Reload and try again.']);
                }
                $version = $now['lockVersion'] + 1;
                $values = ['weekly_budget_sen' => $budget, 'branch_target_days' => $days, 'lock_version' => $version, 'updated_by_user_id' => $locked->id, 'updated_at' => now()->utc()];
                $row === null
                    ? DB::table('inventory_planning_settings')->insert([...$values, 'organisation_id' => $organisationId, 'created_at' => now()->utc()])
                    : DB::table('inventory_planning_settings')->where('id', $row->id)->update($values);
                abort_if($this->audit->record('inventory.planning_settings.updated', null, [
                    'weekly_budget_sen' => ['from' => $now['weeklyBudgetSen'], 'to' => $budget],
                    'branch_target_days' => ['from' => $now['branchTargetDays'], 'to' => $days],
                    'version' => $version,
                ], $locked) === null, 503, 'The change could not be audited. Nothing was saved.');

                return $this->current($organisationId);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lock_version' => 'Someone else changed these settings. Reload and try again.']);
        }
    }
}

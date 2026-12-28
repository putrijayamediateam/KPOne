<?php

namespace App\Domain\Shared\Services;

use App\Models\User;

/**
 * Owner, 28 Dec 2026 ("Pengurusan sahaja"): sales and payment figures in Insights are for management only. Everyone else
 * who may open Insights keeps the waiting times, patients and stock, and the money never leaves the server. Branch limits
 * stay with InsightsBranchScope, so a Branch Manager still sees their own branch only.
 */
final class InsightsSalesAccess
{
    public const PERMISSION = 'insights.sales.view.organisation';

    public const HOLDERS = ['director', 'finance_officer', 'account_assistant', 'administrator', 'business_development', 'branch_manager'];

    public static function allows(User $actor): bool
    {
        return $actor->can(self::PERMISSION);
    }

    /**
     * The Today report without money: only the patient counts stay under `sales`.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    public static function todayWithoutSales(array $report): array
    {
        return [
            ...array_diff_key($report, ['salesTrend' => true, 'rankings' => true]),
            'sales' => array_intersect_key($report['sales'], ['patientCount' => true, 'previousPatientCount' => true]),
        ];
    }
}

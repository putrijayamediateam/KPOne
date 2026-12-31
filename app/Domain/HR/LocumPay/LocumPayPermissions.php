<?php

namespace App\Domain\HR\LocumPay;

use App\Domain\Access\PermissionCatalogue;

/**
 * HR-15g locum pay statement (owner, 18 Nov 2026). A locum sees their own statement. The Director and the HR Manager
 * enter rates, mark shifts not worked and add corrections. The HR Manager, the Finance Officer and the Director confirm a
 * rate, never one they entered, except the HR Manager (owner, 28 Dec 2026). The Finance Officer and the Director record
 * that a month was paid outside KPJaya. KPJaya pays nothing. None of these is people or access authority.
 */
final class LocumPayPermissions
{
    public const VIEW_OWN = 'hr.locum_pay.view.own';

    public const MANAGE = 'hr.locum_pay.manage.organisation';

    public const FINANCE = 'hr.locum_pay.finance.organisation';

    public const DECIDE_RATE = 'hr.locum_pay.rates.decide.organisation';

    /** @return array<string, list<string>> */
    public static function grants(): array
    {
        return [
            self::VIEW_OWN => [PermissionCatalogue::LOCUM_ROLE],
            self::MANAGE => ['director', 'hr_manager'],
            self::FINANCE => ['finance_officer', 'director'],
            self::DECIDE_RATE => ['hr_manager', 'finance_officer', 'director'],
        ];
    }
}

<?php

namespace App\Domain\Organisation\Compliance;

/**
 * HR-11 clinic compliance (docs/teams/hr/HR-11-DESIGN.md section 8; owner, 2026-11-10: "yes, order is fine, go ahead").
 * Narrow permissions, one additive migration per slice; none is people or access authority, and Technical Admin, the
 * TV account and Marketing get none. HR-11a adds the licences permission, HR-11b the three fridge permissions, HR-11c the two audit permissions.
 */
final class CompliancePermissions
{
    public const LICENCES_MANAGE = 'compliance.licences.manage.organisation';

    public const FRIDGE_MANAGE = 'compliance.fridge.manage.organisation';

    public const FRIDGE_RECORD = 'compliance.fridge.record.branch';

    public const FRIDGE_REVIEW = 'compliance.fridge.review.branch';

    public const CHECKLISTS_MANAGE = 'compliance.checklists.manage.organisation';

    public const AUDITS_PERFORM = 'compliance.audits.perform.branch';

    /** Who opens the Fridge log page, under Front desk. */
    public const FRIDGE_LOG = [self::FRIDGE_MANAGE, self::FRIDGE_RECORD, self::FRIDGE_REVIEW];

    /** Who has a tab on the Compliance page: licences, audits, or their settings (the fridge set-up is one of them). */
    public const PAGE = [self::LICENCES_MANAGE, self::FRIDGE_MANAGE, self::CHECKLISTS_MANAGE, self::AUDITS_PERFORM];

    /** @return array<string, list<string>> */
    public static function grants(): array
    {
        return [
            self::LICENCES_MANAGE => ['director', 'administrator', 'hr_manager'],
            self::FRIDGE_MANAGE => ['director', 'administrator'],
            self::FRIDGE_RECORD => ['ca', 'ca_supervisor', 'director', 'administrator'],
            self::FRIDGE_REVIEW => ['ca_supervisor', 'director', 'administrator'],
            self::CHECKLISTS_MANAGE => ['director', 'administrator'],
            self::AUDITS_PERFORM => ['ca_supervisor', 'director', 'administrator'],
        ];
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clinical documents release (owner decision 2026-11-30: owner-confirmed doctor approval, 30 Nov 2026; no doctor is named
 * here). Marks exactly these template revisions production_approved: MC English revision 3 (mc-a4-v3), Referral
 * revision 1 (en, bm) and Attendance revision 1 (en, bm). MC revisions 1 and 2 stay DRAFT and may never be approved
 * (the relaxed CHECK allows approval for revision 3 English only). Issued snapshots are untouched: each keeps the
 * productionApproved value frozen when it was issued, so older copies still print DRAFT.
 * The append-only guards are switched off only around the approval statements.
 */
return new class extends Migration
{
    private const SHAPE_APPROVAL_RELEASED = "CHECK (language IN ('en','bm') AND revision >= 1 AND char_length(wording) BETWEEN 1 AND 2000 AND wording !~ '[<>]' AND ((revision = 1 AND renderer_version = 'mc-a4-v1') OR (revision = 2 AND renderer_version = 'mc-a4-v2') OR (revision = 3 AND renderer_version = 'mc-a4-v3' AND language = 'en')) AND (NOT production_approved OR (revision = 3 AND language = 'en')))";

    private const SHAPE_ALL_DRAFT = "CHECK (language IN ('en','bm') AND revision >= 1 AND char_length(wording) BETWEEN 1 AND 2000 AND wording !~ '[<>]' AND ((revision = 1 AND renderer_version = 'mc-a4-v1') OR (revision = 2 AND renderer_version = 'mc-a4-v2') OR (revision = 3 AND renderer_version = 'mc-a4-v3' AND language = 'en')) AND NOT production_approved)";

    public function up(): void
    {
        DB::statement('ALTER TABLE mc_template_revisions DROP CONSTRAINT mc_template_shape');
        DB::statement('ALTER TABLE mc_template_revisions ADD CONSTRAINT mc_template_shape '.self::SHAPE_APPROVAL_RELEASED);
        foreach (['referral', 'attendance'] as $kind) {
            DB::statement("ALTER TABLE {$kind}_template_revisions DROP CONSTRAINT {$kind}_template_revisions_production_approved_check");
            // Narrower than the original: approval is allowed only for the released revision, so a later revision needs its own deliberate migration.
            DB::statement("ALTER TABLE {$kind}_template_revisions ADD CONSTRAINT {$kind}_template_revisions_approval_released CHECK (NOT production_approved OR revision = 1)");
        }

        $this->approve('mc_template_revisions', 'mc_template_immutable', fn ($q) => $q->where('revision', 3)->where('language', 'en')->where('renderer_version', 'mc-a4-v3'));
        $this->approve('referral_template_revisions', 'referral_template_revisions_immutable', fn ($q) => $q->where('revision', 1));
        $this->approve('attendance_template_revisions', 'attendance_template_revisions_immutable', fn ($q) => $q->where('revision', 1));
    }

    public function down(): void
    {
        $used = DB::table('medical_certificates')->join('mc_template_revisions', 'mc_template_revisions.id', '=', 'medical_certificates.template_revision_id')
            ->where('mc_template_revisions.production_approved', true)->exists()
            || DB::table('referral_documents')->join('referral_template_revisions', 'referral_template_revisions.id', '=', 'referral_documents.template_revision_id')
                ->where('referral_template_revisions.production_approved', true)->exists()
            || DB::table('attendance_documents')->join('attendance_template_revisions', 'attendance_template_revisions.id', '=', 'attendance_documents.template_revision_id')
                ->where('attendance_template_revisions.production_approved', true)->exists();
        if ($used) {
            throw new RuntimeException('Documents were issued with approved wording; the approval cannot be withdrawn.');
        }
        $this->unapprove('mc_template_revisions', 'mc_template_immutable');
        $this->unapprove('referral_template_revisions', 'referral_template_revisions_immutable');
        $this->unapprove('attendance_template_revisions', 'attendance_template_revisions_immutable');
        DB::statement('ALTER TABLE mc_template_revisions DROP CONSTRAINT mc_template_shape');
        DB::statement('ALTER TABLE mc_template_revisions ADD CONSTRAINT mc_template_shape '.self::SHAPE_ALL_DRAFT);
        foreach (['referral', 'attendance'] as $kind) {
            DB::statement("ALTER TABLE {$kind}_template_revisions DROP CONSTRAINT {$kind}_template_revisions_approval_released");
            DB::statement("ALTER TABLE {$kind}_template_revisions ADD CONSTRAINT {$kind}_template_revisions_production_approved_check CHECK (NOT production_approved)");
        }
    }

    private function approve(string $table, string $trigger, callable $scope): void
    {
        DB::statement("ALTER TABLE {$table} DISABLE TRIGGER {$trigger}");
        $scope(DB::table($table))->update(['production_approved' => true]);
        DB::statement("ALTER TABLE {$table} ENABLE TRIGGER {$trigger}");
    }

    private function unapprove(string $table, string $trigger): void
    {
        DB::statement("ALTER TABLE {$table} DISABLE TRIGGER {$trigger}");
        DB::table($table)->update(['production_approved' => false]);
        DB::statement("ALTER TABLE {$table} ENABLE TRIGGER {$trigger}");
    }
};

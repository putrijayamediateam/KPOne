<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MC template revision 3 (owner decision 2026-11-30): the printed certificate follows the clinic's current template, in
 * English only, drawn by renderer "mc-a4-v3". Still DRAFT: production_approved stays false for every row, and releasing
 * approved wording remains a separate, doctor-gated migration. Revisions 1 and 2 and every issued snapshot are untouched;
 * an issued MC keeps the HTML frozen in its own encrypted snapshot. There is no Bahasa Melayu revision 3.
 */
return new class extends Migration
{
    private const FIELDS = ['patient_name', 'identification', 'issue_date', 'start_date', 'end_date', 'days_number', 'doctor_name', 'mmc_number', 'mc_number'];

    private const SHAPE_WITH_REVISION_3 = "CHECK (language IN ('en','bm') AND revision >= 1 AND char_length(wording) BETWEEN 1 AND 2000 AND wording !~ '[<>]' AND ((revision = 1 AND renderer_version = 'mc-a4-v1') OR (revision = 2 AND renderer_version = 'mc-a4-v2') OR (revision = 3 AND renderer_version = 'mc-a4-v3' AND language = 'en')) AND NOT production_approved)";

    private const SHAPE_WITH_REVISION_2 = "CHECK (language IN ('en','bm') AND revision >= 1 AND char_length(wording) BETWEEN 1 AND 2000 AND wording !~ '[<>]' AND ((revision = 1 AND renderer_version = 'mc-a4-v1') OR (revision = 2 AND renderer_version = 'mc-a4-v2')) AND NOT production_approved)";

    public function up(): void
    {
        DB::statement('ALTER TABLE mc_template_revisions DROP CONSTRAINT mc_template_shape');
        DB::statement('ALTER TABLE mc_template_revisions ADD CONSTRAINT mc_template_shape '.self::SHAPE_WITH_REVISION_3);

        DB::table('mc_template_revisions')->insert([
            'language' => 'en', 'revision' => 3, 'title' => 'MEDICAL CERTIFICATE',
            'wording' => "This is to certify that {{patient_name}} , {{identification}}\nwill be unfit on duty {{days_number}} day(s) (from {{start_date}} until {{end_date}})\nHe/She is to be re-examined on ____________ He/She is able to resume duties from ____________",
            'merge_fields' => json_encode(self::FIELDS, JSON_THROW_ON_ERROR), 'renderer_version' => 'mc-a4-v3',
            'production_approved' => false, 'created_at' => now()->utc()->format('Y-m-d H:i:s.uP'),
        ]);
    }

    public function down(): void
    {
        $used = DB::table('medical_certificates')->join('mc_template_revisions', 'mc_template_revisions.id', '=', 'medical_certificates.template_revision_id')
            ->where('mc_template_revisions.revision', 3)->exists();
        if ($used) {
            throw new RuntimeException('Medical certificates were issued with template revision 3; it cannot be removed.');
        }
        // Template rows are append-only; remove the unused revision 3 row with the guard switched off for this statement only.
        DB::statement('ALTER TABLE mc_template_revisions DISABLE TRIGGER mc_template_immutable');
        DB::table('mc_template_revisions')->where('revision', 3)->delete();
        DB::statement('ALTER TABLE mc_template_revisions ENABLE TRIGGER mc_template_immutable');
        DB::statement('ALTER TABLE mc_template_revisions DROP CONSTRAINT mc_template_shape');
        DB::statement('ALTER TABLE mc_template_revisions ADD CONSTRAINT mc_template_shape '.self::SHAPE_WITH_REVISION_2);
    }
};

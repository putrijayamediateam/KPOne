<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Offer letters for candidates who passed (owner, 28 Dec 2026, prototype idea 19; replaces "no offer in KPJaya" of
 * 10 Nov 2026). A candidate has no staff file yet, so the letter belongs to the application. It takes the next HRL number,
 * keeps an encrypted snapshot that never changes, and is cleared with the application's other details. Letter templates
 * may now be of the type "offer".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_job_offers', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->unsignedBigInteger('organisation_id');
            $t->unsignedBigInteger('application_id');
            $t->unsignedBigInteger('template_version_id')->nullable(); // null: KPJaya's sample wording
            $t->char('language', 2);
            $t->unsignedSmallInteger('year');
            $t->unsignedInteger('number');
            $t->string('reference', 20);
            $t->text('snapshot_encrypted')->nullable();
            $t->char('snapshot_hash', 64);
            $t->date('reply_by');
            $t->string('reply', 8)->nullable();
            $t->timestampTz('replied_at')->nullable();
            $t->unsignedBigInteger('reply_recorded_by_user_id')->nullable();
            $t->timestampTz('replaced_at')->nullable();
            $t->unsignedBigInteger('issued_by_user_id');
            $t->timestampTz('issued_at');
            $t->timestampTz('purged_at')->nullable();
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestampsTz();
            $t->foreign('organisation_id', 'hr_job_offers_org_fk')->references('id')->on('organisations')->restrictOnDelete();
            $t->foreign('application_id', 'hr_job_offers_application_fk')->references('id')->on('hr_job_applications')->restrictOnDelete();
            $t->foreign(['template_version_id', 'organisation_id'], 'hr_job_offers_template_fk')->references(['id', 'organisation_id'])->on('hr_letter_template_versions')->restrictOnDelete();
            foreach (['issued_by_user_id', 'reply_recorded_by_user_id'] as $column) {
                $t->foreign([$column, 'organisation_id'], "hr_job_offers_{$column}_fk")->references(['id', 'organisation_id'])->on('users')->restrictOnDelete();
            }
            $t->unique(['organisation_id', 'year', 'number'], 'hr_job_offers_number_once');
        });
        DB::statement("ALTER TABLE hr_job_offers ADD CONSTRAINT hr_job_offers_shape CHECK (
            language IN ('en', 'bm') AND number BETWEEN 1 AND 999999 AND reference = 'HRL/' || year || '/' || lpad(number::text, 6, '0')
            AND snapshot_hash ~ '^[0-9a-f]{64}\$' AND lock_version >= 1 AND (reply IS NULL OR reply IN ('accepted', 'declined'))
            AND (reply IS NULL) = (replied_at IS NULL) AND (reply IS NULL) = (reply_recorded_by_user_id IS NULL)
            AND (replaced_at IS NULL OR reply IS NULL) AND (snapshot_encrypted IS NULL) = (purged_at IS NOT NULL))");
        // One offer at a time: a new one replaces an unanswered one, or follows a declined one.
        DB::statement("CREATE UNIQUE INDEX hr_job_offers_one_live ON hr_job_offers (application_id) WHERE replaced_at IS NULL AND reply IS DISTINCT FROM 'declined'");
        DB::statement('ALTER TABLE hr_letter_templates DROP CONSTRAINT hr_letter_templates_shape');
        DB::statement("ALTER TABLE hr_letter_templates ADD CONSTRAINT hr_letter_templates_shape CHECK (
            type IN ('confirmation', 'warning', 'show_cause', 'other', 'offer') AND current_version >= 1 AND lock_version >= 1
            AND ((retired_at IS NULL) = (retired_by_user_id IS NULL)))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_job_offer() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP = 'INSERT' THEN
  IF NEW.reply IS NOT NULL OR NEW.replaced_at IS NOT NULL OR NEW.purged_at IS NOT NULL OR NEW.lock_version <> 1 THEN
   RAISE EXCEPTION 'An offer is issued current' USING ERRCODE = '23514';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM hr_job_applications a WHERE a.id = NEW.application_id AND a.organisation_id = NEW.organisation_id
      AND a.status = 'passed' AND a.purged_at IS NULL) THEN
   RAISE EXCEPTION 'An offer is for a candidate who passed' USING ERRCODE = '23514';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM hr_letter_counters c WHERE c.organisation_id = NEW.organisation_id AND c.year = NEW.year AND c.last_number = NEW.number) THEN
   RAISE EXCEPTION 'An offer takes the counter''s number' USING ERRCODE = '23514';
  END IF;
  RETURN NEW;
 END IF;
 IF NEW.id <> OLD.id OR NEW.public_id <> OLD.public_id OR NEW.organisation_id <> OLD.organisation_id OR NEW.application_id <> OLD.application_id
   OR NEW.template_version_id IS DISTINCT FROM OLD.template_version_id OR NEW.language <> OLD.language OR NEW.year <> OLD.year OR NEW.number <> OLD.number
   OR NEW.reference <> OLD.reference OR NEW.snapshot_hash <> OLD.snapshot_hash OR NEW.reply_by <> OLD.reply_by OR NEW.issued_by_user_id <> OLD.issued_by_user_id
   OR NEW.issued_at <> OLD.issued_at OR NEW.created_at IS DISTINCT FROM OLD.created_at OR NEW.lock_version <> OLD.lock_version + 1
   OR (NEW.snapshot_encrypted IS DISTINCT FROM OLD.snapshot_encrypted AND NEW.snapshot_encrypted IS NOT NULL)
   OR (OLD.purged_at IS NOT NULL) OR (OLD.replaced_at IS NOT NULL AND (NEW.replaced_at IS DISTINCT FROM OLD.replaced_at OR NEW.reply IS NOT NULL)) THEN
  RAISE EXCEPTION 'An issued offer cannot be changed' USING ERRCODE = 'P0001';
 END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER hr_job_offers_guard BEFORE INSERT OR UPDATE ON hr_job_offers FOR EACH ROW EXECUTE FUNCTION guard_hr_job_offer();
CREATE TRIGGER hr_job_offers_no_delete BEFORE DELETE ON hr_job_offers FOR EACH ROW EXECUTE FUNCTION guard_hr_records_append_only();
CREATE TRIGGER hr_job_offers_truncate BEFORE TRUNCATE ON hr_job_offers FOR EACH STATEMENT EXECUTE FUNCTION guard_hr_records_append_only();
SQL);
    }

    public function down(): void
    {
        // HR record evidence is retained, following the evidence convention.
    }
};

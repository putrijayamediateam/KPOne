<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EA forms (owner, 28 Dec 2026): the yearly statement of pay (C.P.8A), one row per person, year and version. A row holds
 * only what a person typed (months paid before KPJaya and other amounts), who checked it, and the encrypted snapshot
 * written when it is issued. An issued form never changes; a correction is a new version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_ea_forms', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->unsignedBigInteger('organisation_id');
            $t->unsignedBigInteger('worker_id');
            $t->unsignedBigInteger('user_id'); // the person the form is about; guard_hr_self_decision reads it
            $t->unsignedSmallInteger('year');
            $t->unsignedSmallInteger('version')->default(1);
            $t->text('typed_encrypted')->nullable();
            $t->unsignedBigInteger('entered_by_user_id')->nullable();
            $t->timestampTz('entered_at')->nullable();
            $t->unsignedBigInteger('decided_by_user_id')->nullable(); // who checked the figures
            $t->timestampTz('decided_at')->nullable();
            $t->char('checked_hash', 64)->nullable(); // keyed hash of the figures that were checked
            $t->unsignedBigInteger('issued_by_user_id')->nullable();
            $t->timestampTz('issued_at')->nullable();
            $t->text('snapshot_encrypted')->nullable();
            $t->char('snapshot_hash', 64)->nullable();
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestampsTz();
            $t->foreign(['worker_id', 'organisation_id'], 'hr_ea_forms_worker_fk')->references(['id', 'organisation_id'])->on('hr_workers')->restrictOnDelete();
            foreach (['user_id', 'entered_by_user_id', 'decided_by_user_id', 'issued_by_user_id'] as $column) {
                $t->foreign([$column, 'organisation_id'], "hr_ea_forms_{$column}_fk")->references(['id', 'organisation_id'])->on('users')->restrictOnDelete();
            }
            $t->unique(['worker_id', 'year', 'version'], 'hr_ea_forms_once');
            $t->index(['organisation_id', 'year'], 'hr_ea_forms_year');
            $t->index(['user_id', 'issued_at'], 'hr_ea_forms_user');
        });
        DB::statement(<<<'SQL'
ALTER TABLE hr_ea_forms ADD CONSTRAINT hr_ea_forms_shape CHECK (
 year BETWEEN 2020 AND 2100 AND version >= 1
 AND (typed_encrypted IS NULL) = (entered_by_user_id IS NULL) AND (entered_by_user_id IS NULL) = (entered_at IS NULL)
 AND (decided_by_user_id IS NULL) = (decided_at IS NULL) AND (decided_by_user_id IS NULL) = (checked_hash IS NULL)
 AND (issued_by_user_id IS NULL) = (issued_at IS NULL) AND (issued_by_user_id IS NULL) = (snapshot_encrypted IS NULL)
 AND (issued_by_user_id IS NULL) = (snapshot_hash IS NULL)
 AND (issued_by_user_id IS NULL OR (decided_by_user_id IS NOT NULL AND issued_by_user_id <> user_id))
)
SQL);
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_ea_form() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF OLD.issued_at IS NOT NULL THEN
  RAISE EXCEPTION 'An issued EA form never changes' USING ERRCODE = 'P0001';
 END IF;
 IF NEW.id <> OLD.id OR NEW.public_id <> OLD.public_id OR NEW.organisation_id <> OLD.organisation_id OR NEW.worker_id <> OLD.worker_id
   OR NEW.user_id <> OLD.user_id OR NEW.year <> OLD.year OR NEW.version <> OLD.version THEN
  RAISE EXCEPTION 'An EA form keeps its person and year' USING ERRCODE = 'P0001';
 END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER hr_ea_forms_guard BEFORE UPDATE ON hr_ea_forms FOR EACH ROW EXECUTE FUNCTION guard_hr_ea_form();
CREATE OR REPLACE FUNCTION guard_hr_ea_form_insert() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NOT EXISTS (SELECT 1 FROM hr_workers WHERE id = NEW.worker_id AND user_id = NEW.user_id) THEN
  RAISE EXCEPTION 'An EA form belongs to the worker''s own account' USING ERRCODE = '23514';
 END IF;
 IF NEW.issued_at IS NOT NULL THEN
  RAISE EXCEPTION 'An EA form is checked before it is issued' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER hr_ea_forms_insert BEFORE INSERT ON hr_ea_forms FOR EACH ROW EXECUTE FUNCTION guard_hr_ea_form_insert();
-- The checker is not the person who typed the amounts unless they are the HR Manager, and never the person themselves.
CREATE TRIGGER hr_ea_forms_self_decision BEFORE INSERT OR UPDATE OF decided_by_user_id, entered_by_user_id ON hr_ea_forms FOR EACH ROW WHEN (NEW.decided_by_user_id IS NOT NULL) EXECUTE FUNCTION guard_hr_self_decision();
CREATE TRIGGER hr_ea_forms_no_delete BEFORE DELETE ON hr_ea_forms FOR EACH ROW EXECUTE FUNCTION guard_hr_records_append_only();
CREATE TRIGGER hr_ea_forms_truncate BEFORE TRUNCATE ON hr_ea_forms FOR EACH STATEMENT EXECUTE FUNCTION guard_hr_records_append_only();
SQL);
    }

    public function down(): void
    {
        // HR payroll evidence is retained, following the evidence convention.
    }
};

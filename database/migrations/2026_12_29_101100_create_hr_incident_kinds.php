<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kinds of incident the clinic adds itself, and the standard kinds it does not use (owner, 31 Dec 2026). The five standard
 * kinds stay in code (IncidentService::CATEGORIES); one gets a row here only once it is switched off. A kind is never
 * renamed or deleted, so an old report always says what it said. Patient care and Staff conduct always stay on: clinical
 * review and "Send to the Director only" depend on them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_incident_kinds', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('organisation_id');
            $t->string('code', 20);
            $t->string('name', 60);
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by_user_id');
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestampsTz();
            $t->unique(['organisation_id', 'code'], 'hr_incident_kinds_code_unique');
            $t->foreign('organisation_id', 'hr_incident_kinds_org_fk')->references('id')->on('organisations')->restrictOnDelete();
            $t->foreign(['created_by_user_id', 'organisation_id'], 'hr_incident_kinds_creator_fk')->references(['id', 'organisation_id'])->on('users')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX hr_incident_kinds_name_unique ON hr_incident_kinds (organisation_id, lower(name))');
        DB::statement("ALTER TABLE hr_incident_kinds ADD CONSTRAINT hr_incident_kinds_shape CHECK (lock_version >= 1 AND length(btrim(name)) >= 2
            AND (code IN ('workplace_safety', 'equipment_premises', 'near_miss') OR code ~ '^kind_[a-z0-9]{10}$'))");
        DB::statement('ALTER TABLE hr_incidents DROP CONSTRAINT hr_incidents_shape');
        DB::statement("ALTER TABLE hr_incidents ADD CONSTRAINT hr_incidents_shape CHECK (
            status IN ('reported', 'acknowledged', 'closed') AND lock_version >= 1
            AND (category IN ('workplace_safety', 'staff_conduct', 'equipment_premises', 'near_miss', 'patient_care') OR category ~ '^kind_[a-z0-9]{10}$')
            AND (NOT director_only OR category = 'staff_conduct')
            AND ((acknowledged_at IS NULL) = (acknowledged_by_user_id IS NULL)) AND ((status = 'reported') = (acknowledged_at IS NULL))
            AND ((status = 'closed') = (closed_at IS NOT NULL)) AND ((closed_at IS NULL) = (closed_by_user_id IS NULL))
            AND ((closed_at IS NULL) = (outcome_encrypted IS NULL))
            AND ((discipline_case_id IS NULL) = (linked_at IS NULL)) AND ((linked_at IS NULL) = (linked_by_user_id IS NULL))
            AND acknowledged_by_user_id IS DISTINCT FROM reporter_user_id AND closed_by_user_id IS DISTINCT FROM reporter_user_id
            AND linked_by_user_id IS DISTINCT FROM reporter_user_id)");
        DB::unprepared(<<<'SQL'
-- A report is sent only with a kind in use: one switched off, or one of another organisation, is refused.
CREATE OR REPLACE FUNCTION guard_hr_incident_kind_in_use() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE active boolean;
BEGIN
 SELECT k.is_active INTO active FROM hr_incident_kinds k WHERE k.organisation_id = NEW.organisation_id AND k.code = NEW.category FOR SHARE;
 IF active IS FALSE OR (active IS NULL AND NEW.category LIKE 'kind\_%') THEN
  RAISE EXCEPTION 'This kind of incident is not in use' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER hr_incidents_kind_guard BEFORE INSERT ON hr_incidents FOR EACH ROW EXECUTE FUNCTION guard_hr_incident_kind_in_use();

CREATE OR REPLACE FUNCTION guard_hr_incident_kind() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NEW.id <> OLD.id OR NEW.organisation_id <> OLD.organisation_id OR NEW.code <> OLD.code OR NEW.name <> OLD.name
   OR NEW.created_by_user_id <> OLD.created_by_user_id OR NEW.created_at IS DISTINCT FROM OLD.created_at OR NEW.lock_version <> OLD.lock_version + 1 THEN
  RAISE EXCEPTION 'A kind of incident is only switched on or off' USING ERRCODE = 'P0001';
 END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER hr_incident_kinds_guard BEFORE UPDATE ON hr_incident_kinds FOR EACH ROW EXECUTE FUNCTION guard_hr_incident_kind();
CREATE TRIGGER hr_incident_kinds_no_delete BEFORE DELETE ON hr_incident_kinds FOR EACH ROW EXECUTE FUNCTION guard_hr_records_append_only();
CREATE TRIGGER hr_incident_kinds_no_truncate BEFORE TRUNCATE ON hr_incident_kinds FOR EACH STATEMENT EXECUTE FUNCTION guard_hr_records_append_only();
SQL);
    }

    public function down(): void {} // HR record evidence is retained, following the evidence convention.
};

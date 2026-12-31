<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Appointment letters for a staff file (owner, 28 Dec 2026, HR prototype): a letter and a template may be of the type
 * "appointment". Without a clinic template the letter uses KPJaya's sample wording, so it has no template version.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE hr_letters ALTER COLUMN template_version_id DROP NOT NULL');
        DB::statement('ALTER TABLE hr_letters DROP CONSTRAINT hr_letters_shape');
        DB::statement("ALTER TABLE hr_letters ADD CONSTRAINT hr_letters_shape CHECK (
            type IN ('appointment', 'confirmation', 'warning', 'show_cause', 'other') AND language IN ('en', 'bm')
            AND (template_version_id IS NOT NULL OR type = 'appointment')
            AND year BETWEEN 2000 AND 2999 AND number BETWEEN 1 AND 999999
            AND reference = 'HRL/' || year || '/' || lpad(number::text, 6, '0')
            AND snapshot_hash ~ '^[0-9a-f]{64}\$' AND lock_version >= 1
            AND ((given_on IS NULL) = (given_recorded_by_user_id IS NULL))
            AND ((voided_at IS NULL) = (voided_by_user_id IS NULL) AND (voided_at IS NULL) = (void_reason IS NULL))
            AND (void_reason IS NULL OR void_reason IN ('wrong_person', 'wrong_content', 'issued_in_error', 'replaced', 'other')))");
        DB::statement('ALTER TABLE hr_letter_templates DROP CONSTRAINT hr_letter_templates_shape');
        DB::statement("ALTER TABLE hr_letter_templates ADD CONSTRAINT hr_letter_templates_shape CHECK (
            type IN ('appointment', 'confirmation', 'warning', 'show_cause', 'other', 'offer') AND current_version >= 1 AND lock_version >= 1
            AND ((retired_at IS NULL) = (retired_by_user_id IS NULL)))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_letter_insert() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE old RECORD;
BEGIN
 IF NEW.voided_at IS NOT NULL OR NEW.given_on IS NOT NULL OR NEW.lock_version <> 1 THEN
  RAISE EXCEPTION 'A letter is issued current' USING ERRCODE = '23514';
 END IF;
 IF NOT EXISTS (SELECT 1 FROM hr_letter_counters c WHERE c.organisation_id = NEW.organisation_id AND c.year = NEW.year AND c.last_number = NEW.number) THEN
  RAISE EXCEPTION 'A letter takes the counter''s number' USING ERRCODE = '23514';
 END IF;
 IF NOT (NEW.type = 'appointment' AND NEW.template_version_id IS NULL) AND NOT EXISTS (SELECT 1 FROM hr_letter_template_versions v JOIN hr_letter_templates t ON t.id = v.template_id
     WHERE v.id = NEW.template_version_id AND t.organisation_id = NEW.organisation_id AND t.type = NEW.type
       AND t.retired_at IS NULL AND v.version = t.current_version) THEN
  RAISE EXCEPTION 'A letter comes from the current version of a template of its type that is not retired' USING ERRCODE = '23514';
 END IF;
 IF NEW.replaces_letter_id IS NOT NULL THEN
  SELECT id, worker_id, voided_at INTO old FROM hr_letters WHERE id = NEW.replaces_letter_id AND organisation_id = NEW.organisation_id FOR UPDATE;
  IF NOT FOUND OR old.id >= NEW.id OR old.worker_id <> NEW.worker_id OR old.voided_at IS NOT NULL THEN
   RAISE EXCEPTION 'A letter replaces an earlier letter of the same person that is not void' USING ERRCODE = '23514';
  END IF;
 END IF;
 RETURN NEW;
END $$;
CREATE OR REPLACE FUNCTION guard_hr_letter() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NEW.id <> OLD.id OR NEW.public_id <> OLD.public_id OR NEW.organisation_id <> OLD.organisation_id OR NEW.worker_id <> OLD.worker_id
   OR NEW.template_version_id IS DISTINCT FROM OLD.template_version_id OR NEW.type <> OLD.type OR NEW.language <> OLD.language
   OR NEW.year <> OLD.year OR NEW.number <> OLD.number OR NEW.reference <> OLD.reference
   OR NEW.snapshot_encrypted <> OLD.snapshot_encrypted OR NEW.snapshot_hash <> OLD.snapshot_hash
   OR NEW.replaces_letter_id IS DISTINCT FROM OLD.replaces_letter_id OR NEW.issued_by_user_id <> OLD.issued_by_user_id
   OR NEW.issued_at <> OLD.issued_at OR NEW.created_at IS DISTINCT FROM OLD.created_at OR NEW.lock_version <> OLD.lock_version + 1 THEN
  RAISE EXCEPTION 'An issued letter cannot be changed' USING ERRCODE = 'P0001';
 END IF;
 IF OLD.given_on IS NOT NULL AND (NEW.given_on IS DISTINCT FROM OLD.given_on OR NEW.given_recorded_by_user_id IS DISTINCT FROM OLD.given_recorded_by_user_id) THEN
  RAISE EXCEPTION 'When a letter was given is recorded once' USING ERRCODE = 'P0001';
 END IF;
 IF OLD.voided_at IS NOT NULL AND (NEW.voided_at IS DISTINCT FROM OLD.voided_at OR NEW.voided_by_user_id IS DISTINCT FROM OLD.voided_by_user_id
   OR NEW.void_reason IS DISTINCT FROM OLD.void_reason OR NEW.given_on IS DISTINCT FROM OLD.given_on) THEN
  RAISE EXCEPTION 'A void letter stays void' USING ERRCODE = 'P0001';
 END IF;
 -- "Replaced" is set only once a replacement points at this letter (Suresh, M2).
 IF OLD.voided_at IS NULL AND NEW.void_reason = 'replaced' AND NOT EXISTS (SELECT 1 FROM hr_letters WHERE replaces_letter_id = OLD.id) THEN
  RAISE EXCEPTION 'A letter is replaced only by a replacement' USING ERRCODE = 'P0001';
 END IF;
 RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        // HR record evidence is retained, following the evidence convention.
    }
};

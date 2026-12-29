<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Why a person's pay changes (owner, HR prototype, 28 Dec 2026). Optional, and like the rest of a profile it never changes. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE hr_pay_profiles ADD COLUMN change_reason varchar(20) NULL,
 ADD CONSTRAINT hr_pay_profiles_change_reason CHECK (change_reason IN ('yearly_increase', 'promotion', 'passed_probation', 'correction', 'other'));

CREATE OR REPLACE FUNCTION guard_hr_pay_profile_reason() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 RAISE EXCEPTION 'A pay profile never changes after it is entered; enter a new one' USING ERRCODE = 'P0001';
END $$;
CREATE TRIGGER hr_pay_profiles_reason_guard BEFORE UPDATE ON hr_pay_profiles FOR EACH ROW
 WHEN (NEW.change_reason IS DISTINCT FROM OLD.change_reason) EXECUTE FUNCTION guard_hr_pay_profile_reason();
SQL);
    }

    public function down(): void
    {
        // HR payroll evidence is retained, following the evidence convention.
    }
};

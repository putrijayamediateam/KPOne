<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Owner, 31 Dec 2026: the location check may be on at every branch; the "one branch at a time" guard goes. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_location_check_setting() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('hr_location_check:' || NEW.organisation_id, 0));
 IF NOT hr_user_holds(NEW.created_by_user_id, 'hr.attendance.location.manage.organisation') THEN
  RAISE EXCEPTION 'Only someone who manages the location check changes it' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
SQL);
    }

    public function down(): void {} // More than one branch may be on by then, so the old guard cannot return.
};

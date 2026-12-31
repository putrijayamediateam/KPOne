<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 28 Dec 2026: the HR Manager decides attendance corrections and overtime they entered for someone else, but never
 * their own. Everyone else still needs a second person. The rule moves from each table's CHECK, which cannot read roles,
 * into the trigger of 2026_12_28_100200, which now also knows who proposed or asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_self_decision() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE entry jsonb := to_jsonb(NEW);
BEGIN
 IF NEW.decided_by_user_id = COALESCE(entry ->> 'entered_by_user_id', entry ->> 'proposed_by_user_id', entry ->> 'requested_by_user_id')::bigint AND NOT EXISTS (
   SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
   WHERE mr.model_type = 'App\Models\User' AND mr.model_id = NEW.decided_by_user_id AND r.name = 'hr_manager') THEN
  RAISE EXCEPTION 'Only the HR Manager decides an entry they made' USING ERRCODE = '23514';
 END IF;
 IF NEW.decided_by_user_id = (entry ->> 'user_id')::bigint THEN
  RAISE EXCEPTION 'Nobody decides an entry about themselves' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
SQL);
        DB::statement('ALTER TABLE hr_attendance_corrections DROP CONSTRAINT hr_attendance_corrections_shape');
        DB::statement(<<<'SQL'
ALTER TABLE hr_attendance_corrections ADD CONSTRAINT hr_attendance_corrections_shape CHECK (
 kind IN ('change_in', 'set_out', 'add_day')
 AND reason_code IN ('forgot', 'system_problem', 'wrong_time', 'away_from_branch', 'other')
 AND status IN ('pending', 'approved', 'rejected', 'cancelled')
 AND (kind <> 'change_in' OR (clock_session_id IS NOT NULL AND proposed_in_at IS NOT NULL AND proposed_out_at IS NULL))
 AND (kind <> 'set_out' OR (clock_session_id IS NOT NULL AND proposed_out_at IS NOT NULL AND proposed_in_at IS NULL))
 AND (kind <> 'add_day' OR (clock_session_id IS NULL AND proposed_in_at IS NOT NULL AND proposed_out_at IS NOT NULL AND proposed_out_at > proposed_in_at))
 AND (status IN ('pending', 'cancelled')) = (decided_by_user_id IS NULL)
 AND (decided_by_user_id IS NULL OR decided_by_user_id <> user_id)
 AND (status <> 'rejected' OR decision_reason IN ('not_confirmed', 'wrong_kind', 'other'))
 AND (created_session_id IS NULL OR (kind = 'add_day' AND status = 'approved'))
)
SQL);
        DB::statement('ALTER TABLE hr_overtime_requests DROP CONSTRAINT hr_overtime_requests_shape');
        DB::statement(<<<'SQL'
ALTER TABLE hr_overtime_requests ADD CONSTRAINT hr_overtime_requests_shape CHECK (
 status IN ('pending', 'approved', 'rejected', 'withdrawn', 'reversed')
 AND reason_code IN ('patient_load', 'cover_absence', 'stayed_to_finish', 'asked_by_manager', 'other')
 AND day_type IN ('normal', 'rest_day', 'public_holiday')
 AND minutes_requested BETWEEN 1 AND 1440
 AND (status IN ('pending', 'withdrawn')) = (decided_by_user_id IS NULL)
 AND (decided_by_user_id IS NULL) = (decided_at IS NULL)
 AND (status IN ('approved', 'reversed')) = (minutes_approved IS NOT NULL)
 AND (status IN ('approved', 'reversed')) = (overtime_setting_id IS NOT NULL)
 AND (status IN ('approved', 'reversed')) = (multiplier IS NOT NULL)
 AND (status IN ('approved', 'reversed')) = (worked_minutes_at_decision IS NOT NULL)
 AND (worked_minutes_at_decision IS NULL OR worked_minutes_at_decision BETWEEN 0 AND 1440)
 AND (status IN ('approved', 'rejected', 'reversed') OR decision_reason IS NULL)
 AND (minutes_approved IS NULL OR (minutes_approved >= 1 AND minutes_approved <= minutes_requested))
 AND (decided_by_user_id IS NULL OR decided_by_user_id <> user_id)
 AND (status <> 'rejected' OR decision_reason IN ('not_agreed', 'not_overtime', 'wrong_day', 'other'))
 AND (status NOT IN ('approved', 'reversed') OR (minutes_approved = minutes_requested AND decision_reason IS NULL)
   OR (minutes_approved < minutes_requested AND decision_reason IN ('not_needed', 'more_than_agreed', 'other')))
 AND (status = 'reversed') = (reversed_by_user_id IS NOT NULL)
 AND (reversed_by_user_id IS NULL) = (reversed_at IS NULL)
 AND (status <> 'reversed' OR (reversed_by_user_id <> user_id AND reverse_reason IN ('mistake', 'hours_changed', 'other')))
 AND (status = 'reversed' OR reverse_reason IS NULL)
)
SQL);
        foreach (['hr_attendance_corrections', 'hr_overtime_requests'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_self_decision BEFORE INSERT OR UPDATE OF decided_by_user_id ON {$table} FOR EACH ROW WHEN (NEW.decided_by_user_id IS NOT NULL) EXECUTE FUNCTION guard_hr_self_decision()");
        }
    }

    public function down(): void {} // Decisions already made by the HR Manager who entered them stay valid.
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 28 Dec 2026: the HR Manager confirms leave balance entries and checks statutory tables and MTD schedules they
 * entered themselves, but never a leave balance entry about themselves. Everyone else still needs a second person. A
 * CHECK cannot read roles, so the rule moves from each table's CHECK into one trigger.
 */
return new class extends Migration
{
    private const TABLES = ['hr_leave_openings', 'hr_leave_adjustments', 'hr_statutory_tables', 'hr_mtd_schedules'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_self_decision() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NEW.decided_by_user_id = NEW.entered_by_user_id AND NOT EXISTS (
   SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
   WHERE mr.model_type = 'App\Models\User' AND mr.model_id = NEW.decided_by_user_id AND r.name = 'hr_manager') THEN
  RAISE EXCEPTION 'Only the HR Manager decides an entry they made' USING ERRCODE = '23514';
 END IF;
 IF NEW.decided_by_user_id = (to_jsonb(NEW) ->> 'user_id')::bigint THEN
  RAISE EXCEPTION 'Nobody decides an entry about themselves' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
SQL);
        foreach (['hr_leave_openings', 'hr_leave_adjustments'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_shape");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_shape CHECK (status IN ('pending', 'confirmed', 'rejected') AND halves BETWEEN -730 AND 730 AND (status = 'pending') = (decided_by_user_id IS NULL))");
        }
        foreach (['hr_statutory_tables' => "scheme IN ('epf', 'socso', 'eis', 'hrd') AND char_length(btrim(category)) BETWEEN 2 AND 60 AND rounding IN ('none', 'nearest_sen', 'up_ringgit')",
            'hr_mtd_schedules' => "year BETWEEN 2000 AND 2099 AND rounding IN ('up_5_sen', 'nearest_sen', 'none')"] as $table => $own) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_shape");
            DB::statement(<<<SQL
ALTER TABLE {$table} ADD CONSTRAINT {$table}_shape CHECK (
 {$own}
 AND char_length(btrim(source_note)) BETWEEN 2 AND 200
 AND status IN ('entered', 'checked', 'rejected', 'withdrawn', 'replaced')
 AND (decided_by_user_id IS NULL) = (decided_at IS NULL)
 AND (status IN ('entered', 'withdrawn')) = (decided_by_user_id IS NULL)
 AND (status = 'rejected') = (decision_reason IS NOT NULL)
 AND (decision_reason IS NULL OR decision_reason IN ('wrong_figures', 'wrong_category', 'wrong_date', 'other'))
)
SQL);
        }
        foreach (self::TABLES as $table) {
            DB::statement("CREATE TRIGGER {$table}_self_decision BEFORE INSERT OR UPDATE OF decided_by_user_id ON {$table} FOR EACH ROW WHEN (NEW.decided_by_user_id IS NOT NULL) EXECUTE FUNCTION guard_hr_self_decision()");
        }
    }

    public function down(): void {} // Entries already confirmed by their own HR Manager stay valid.
};

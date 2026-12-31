<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Owner, 28 Dec 2026: the HR Manager approves and locks a payroll run they prepared, and confirms a pay profile they
 * entered, but never their own pay profile or a run that pays their own staff claim. Everyone else still needs a second
 * person. A CHECK cannot read roles, so those rules move from two CHECKs into triggers; the rest of each CHECK and guard
 * is that of 2026_11_10_002300 and 2026_11_10_002500. Additive grant; a missing role is logged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE hr_pay_profiles DROP CONSTRAINT hr_pay_profiles_shape');
        DB::statement(<<<'SQL'
ALTER TABLE hr_pay_profiles ADD CONSTRAINT hr_pay_profiles_shape CHECK (
 pay_type IN ('monthly', 'hourly')
 AND status IN ('waiting', 'confirmed', 'rejected', 'withdrawn', 'replaced')
 AND (epf = (epf_category IS NOT NULL)) AND (epf_category IS NULL OR char_length(btrim(epf_category)) BETWEEN 2 AND 60)
 AND (socso = (socso_category IS NOT NULL)) AND (socso_category IS NULL OR char_length(btrim(socso_category)) BETWEEN 2 AND 60)
 AND (decided_by_user_id IS NULL) = (decided_at IS NULL)
 AND (status IN ('waiting', 'withdrawn')) = (decided_by_user_id IS NULL)
 AND (status = 'rejected') = (decision_reason IS NOT NULL)
 AND (decision_reason IS NULL OR decision_reason IN ('wrong_amount', 'wrong_person', 'wrong_schemes', 'wrong_date', 'other'))
)
SQL);
        // The worker's own profile stays refused by guard_hr_pay_profile.
        DB::statement('CREATE TRIGGER hr_pay_profiles_self_decision BEFORE INSERT OR UPDATE OF decided_by_user_id ON hr_pay_profiles FOR EACH ROW WHEN (NEW.decided_by_user_id IS NOT NULL) EXECUTE FUNCTION guard_hr_self_decision()');

        DB::statement('ALTER TABLE hr_payroll_runs DROP CONSTRAINT hr_payroll_runs_shape');
        DB::statement(<<<'SQL'
ALTER TABLE hr_payroll_runs ADD CONSTRAINT hr_payroll_runs_shape CHECK (
 kind IN ('regular', 'adjustment')
 AND (kind = 'adjustment') = (adjusts_run_id IS NOT NULL)
 AND status IN ('draft', 'sent', 'approved', 'locked')
 AND EXTRACT(DAY FROM month) = 1
 AND (group_pay_day IS NULL OR group_pay_day BETWEEN 1 AND 31)
 AND (status IN ('sent', 'approved', 'locked')) = (sent_by_user_id IS NOT NULL AND versions IS NOT NULL)
 AND (status IN ('approved', 'locked')) = (approved_by_user_id IS NOT NULL)
 AND (status = 'locked') = (locked_by_user_id IS NOT NULL)
 AND (sent_by_user_id IS NULL) = (sent_at IS NULL)
 AND (approved_by_user_id IS NULL) = (approved_at IS NULL)
 AND (locked_by_user_id IS NULL) = (locked_at IS NULL)
 AND (locked_by_user_id IS NULL OR locked_by_user_id = approved_by_user_id)
)
SQL);
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_payroll_run_approver() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NEW.approved_by_user_id IN (NEW.prepared_by_user_id, NEW.sent_by_user_id) AND NOT EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
    WHERE mr.model_type = 'App\Models\User' AND mr.model_id = NEW.approved_by_user_id AND r.name = 'hr_manager') THEN
  RAISE EXCEPTION 'Only the HR Manager approves a payroll run they prepared' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER hr_payroll_runs_approver BEFORE INSERT OR UPDATE OF approved_by_user_id ON hr_payroll_runs FOR EACH ROW WHEN (NEW.approved_by_user_id IS NOT NULL) EXECUTE FUNCTION guard_hr_payroll_run_approver();

CREATE OR REPLACE FUNCTION guard_hr_payroll_run_action() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE r RECORD; hr boolean;
BEGIN
 SELECT prepared_by_user_id, sent_by_user_id, approved_by_user_id INTO r FROM hr_payroll_runs WHERE id = NEW.run_id;
 hr := EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles o ON o.id = mr.role_id
    WHERE mr.model_type = 'App\Models\User' AND mr.model_id = NEW.actor_user_id AND o.name = 'hr_manager');
 IF NOT hr AND NEW.action IN ('approved', 'returned', 'locked') AND (NEW.actor_user_id = r.prepared_by_user_id OR NEW.actor_user_id = r.sent_by_user_id
   OR EXISTS (SELECT 1 FROM hr_payroll_run_actions a WHERE a.run_id = NEW.run_id AND a.action = 'prepared' AND a.actor_user_id = NEW.actor_user_id)) THEN
  RAISE EXCEPTION 'Someone other than the preparer approves, returns and locks a payroll run' USING ERRCODE = '23514';
 END IF;
 IF NEW.action = 'locked' AND EXISTS (SELECT 1 FROM hr_payroll_lines l JOIN hr_staff_claims c ON c.id = l.source_id
   WHERE l.run_id = NEW.run_id AND l.kind = 'claim' AND (c.claimant_user_id = NEW.actor_user_id OR (NOT hr AND c.decided_by_user_id = NEW.actor_user_id))) THEN
  RAISE EXCEPTION 'A staff claim''s claimant or approver never locks the run that pays it' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
SQL);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'hr.payroll.approve.organisation', 'guard_name' => 'web']);
        $role = Role::where('name', 'hr_manager')->where('guard_name', 'web')->first();
        if (! $role) {
            Log::warning('HR payroll permission role missing', ['role' => 'hr_manager', 'permission' => $permission->name]);
        } elseif (! $role->permissions()->whereKey($permission->id)->exists()) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {} // Runs and profiles already decided and the additive grant are retained.
};

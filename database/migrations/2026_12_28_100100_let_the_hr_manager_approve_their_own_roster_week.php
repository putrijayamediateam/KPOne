<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Owner, 28 Dec 2026: the HR Manager approves roster weeks, also one they sent, except a week with their own shift, which
 * goes to the Director. Anyone else still never decides a week they sent; PostgreSQL checks the role, so the rule moves
 * from the CHECK (which cannot read roles) into the version trigger. Additive grant; a missing role is logged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE hr_roster_versions DROP CONSTRAINT hr_roster_versions_shape');
        DB::statement(<<<'SQL'
ALTER TABLE hr_roster_versions ADD CONSTRAINT hr_roster_versions_shape CHECK (
 version_number > 0 AND lock_version > 0
 AND status IN ('draft', 'submitted', 'approved', 'superseded', 'discarded')
 AND (status <> 'submitted' OR (submitted_by_user_id IS NOT NULL AND submitted_at IS NOT NULL))
 AND (status NOT IN ('approved', 'superseded') OR (submitted_by_user_id IS NOT NULL AND decided_by_user_id IS NOT NULL AND decided_at IS NOT NULL))
 AND (status <> 'superseded' OR superseded_at IS NOT NULL)
 AND (return_reason IS NULL OR return_reason IN ('needs_changes', 'wrong_staff', 'wrong_times', 'other'))
)
SQL);
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_roster_version() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE v_decider bigint;
BEGIN
 IF TG_OP = 'TRUNCATE' OR TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Roster versions are never deleted' USING ERRCODE = 'P0001'; END IF;
 IF TG_OP = 'UPDATE' THEN
  IF NEW.id <> OLD.id OR NEW.public_id <> OLD.public_id OR NEW.organisation_id <> OLD.organisation_id OR NEW.branch_id <> OLD.branch_id
     OR NEW.roster_week_id <> OLD.roster_week_id OR NEW.version_number <> OLD.version_number OR NEW.created_by_user_id <> OLD.created_by_user_id
     OR NEW.based_on_version_id IS DISTINCT FROM OLD.based_on_version_id THEN
   RAISE EXCEPTION 'Roster version identity is immutable' USING ERRCODE = 'P0001';
  END IF;
  IF OLD.status IN ('superseded', 'discarded') THEN RAISE EXCEPTION 'A replaced or discarded roster version never changes' USING ERRCODE = 'P0001'; END IF;
  IF OLD.status = 'approved' AND (NEW.status <> 'superseded' OR NEW.submitted_by_user_id IS DISTINCT FROM OLD.submitted_by_user_id
     OR NEW.decided_by_user_id IS DISTINCT FROM OLD.decided_by_user_id OR NEW.decided_at IS DISTINCT FROM OLD.decided_at) THEN
   RAISE EXCEPTION 'An approved roster version can only be replaced' USING ERRCODE = 'P0001';
  END IF;
  IF OLD.status = 'submitted' AND NEW.status IN ('draft', 'approved') THEN
   IF NEW.status = 'approved' AND NEW.submitted_by_user_id IS DISTINCT FROM OLD.submitted_by_user_id THEN
    RAISE EXCEPTION 'An approval keeps the person who sent the roster week' USING ERRCODE = '23514';
   END IF;
   v_decider := CASE WHEN NEW.status = 'draft' THEN NEW.returned_by_user_id ELSE NEW.decided_by_user_id END;
   -- Two-person rule: only the HR Manager decides a week they sent, and never one with their own shift.
   IF v_decider IS NULL OR (v_decider = OLD.submitted_by_user_id AND (
       NOT EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id WHERE mr.model_type = 'App\Models\User' AND mr.model_id = v_decider AND r.name = 'hr_manager')
       OR EXISTS (SELECT 1 FROM hr_roster_shifts s WHERE s.roster_version_id = OLD.id AND s.staff_user_id = v_decider))) THEN
    RAISE EXCEPTION 'The person who sent a roster week cannot decide it' USING ERRCODE = '23514';
   END IF;
  END IF;
  IF NOT ((OLD.status = 'draft' AND NEW.status IN ('draft', 'submitted', 'discarded'))
       OR (OLD.status = 'submitted' AND NEW.status IN ('draft', 'approved'))
       OR (OLD.status = 'approved' AND NEW.status = 'superseded')) THEN
   RAISE EXCEPTION 'Invalid roster version transition' USING ERRCODE = '23514';
  END IF;
 END IF;
 RETURN NEW;
END $$;
SQL);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'hr.roster.approve.organisation', 'guard_name' => 'web']);
        $role = Role::where('name', 'hr_manager')->where('guard_name', 'web')->first();
        if (! $role) {
            Log::warning('HR roster permission role missing', ['role' => 'hr_manager', 'permission' => $permission->name]);
        } elseif (! $role->permissions()->whereKey($permission->id)->exists()) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {} // Roster evidence and additive grants are retained.
};

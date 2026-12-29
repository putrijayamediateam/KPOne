<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Owner, 28 Dec 2026: the HR Manager records that a staff claim was paid, also one they approved, but never their own.
 * Everyone else still never pays a claim they approved. Both guards are those of 2026_11_10_002000 with that one
 * exception. Additive grant; a missing role is logged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_staff_claim_payment() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE c RECORD; p RECORD;
BEGIN
 -- The claim row lock serialises payments in the database itself, so the live-payment check below sees committed rows
 -- even for writes that bypass the service (Suresh, HR-6 S1).
 SELECT status, claimant_user_id, decided_by_user_id, organisation_id INTO c FROM hr_staff_claims WHERE id = NEW.claim_id FOR UPDATE;
 IF NEW.recorded_by_user_id = c.claimant_user_id OR (NEW.recorded_by_user_id = c.decided_by_user_id AND NOT EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
    WHERE mr.model_type = 'App\Models\User' AND mr.model_id = NEW.recorded_by_user_id AND r.name = 'hr_manager')) THEN
  RAISE EXCEPTION 'The payer is never the claimant or the approver' USING ERRCODE = '23514';
 END IF;
 IF NEW.kind = 'payment' THEN
  IF c.status <> 'approved' THEN RAISE EXCEPTION 'Only an approved claim is paid' USING ERRCODE = '23514'; END IF;
  IF EXISTS (SELECT 1 FROM hr_staff_claim_payments x WHERE x.claim_id = NEW.claim_id AND x.kind = 'payment'
    AND NOT EXISTS (SELECT 1 FROM hr_staff_claim_payments r WHERE r.reverses_payment_id = x.id)) THEN
   RAISE EXCEPTION 'A staff claim has one live payment' USING ERRCODE = '23514';
  END IF;
 ELSE
  SELECT claim_id, kind INTO p FROM hr_staff_claim_payments WHERE id = NEW.reverses_payment_id;
  IF p.claim_id IS DISTINCT FROM NEW.claim_id OR p.kind <> 'payment' THEN
   RAISE EXCEPTION 'A reversal points to a payment of the same claim' USING ERRCODE = '23514';
  END IF;
  IF c.status <> 'paid' THEN RAISE EXCEPTION 'Only a paid claim has its payment reversed' USING ERRCODE = '23514'; END IF;
 END IF;
 RETURN NEW;
END $$;

CREATE OR REPLACE FUNCTION guard_hr_staff_claim_action() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE c RECORD;
BEGIN
 SELECT claimant_user_id, decided_by_user_id INTO c FROM hr_staff_claims WHERE id = NEW.claim_id;
 IF NEW.action IN ('approved', 'rejected') AND NEW.actor_user_id = c.claimant_user_id THEN
  RAISE EXCEPTION 'Nobody decides their own staff claim' USING ERRCODE = '23514';
 END IF;
 IF NEW.action IN ('paid', 'payment_reversed') AND (NEW.actor_user_id = c.claimant_user_id OR (NEW.actor_user_id = c.decided_by_user_id AND NOT EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
    WHERE mr.model_type = 'App\Models\User' AND mr.model_id = NEW.actor_user_id AND r.name = 'hr_manager'))) THEN
  RAISE EXCEPTION 'The payer is never the claimant or the approver' USING ERRCODE = '23514';
 END IF;
 IF NEW.action IN ('sent', 'withdrawn') AND NEW.actor_user_id <> c.claimant_user_id THEN
  RAISE EXCEPTION 'Only the claimant sends or withdraws a staff claim' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
SQL);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'hr.claims.pay.organisation', 'guard_name' => 'web']);
        $role = Role::where('name', 'hr_manager')->where('guard_name', 'web')->first();
        if (! $role) {
            Log::warning('HR claims permission role missing', ['role' => 'hr_manager', 'permission' => $permission->name]);
        } elseif (! $role->permissions()->whereKey($permission->id)->exists()) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {} // Payments already recorded and the additive grant are retained.
};

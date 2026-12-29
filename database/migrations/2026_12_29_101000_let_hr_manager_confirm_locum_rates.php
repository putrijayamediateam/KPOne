<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Owner, 28 Dec 2026: the HR Manager confirms a locum's rate, also one they entered. Everyone else still needs a second
 * person. Confirming a rate leaves the finance permission, which keeps recording payments. A CHECK cannot read roles, so
 * the rule moves into the trigger of 2026_12_28_100200; the rest of the CHECK is that of 2026_11_10_007500. Additive
 * grants; a missing role is logged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE hr_locum_pay_rates DROP CONSTRAINT hr_locum_pay_rates_shape');
        DB::statement(<<<'SQL'
ALTER TABLE hr_locum_pay_rates ADD CONSTRAINT hr_locum_pay_rates_shape CHECK (
 kind IN ('hour', 'session') AND status IN ('waiting', 'confirmed', 'rejected', 'withdrawn') AND lock_version >= 1
 AND length(amount_encrypted) > 0
 AND ((status IN ('confirmed', 'rejected')) = (decided_at IS NOT NULL AND decided_by_user_id IS NOT NULL))
 AND ((status = 'rejected') = (reject_reason IS NOT NULL))
 AND (reject_reason IS NULL OR reject_reason IN ('wrong_amount', 'wrong_kind', 'wrong_date', 'not_agreed', 'other'))
)
SQL);
        DB::statement('CREATE TRIGGER hr_locum_pay_rates_self_decision BEFORE INSERT OR UPDATE OF decided_by_user_id ON hr_locum_pay_rates FOR EACH ROW WHEN (NEW.decided_by_user_id IS NOT NULL) EXECUTE FUNCTION guard_hr_self_decision()');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'hr.locum_pay.rates.decide.organisation', 'guard_name' => 'web']);
        foreach (['hr_manager', 'finance_officer', 'director'] as $name) {
            $role = Role::where('name', $name)->where('guard_name', 'web')->first();
            if (! $role) {
                Log::warning('Locum rate permission role missing', ['role' => $name, 'permission' => $permission->name]);
            } elseif (! $role->permissions()->whereKey($permission->id)->exists()) {
                $role->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {} // Rates already confirmed and the additive grants are retained.
};

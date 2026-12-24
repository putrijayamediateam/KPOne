<?php

// Rebuild page 7: the exact grant the owner asked for on 22 December 2026 ("nak"): the CA (and the Medical Assistant,
// who holds every CA permission) sees the patient's Record history, as the prototype shows.
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const HOLDERS = ['ca', 'medical_assistant'];

    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'patients.history.view.organisation', 'guard_name' => 'web']);
        foreach (self::HOLDERS as $holder) {
            Role::query()->where('name', $holder)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally preserve the owner-approved additive permission grant on rollback.
        // Any future revocation requires a separately reviewed forward migration.
    }
};

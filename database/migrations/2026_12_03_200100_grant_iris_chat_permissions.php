<?php

use App\Domain\Agents\AgentPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Iris (owner approval 2026-12-03, docs/agents/AI-CHATBOX-DESIGN.md section 0.6): ai_chat.use.own for every staff role except the TV
 * account and the locum, ai_chat.sql.organisation for Director and Finance Officer, the wider ai_chat.history.view.organisation, and
 * the branch and metadata-only history permissions. Additive only: creates a missing permission, gives only a missing grant, logs and
 * skips a missing role, never revokes. Any grant to `ca` also goes to `medical_assistant` (team rule). None is people or access authority.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([AgentPermissions::CHAT_USE_OWN, AgentPermissions::CHAT_SQL, AgentPermissions::CHAT_HISTORY, AgentPermissions::CHAT_HISTORY_BRANCH, AgentPermissions::CHAT_HISTORY_METADATA] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $holders = AgentPermissions::grants()[$name];
            if (in_array('ca', $holders, true)) {
                $holders[] = 'medical_assistant';
            }
            foreach (array_unique($holders) as $holder) {
                $role = Role::query()->where('name', $holder)->where('guard_name', 'web')->first();
                if (! $role) {
                    Log::warning('Iris permission grant skipped missing role', ['role' => $holder, 'permission' => $name]);

                    continue;
                }
                if (! $role->permissions()->whereKey($permission->id)->exists()) {
                    $role->givePermissionTo($permission);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};

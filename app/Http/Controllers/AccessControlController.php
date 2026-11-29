<?php

namespace App\Http\Controllers;

use App\Domain\Access\PermissionCatalogue;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AccessControlController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Counts only, never names: active accounts of this organisation that hold each role.
        $peopleByRole = DB::table('model_has_roles')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where('users.organisation_id', $request->user()->organisation_id)
            ->where('users.is_active', true)
            ->selectRaw('model_has_roles.role_id as role_id, count(distinct users.id) as total')
            ->groupBy('model_has_roles.role_id')
            ->pluck('total', 'role_id');

        return Inertia::render('AccessControl/Index', [
            'roles' => Role::query()->with('permissions:id,name')->orderBy('name')->get()->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values(),
            ]),
            // Role id => number of active accounts holding it (counts only, never names).
            'peopleByRole' => Role::query()->pluck('id')->mapWithKeys(fn ($id) => [$id => (int) ($peopleByRole[$id] ?? 0)]),
            'permissions' => Permission::query()->orderBy('name')->pluck('name'),
            // The declared set the staff-authority rules compare (who may manage whom).
            'authorityPermissions' => PermissionCatalogue::AUTHORITY_OVER_PEOPLE_AND_ACCESS,
        ]);
    }
}

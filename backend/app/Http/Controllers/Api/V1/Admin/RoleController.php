<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Roles & permissions (roles.manage). Built-in marketplace roles and super_admin are protected. */
class RoleController extends Controller
{
    private const PROTECTED = ['super_admin', 'tenant', 'owner', 'pg_owner', 'agent'];

    public function index(): JsonResponse
    {
        // Count via the pivot directly: Role::users() resolves the user model from the *current* guard,
        // which is "sanctum" on API requests and has no provider.
        $counts = \Illuminate\Support\Facades\DB::table('model_has_roles')->where('model_type', (new \App\Models\User)->getMorphClass())
            ->groupBy('role_id')->selectRaw('role_id, COUNT(*) n')->pluck('n', 'role_id');

        return response()->json(['data' => Role::with('permissions:id,name')->orderBy('id')->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'users' => (int) ($counts[$r->id] ?? 0), 'protected' => in_array($r->name, self::PROTECTED, true),
                'permissions' => $r->permissions->pluck('name')]),
            'meta' => ['all_permissions' => Permission::orderBy('name')->pluck('name')]]);
    }

    /** POST /admin/roles — create a custom staff role, e.g. "moderator". */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'alpha_dash', 'max:40', 'unique:roles,name'],
            'permissions' => ['required', 'array', 'min:1'], 'permissions.*' => [Rule::in(RolesAndPermissionsSeeder::PERMISSIONS)]]);
        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions(array_unique([...$data['permissions'], 'dashboard.view']));
        AuditLogger::log('role.created', $role, null, $data);

        return response()->json(['data' => ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')]], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        abort_if(in_array($role->name, self::PROTECTED, true), 422, 'This role is protected.');
        $data = $request->validate(['permissions' => ['required', 'array'], 'permissions.*' => [Rule::in(RolesAndPermissionsSeeder::PERMISSIONS)]]);
        $before = $role->permissions->pluck('name')->all();
        $role->syncPermissions(array_unique([...$data['permissions'], 'dashboard.view']));
        AuditLogger::log('role.permissions_changed', $role, ['permissions' => $before], ['permissions' => $data['permissions']]);

        return response()->json(['data' => ['name' => $role->name, 'permissions' => $role->fresh()->permissions->pluck('name')]]);
    }
}

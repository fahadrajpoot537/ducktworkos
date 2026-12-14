<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\PermissionCache;
use App\Support\Authorization\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

final class RoleController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Role::class);
        $company = $this->company();

        $roles = Role::query()
            ->where('company_id', $company->id)
            ->with('permissions:id,name')
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn (Role $role): array => [
                'name' => $role->name,
                'locked' => in_array($role->name, RoleName::values(), true),
                'permissions' => $role->permissions->pluck('name')->values(),
            ]);

        return Inertia::render('App/Roles/Index', [
            'roles' => $roles,
            'catalog' => PermissionRegistry::grouped(),
            'labels' => collect(PermissionRegistry::all())->mapWithKeys(fn (string $permission): array => [$permission => PermissionRegistry::label($permission)])->all(),
            'group_titles' => PermissionRegistry::groupTitles(),
        ]);
    }

    public function store(Request $request, PermissionCache $cache, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('viewAny', Role::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9\-]+$/'],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);

        if (in_array($data['name'], RoleName::values(), true)) {
            return back()->withErrors(['name' => 'That role name is reserved.']);
        }

        $company = $this->company();
        $role = Role::create([
            'name' => $data['name'],
            'guard_name' => 'web',
            'company_id' => $company->id,
        ]);
        $role->syncPermissions($this->allowed($data['permissions'] ?? []));
        $cache->bump((int) $company->id);

        if ($role instanceof Model) {
            $audit->log('roles.created', 'Created a role.', $role, ['name' => $role->name]);
        }

        return back()->with('success', 'Role created.');
    }

    public function update(Request $request, Role $role, PermissionCache $cache, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $role);
        $data = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);

        $permissions = $role->name === RoleName::Admin->value
            ? PermissionRegistry::all()
            : $this->allowed($data['permissions'] ?? []);

        $role->syncPermissions($permissions);
        $companyId = $role->getAttribute('company_id');

        if (is_numeric($companyId)) {
            $cache->bump((int) $companyId);
        }

        $audit->log('roles.updated', 'Updated role permissions.', $role);

        return back()->with('success', 'Role updated.');
    }

    /**
     * @param  array<int, mixed>  $requested
     * @return list<string>
     */
    private function allowed(array $requested): array
    {
        return array_values(array_intersect(PermissionRegistry::all(), array_map('strval', $requested)));
    }

    private function company(): Company
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);
        $company = $user->company()->first();
        abort_if($company === null, 404);

        return $company;
    }
}

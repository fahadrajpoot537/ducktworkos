<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCompanyRoleRequest;
use App\Http\Requests\Admin\UpdateCompanyRoleRequest;
use App\Models\Company;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\PermissionCache;
use App\Support\Authorization\PermissionRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

final class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Role::class);

        $search = $request->string('search')->trim()->toString();
        $companies = Company::query()
            ->select(['id', 'ulid', 'name', 'status'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%');
            })
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn (Company $company): array => $this->presentCompany($company))
            ->values()
            ->all();

        $selected = null;
        $roles = [];
        $companyUlid = $request->string('company')->toString();

        if ($companyUlid !== '') {
            $company = Company::query()->where('ulid', $companyUlid)->first();
            abort_if(! $company instanceof Company, 404);
            $selected = $this->presentCompany($company);
            $roles = $this->rolesFor($company);
        }

        return Inertia::render('Admin/Roles/Index', [
            'companies' => $companies,
            'selected' => $selected,
            'roles' => $roles,
            'catalog' => PermissionRegistry::grouped(),
            'labels' => collect(PermissionRegistry::all())->mapWithKeys(fn (string $permission): array => [$permission => PermissionRegistry::label($permission)])->all(),
            'group_titles' => PermissionRegistry::groupTitles(),
            'filters' => ['search' => $search],
        ]);
    }

    public function store(StoreCompanyRoleRequest $request, Company $company, PermissionCache $cache, AuditLogger $audit): RedirectResponse
    {
        $name = $request->string('name')->toString();

        if (in_array($name, RoleName::values(), true)) {
            return back()->withErrors(['name' => 'That role name is reserved.']);
        }

        $companyId = (int) $company->getKey();
        setPermissionsTeamId($companyId);

        $taken = Role::query()->where('company_id', $companyId)->where('name', $name)->exists();

        if ($taken) {
            return back()->withErrors(['name' => 'That role already exists for this company.']);
        }

        $role = Role::query()->create([
            'name' => $name,
            'guard_name' => 'web',
            'company_id' => $companyId,
        ]);
        $role->syncPermissions($this->allowed($request->input('permissions')));
        $cache->bump($companyId);
        $audit->log('roles.created', 'Created a role.', $role, [
            'name' => $role->name,
            'company' => $company->ulid,
        ]);

        return to_route('admin.roles.index', ['company' => $company->ulid])->with('success', 'Role created.');
    }

    public function update(UpdateCompanyRoleRequest $request, Company $company, string $roleName, PermissionCache $cache, AuditLogger $audit): RedirectResponse
    {
        $role = $this->findRole($company, $roleName);
        $this->authorize('update', $role);

        $companyId = (int) $company->getKey();
        setPermissionsTeamId($companyId);
        $permissions = $role->name === RoleName::Admin->value
            ? PermissionRegistry::all()
            : $this->allowed($request->input('permissions'));

        $role->syncPermissions($permissions);
        $cache->bump($companyId);
        $audit->log('roles.updated', 'Updated role permissions.', $role, [
            'company' => $company->ulid,
        ]);

        return to_route('admin.roles.index', ['company' => $company->ulid])->with('success', 'Role updated.');
    }

    /**
     * @return array{ulid: string, name: string, status: string}
     */
    private function presentCompany(Company $company): array
    {
        return [
            'ulid' => $company->ulid,
            'name' => $company->name,
            'status' => $company->status->value,
        ];
    }

    /**
     * @return list<array{name: string, locked: bool, permissions: list<string>}>
     */
    private function rolesFor(Company $company): array
    {
        $roles = [];
        $records = Role::query()
            ->where('company_id', $company->getKey())
            ->with('permissions:id,name')
            ->orderBy('name')
            ->limit(100)
            ->get();

        foreach ($records as $role) {
            $permissions = [];

            foreach ($role->permissions as $permission) {
                $permissions[] = (string) $permission->getAttribute('name');
            }

            $roles[] = [
                'name' => (string) $role->name,
                'locked' => in_array($role->name, RoleName::values(), true),
                'permissions' => $permissions,
            ];
        }

        return $roles;
    }

    private function findRole(Company $company, string $name): Role
    {
        $role = Role::query()
            ->where('company_id', $company->getKey())
            ->where('name', $name)
            ->where('guard_name', 'web')
            ->first();

        abort_if(! $role instanceof Role, 404);

        return $role;
    }

    /**
     * @return list<string>
     */
    private function allowed(mixed $requested): array
    {
        if (! is_array($requested)) {
            return [];
        }

        $names = array_map(
            static fn (mixed $permission): string => is_scalar($permission) ? (string) $permission : '',
            $requested,
        );

        return array_values(array_intersect(PermissionRegistry::all(), $names));
    }
}

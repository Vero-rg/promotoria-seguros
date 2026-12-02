<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administración de roles y permisos del sistema.
 *
 * Las rutas protegidas usan el middleware `permission:`; aquí se aplican
 * además las reglas de negocio (Super Admin protegido, permisos del sistema).
 */
class RolePermissionController extends Controller
{
    public function index(Request $request): Response
    {
        $roles = Role::query()
            ->withCount(['users', 'permissions'])
            ->with([
                'permissions:id,slug',
                'users' => fn ($query) => $query
                    ->with(['promoter:id,name,is_active', 'agent:id,name,is_active'])
                    ->orderBy('name'),
            ])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->each(function (Role $role) {
                $assigned = $role->users
                    ->map(fn (User $user) => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'is_active' => $user->isAccountActive(),
                        'member_type' => match (true) {
                            $user->promoter_id !== null => 'promotor',
                            $user->agent_id !== null => 'agente',
                            default => 'sistema',
                        },
                    ])
                    ->values();

                // Se envían los usuarios asignados para que la vista pueda
                // mostrar quiénes impiden eliminar el rol y reasignarlos.
                $role->setAttribute('assigned_users', $assigned);
                $role->setAttribute('active_users_count', $assigned->where('is_active', true)->count());
                $role->setAttribute('inactive_users_count', $assigned->where('is_active', false)->count());

                $role->unsetRelation('users');
            });

        $permissions = Permission::query()
            ->withCount('roles')
            ->orderBy('module')
            ->orderBy('name')
            ->get();

        return Inertia::render('Security/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
            'modules' => $permissions->pluck('module')->unique()->values(),
            'stats' => [
                'roles' => $roles->count(),
                'permissions' => $permissions->count(),
                'users_with_access' => User::query()->whereNotNull('role_id')->count(),
            ],
            'can_create_permission' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $validated = $this->validateRole($request);

        $role = Role::create([
            'name' => $validated['name'],
            // El identificador se deriva del nombre: el usuario no lo escribe.
            'slug' => $validated['slug'] ?? $this->generateRoleSlug($validated['name']),
            'description' => $validated['description'] ?? null,
            'data_scope' => $validated['data_scope'],
            'is_system' => false,
        ]);

        $role->permissions()->sync($request->input('permissions', []));

        return back()->with('success', 'Rol creado correctamente.');
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $validated = $this->validateRole($request, $role);

        if ($role->isSuperAdmin()) {
            // El rol de sistema conserva su slug y su alcance total
            $validated['slug'] = $role->slug;
            $validated['data_scope'] = Role::SCOPE_ALL;
        }

        $role->update([
            'name' => $validated['name'],
            // Sin identificador explícito se conserva el actual: renombrar el
            // rol no altera su clave técnica (rutas, filtros y pruebas).
            'slug' => $validated['slug'] ?? $role->slug,
            'description' => $validated['description'] ?? null,
            'data_scope' => $validated['data_scope'],
        ]);

        if (! $role->isSuperAdmin() && $request->has('permissions')) {
            $role->permissions()->sync($request->input('permissions', []));
        }

        return back()->with('success', 'Rol actualizado correctamente.');
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse
    {
        if ($role->is_system || $role->isSuperAdmin()) {
            return back()->with('error', 'El rol '.$role->name.' está protegido y no se puede eliminar.');
        }

        $assigned = $role->users()
            ->with(['promoter:id,name,is_active', 'agent:id,name,is_active'])
            ->get();

        $activeUsers = $assigned->filter(fn (User $user) => $user->isAccountActive());
        $inactiveUsers = $assigned->reject(fn (User $user) => $user->isAccountActive());

        if ($activeUsers->isNotEmpty()) {
            $validated = $request->validate([
                'reassign_role_id' => ['nullable', 'integer', 'exists:roles,id'],
            ], [
                'reassign_role_id.exists' => 'El rol seleccionado para reasignar no existe.',
            ]);

            $targetId = $validated['reassign_role_id'] ?? null;

            if (! $targetId) {
                $names = $activeUsers->pluck('name')->take(5)->implode(', ');
                $remaining = $activeUsers->count() - min($activeUsers->count(), 5);
                $names .= $remaining > 0 ? " y {$remaining} más" : '';

                return back()->with('error', "No puedes eliminar «{$role->name}»: {$activeUsers->count()} usuario(s) activo(s) lo tienen asignado ({$names}). Reasígnalos a otro rol para continuar.");
            }

            if ((int) $targetId === (int) $role->id) {
                return back()->with('error', 'Selecciona un rol distinto al que deseas eliminar.');
            }

            $targetRole = Role::query()->findOrFail($targetId);

            if ($targetRole->isSuperAdmin() && ! $request->user()?->isSuperAdmin()) {
                return back()->with('error', 'Solo un Super Admin puede asignar el rol Super Admin.');
            }

            User::query()
                ->whereIn('id', $activeUsers->modelKeys())
                ->update(['role_id' => $targetRole->id]);
        }

        // Las cuentas inactivas quedan sin rol: se les pedirá uno al reactivarlas.
        if ($inactiveUsers->isNotEmpty()) {
            User::query()
                ->whereIn('id', $inactiveUsers->modelKeys())
                ->update(['role_id' => null]);
        }

        $role->delete();

        $message = 'Rol eliminado correctamente.';

        if ($inactiveUsers->isNotEmpty()) {
            $message .= " {$inactiveUsers->count()} cuenta(s) inactiva(s) quedaron sin rol; asigna uno si se reactivan.";
        }

        return back()->with('success', $message);
    }

    public function syncPermissions(Request $request, Role $role): RedirectResponse
    {
        if ($role->isSuperAdmin()) {
            return back()->with('error', 'El Super Admin siempre tiene todos los permisos.');
        }

        $validated = $request->validate([
            'permissions' => 'present|array',
            'permissions.*' => 'integer|exists:permissions,id',
        ], [
            'permissions.present' => 'Debes enviar la lista de permisos.',
            'permissions.*.exists' => 'Uno de los permisos seleccionados no existe.',
        ]);

        $role->permissions()->sync($validated['permissions']);

        return back()->with('success', 'Permisos de «'.$role->name.'» actualizados correctamente.');
    }

    public function storePermission(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()->isSuperAdmin(),
            403,
            'Solo el Super Admin puede crear permisos nuevos.',
        );

        $validated = $this->validatePermission($request);

        $permission = Permission::create([
            'name' => $validated['name'],
            // El identificador `modulo.accion` se arma solo con el nombre y el módulo.
            'slug' => $validated['slug'] ?? $this->generatePermissionSlug($validated['name'], $validated['module']),
            'module' => $validated['module'],
            'description' => $validated['description'] ?? null,
            'is_system' => false,
        ]);

        // El Super Admin recibe automáticamente los permisos nuevos
        Role::query()
            ->where('slug', config('rbac.super_admin_slug'))
            ->first()
            ?->permissions()
            ->syncWithoutDetaching([$permission->id]);

        return back()->with('success', 'Permiso creado correctamente.');
    }

    public function updatePermission(Request $request, Permission $permission): RedirectResponse
    {
        $validated = $this->validatePermission($request, $permission);

        // Los permisos de sistema protegen rutas: su slug no se modifica
        if ($permission->is_system) {
            $validated['slug'] = $permission->slug;
        }

        $permission->update([
            'name' => $validated['name'],
            // El identificador no se toca al editar: los roles ya lo tienen concedido.
            'slug' => $validated['slug'] ?? $permission->slug,
            'module' => $validated['module'],
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', 'Permiso actualizado correctamente.');
    }

    public function destroyPermission(Permission $permission): RedirectResponse
    {
        if ($permission->is_system) {
            return back()->with('error', 'Los permisos del sistema no se pueden eliminar.');
        }

        $permission->delete();

        return back()->with('success', 'Permiso eliminado correctamente.');
    }

    /**
     * Valida los datos del rol.
     *
     * El `slug` es opcional: cuando no llega se genera a partir del nombre.
     *
     * @return array{name: string, slug?: string, description: ?string, data_scope: string}
     */
    private function validateRole(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'slug' => [
                'nullable', 'string', 'max:100', 'alpha_dash',
                Rule::unique('roles', 'slug')->ignore($role?->id),
            ],
            'description' => 'nullable|string|max:255',
            'data_scope' => ['required', Rule::in([Role::SCOPE_ALL, Role::SCOPE_TEAM, Role::SCOPE_OWN])],
            'permissions' => 'nullable|array',
            'permissions.*' => 'integer|exists:permissions,id',
        ], [
            'name.required' => 'El nombre del rol es obligatorio.',
            'slug.unique' => 'Ya existe un rol con ese identificador.',
            'slug.alpha_dash' => 'El identificador solo admite letras, números, guiones y guiones bajos.',
            'data_scope.required' => 'Selecciona el alcance de datos del rol.',
            'data_scope.in' => 'El alcance de datos seleccionado no es válido.',
            'permissions.*.exists' => 'Uno de los permisos seleccionados no existe.',
        ]);
    }

    /**
     * Valida los datos del permiso.
     *
     * El `slug` es opcional: cuando no llega se genera como `modulo.accion`.
     *
     * @return array{name: string, slug?: string, module: string, description: ?string}
     */
    private function validatePermission(Request $request, ?Permission $permission = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'slug' => [
                'nullable', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9_-]*(\.[a-z0-9_-]+)+$/',
                Rule::unique('permissions', 'slug')->ignore($permission?->id),
            ],
            'module' => 'required|string|max:50',
            'description' => 'nullable|string|max:255',
        ], [
            'name.required' => 'El nombre del permiso es obligatorio.',
            'slug.unique' => 'Ya existe un permiso con ese identificador.',
            'slug.regex' => 'Usa el formato modulo.accion, por ejemplo reportes.view.',
            'module.required' => 'Indica el módulo al que pertenece el permiso.',
        ]);
    }

    /**
     * Construye un identificador único para el rol a partir de su nombre.
     *
     * "Coordinador de zona" → `coordinador-de-zona`; si ya existe, agrega
     * sufijos `-2`, `-3`, etc. Así el usuario nunca escribe el identificador.
     */
    private function generateRoleSlug(string $name, ?Role $ignored = null): string
    {
        $base = Str::slug($name) ?: 'rol';
        $slug = $base;
        $suffix = 2;

        while (
            Role::query()
                ->where('slug', $slug)
                ->when($ignored, fn ($query) => $query->where('id', '!=', $ignored->id))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /**
     * Construye un identificador único `modulo.accion` para el permiso.
     *
     * "Ver reportes" en el módulo "reportes" → `reportes.ver_reportes`.
     */
    private function generatePermissionSlug(string $name, string $module, ?Permission $ignored = null): string
    {
        $moduleKey = Str::slug($module) ?: 'general';
        $actionKey = Str::slug($name, '_') ?: 'ver';
        $slug = $moduleKey.'.'.$actionKey;
        $suffix = 2;

        while (
            Permission::query()
                ->where('slug', $slug)
                ->when($ignored, fn ($query) => $query->where('id', '!=', $ignored->id))
                ->exists()
        ) {
            $slug = $moduleKey.'.'.$actionKey.'_'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}

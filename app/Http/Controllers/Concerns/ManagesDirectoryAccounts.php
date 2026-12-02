<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestión de cuentas de acceso al sistema desde el directorio.
 *
 * Los promotores y agentes pueden tener un usuario vinculado (users.promoter_id
 * o users.agent_id). La cuenta nace con una contraseña temporal que debe
 * cambiarse en el primer inicio de sesión.
 */
trait ManagesDirectoryAccounts
{
    /**
     * Roles que el usuario autenticado puede asignar.
     *
     * @return Collection<int, Role>
     */
    protected function assignableRoles(?User $actor): Collection
    {
        return Role::query()
            ->when(
                ! $actor?->isSuperAdmin(),
                fn ($query) => $query->where('slug', '!=', config('rbac.super_admin_slug')),
            )
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'data_scope']);
    }

    /**
     * Reglas de validación para la sección «Acceso al sistema».
     *
     * @return array<string, mixed>
     */
    protected function accessRules(Request $request, ?User $account = null): array
    {
        $accessEnabled = fn () => $request->boolean('system_access');

        return [
            'system_access' => 'boolean',
            'reset_password' => 'boolean',
            'email' => [
                'nullable', 'email', 'max:255',
                Rule::requiredIf($accessEnabled),
                Rule::unique('users', 'email')->ignore($account?->id),
            ],
            'role_id' => [
                'nullable', 'integer', 'exists:roles,id',
                Rule::requiredIf($accessEnabled),
                function (string $attribute, mixed $value, Closure $fail) use ($request) {
                    if (! $value || $request->user()?->isSuperAdmin()) {
                        return;
                    }

                    $isSuperAdminRole = Role::query()
                        ->whereKey($value)
                        ->where('slug', config('rbac.super_admin_slug'))
                        ->exists();

                    if ($isSuperAdminRole) {
                        $fail('Solo un Super Admin puede asignar el rol Super Admin.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function accessMessages(): array
    {
        return [
            'email.required' => 'El correo es obligatorio para crear el acceso al sistema.',
            'email.email' => 'El correo no tiene un formato válido.',
            'email.unique' => 'Ese correo ya tiene una cuenta de acceso.',
            'role_id.required' => 'Selecciona un rol para el acceso al sistema.',
            'role_id.exists' => 'El rol seleccionado no existe.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function accessAttributes(): array
    {
        return [
            'email' => 'correo de acceso',
            'role_id' => 'rol',
            'system_access' => 'acceso al sistema',
        ];
    }

    /**
     * Impide que un usuario sin el permiso cree cuentas de acceso.
     */
    protected function ensureCanManageAccess(Request $request): void
    {
        if ($request->boolean('system_access')) {
            abort_unless(
                $request->user()?->hasPermission('directorio.access'),
                403,
                'No tienes permiso para gestionar accesos al sistema.',
            );
        }
    }

    /**
     * Un registro inactivo cuyo rol fue eliminado solo puede reactivarse
     * cuando se le asigna un rol a su cuenta de acceso.
     *
     * Mientras esté inactivo no se le exige rol: al volver a activarlo es
     * cuando debe elegirse uno para que pueda operar sin errores.
     *
     * @param  array<string, mixed>  $data
     */
    protected function ensureRoleOnReactivation(Model $member, array $data): void
    {
        $activating = filter_var($data['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && ! $member->is_active;

        if (! $activating) {
            return;
        }

        // Si el acceso se está retirando, la cuenta se elimina y no requiere rol.
        if (array_key_exists('system_access', $data)
            && ! filter_var($data['system_access'], FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $account = $member->user;

        if (! $account) {
            return;
        }

        $roleId = $data['role_id'] ?? $account->role_id;

        if (! $roleId) {
            throw ValidationException::withMessages([
                'role_id' => 'Esta cuenta estaba inactiva y su rol fue eliminado. Asigna un rol para poder reactivarla.',
            ]);
        }
    }

    /**
     * Crea, actualiza o elimina la cuenta vinculada al registro del directorio.
     *
     * @param  array<string, mixed>  $data
     */
    protected function syncDirectoryAccount(Model $member, array $data, string $linkColumn): void
    {
        $user = $member->user;

        if (! filter_var($data['system_access'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $user?->delete();

            return;
        }

        $attributes = [
            'name' => $member->name,
            'email' => $data['email'] ?? null,
            'role_id' => $data['role_id'] ?? null,
        ];

        if ($user) {
            if (filter_var($data['reset_password'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $attributes['password'] = config('rbac.default_password');
                $attributes['must_change_password'] = true;
            }

            $user->update($attributes);

            if ((int) $user->{$linkColumn} !== (int) $member->id) {
                $user->forceFill([$linkColumn => $member->id])->save();
            }

            return;
        }

        User::create($attributes + [
            'password' => config('rbac.default_password'),
            'must_change_password' => true,
            'email_verified_at' => now(),
            $linkColumn => $member->id,
        ]);
    }

    /**
     * Detalle del acceso para la vista de información del directorio.
     *
     * @return array{email: string, role: ?string, role_slug: ?string, data_scope: ?string, must_change_password: bool, created_at: ?string}|null
     */
    protected function accessDetail(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        return [
            'email' => $user->email,
            'role' => $user->role?->name,
            'role_slug' => $user->role?->slug,
            'data_scope' => $user->role?->data_scope,
            'must_change_password' => (bool) $user->must_change_password,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    /**
     * Resumen del acceso para las tablas del directorio.
     *
     * @return array{email: string, role: ?string, must_change_password: bool}|null
     */
    protected function accessSummary(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        return [
            'email' => $user->email,
            'role' => $user->role?->name,
            'must_change_password' => (bool) $user->must_change_password,
        ];
    }
}

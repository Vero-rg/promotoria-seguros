<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Catálogo base de roles y permisos del sistema.
 *
 * Es idempotente: puede ejecutarse varias veces sin duplicar registros.
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * Permisos del sistema agrupados por módulo.
     *
     * @var list<array{module: string, slug: string, name: string, description: string}>
     */
    private const PERMISSIONS = [
        ['module' => 'dashboard', 'slug' => 'dashboard.view', 'name' => 'Ver dashboard', 'description' => 'Acceso al panel principal con KPIs, alertas y tendencias.'],

        ['module' => 'directorio', 'slug' => 'directorio.view', 'name' => 'Ver directorio', 'description' => 'Consultar promotores y agentes.'],
        ['module' => 'directorio', 'slug' => 'directorio.create', 'name' => 'Crear registros', 'description' => 'Registrar promotores y agentes.'],
        ['module' => 'directorio', 'slug' => 'directorio.update', 'name' => 'Editar registros', 'description' => 'Modificar promotores y agentes.'],
        ['module' => 'directorio', 'slug' => 'directorio.delete', 'name' => 'Eliminar registros', 'description' => 'Eliminar promotores y agentes del directorio.'],
        ['module' => 'directorio', 'slug' => 'directorio.access', 'name' => 'Gestionar accesos', 'description' => 'Crear cuentas de acceso al sistema desde el directorio.'],

        ['module' => 'polizas', 'slug' => 'polizas.view', 'name' => 'Ver pólizas', 'description' => 'Consultar el listado y detalle de pólizas.'],
        ['module' => 'polizas', 'slug' => 'polizas.create', 'name' => 'Registrar pólizas', 'description' => 'Capturar nuevas pólizas.'],
        ['module' => 'polizas', 'slug' => 'polizas.update', 'name' => 'Editar pólizas', 'description' => 'Modificar pólizas y su estatus.'],
        ['module' => 'polizas', 'slug' => 'polizas.delete', 'name' => 'Eliminar pólizas', 'description' => 'Eliminar pólizas del sistema.'],
        ['module' => 'polizas', 'slug' => 'polizas.import', 'name' => 'Importar pólizas', 'description' => 'Cargar pólizas desde archivo Excel.'],

        ['module' => 'esquemas', 'slug' => 'esquemas.view', 'name' => 'Ver esquemas', 'description' => 'Consultar esquemas de comisiones y bonos.'],
        ['module' => 'esquemas', 'slug' => 'esquemas.create', 'name' => 'Crear esquemas', 'description' => 'Crear esquemas de comisiones y bonos.'],
        ['module' => 'esquemas', 'slug' => 'esquemas.update', 'name' => 'Editar esquemas', 'description' => 'Modificar esquemas y sus versiones.'],
        ['module' => 'esquemas', 'slug' => 'esquemas.delete', 'name' => 'Eliminar esquemas', 'description' => 'Eliminar esquemas de comisiones y bonos.'],

        ['module' => 'seguridad', 'slug' => 'seguridad.view', 'name' => 'Ver roles y permisos', 'description' => 'Acceso al módulo de seguridad.'],
        ['module' => 'seguridad', 'slug' => 'seguridad.roles.create', 'name' => 'Crear roles', 'description' => 'Registrar nuevos roles.'],
        ['module' => 'seguridad', 'slug' => 'seguridad.roles.update', 'name' => 'Editar roles', 'description' => 'Modificar roles y asignar permisos.'],
        ['module' => 'seguridad', 'slug' => 'seguridad.roles.delete', 'name' => 'Eliminar roles', 'description' => 'Eliminar roles que no sean de sistema.'],
        ['module' => 'seguridad', 'slug' => 'seguridad.permisos.create', 'name' => 'Crear permisos', 'description' => 'Solo el Super Admin puede crear permisos nuevos.'],
        ['module' => 'seguridad', 'slug' => 'seguridad.permisos.update', 'name' => 'Editar permisos', 'description' => 'Modificar permisos personalizados.'],
        ['module' => 'seguridad', 'slug' => 'seguridad.permisos.delete', 'name' => 'Eliminar permisos', 'description' => 'Eliminar permisos personalizados.'],
    ];

    /**
     * Roles iniciales y sus permisos.
     *
     * @var list<array{name: string, slug: string, description: string, data_scope: string, is_system?: bool, permissions: list<string>|string}>
     */
    private const ROLES = [
        [
            'name' => 'Super Admin',
            'slug' => 'super-admin',
            'description' => 'Control total del sistema. No se puede eliminar.',
            'data_scope' => Role::SCOPE_ALL,
            'is_system' => true,
            'permissions' => '*',
        ],
        [
            'name' => 'Administrador',
            'slug' => 'administrador',
            'description' => 'Gestiona la operación diaria sin administrar el catálogo de permisos.',
            'data_scope' => Role::SCOPE_ALL,
            'permissions' => [
                'dashboard.view',
                'directorio.view', 'directorio.create', 'directorio.update', 'directorio.delete', 'directorio.access',
                'polizas.view', 'polizas.create', 'polizas.update', 'polizas.delete', 'polizas.import',
                'esquemas.view', 'esquemas.create', 'esquemas.update', 'esquemas.delete',
                'seguridad.view', 'seguridad.roles.create', 'seguridad.roles.update', 'seguridad.roles.delete',
                'seguridad.permisos.update', 'seguridad.permisos.delete',
            ],
        ],
        [
            'name' => 'Promotor',
            'slug' => 'promotor',
            'description' => 'Consulta su equipo y las pólizas de sus agentes.',
            'data_scope' => Role::SCOPE_TEAM,
            'permissions' => ['dashboard.view', 'directorio.view', 'polizas.view', 'esquemas.view'],
        ],
        [
            'name' => 'Agente',
            'slug' => 'agente',
            'description' => 'Consulta únicamente su propia producción.',
            'data_scope' => Role::SCOPE_OWN,
            'permissions' => ['dashboard.view', 'polizas.view'],
        ],
        [
            'name' => 'Consulta',
            'slug' => 'consulta',
            'description' => 'Acceso de solo lectura a toda la información.',
            'data_scope' => Role::SCOPE_ALL,
            'permissions' => ['dashboard.view', 'directorio.view', 'polizas.view', 'esquemas.view'],
        ],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $definition) {
            Permission::updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'module' => $definition['module'],
                    'description' => $definition['description'],
                    'is_system' => true,
                ],
            );
        }

        $allPermissionIds = Permission::pluck('id', 'slug');

        foreach (self::ROLES as $definition) {
            $role = Role::updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'data_scope' => $definition['data_scope'],
                    'is_system' => $definition['is_system'] ?? false,
                ],
            );

            $slugs = $definition['permissions'] === '*'
                ? $allPermissionIds->keys()->all()
                : $definition['permissions'];

            $role->permissions()->sync(
                collect($slugs)->map(fn (string $slug) => $allPermissionIds[$slug] ?? null)->filter()->all()
            );
        }

        // Los usuarios existentes conservan el control total del sistema.
        $superAdmin = Role::where('slug', config('rbac.super_admin_slug'))->first();

        if ($superAdmin) {
            User::whereNull('role_id')->update(['role_id' => $superAdmin->id]);
        }
    }
}

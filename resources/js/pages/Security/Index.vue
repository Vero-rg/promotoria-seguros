<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ElMessage, ElMessageBox } from 'element-plus';
import { Globe, KeyRound, Pencil, Plus, Search, ShieldCheck, Trash2, User, Users } from 'lucide-vue-next';
import { computed, ref, watch, type Component } from 'vue';

interface RolePermissionRef {
    id: number;
    slug: string;
}

interface RoleUser {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    member_type: 'promotor' | 'agente' | 'sistema';
}

interface Role {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    data_scope: 'all' | 'team' | 'own';
    is_system: boolean;
    users_count: number;
    permissions_count: number;
    permissions?: RolePermissionRef[];
    assigned_users?: RoleUser[];
    active_users_count?: number;
    inactive_users_count?: number;
}

interface Permission {
    id: number;
    name: string;
    slug: string;
    module: string;
    description: string | null;
    is_system: boolean;
    roles_count: number;
}

const props = defineProps<{
    roles: Role[];
    permissions: Permission[];
    modules: string[];
    stats: { roles: number; permissions: number; users_with_access: number };
    can_create_permission: boolean;
}>();

const page = usePage<SharedData>();
const currentUser = computed(() => page.props.auth?.user);

const can = (permission: string): boolean =>
    Boolean(currentUser.value?.is_super_admin) || (currentUser.value?.permissions ?? []).includes(permission);

const breadcrumbs = [{ title: 'Seguridad', href: route('seguridad.index') }, { title: 'Roles y permisos' }];

const activeTab = ref('roles');

watch(
    () => page.props.flash?.success,
    (message) => {
        if (message) ElMessage.success(message);
    },
);

watch(
    () => page.props.flash?.error,
    (message) => {
        if (message) ElMessage.error(message);
    },
);

const scopeLabels: Record<string, string> = {
    all: 'Todos los registros',
    team: 'Su equipo',
    own: 'Solo sus registros',
};

interface ScopeOption {
    value: 'all' | 'team' | 'own';
    title: string;
    description: string;
    badge: string;
    icon: Component;
    iconBg: string;
    iconColor: string;
    badgeClass: string;
}

/**
 * Opciones de alcance de datos: se muestran como tarjetas seleccionables en el
 * formulario de rol, cada una con su etiqueta de alcance.
 */
const scopeOptions: ScopeOption[] = [
    {
        value: 'all',
        title: 'Todos los registros',
        description: 'Puede consultar la información de todos los usuarios de la organización.',
        badge: 'Alcance global',
        icon: Globe,
        iconBg: 'bg-blue-50',
        iconColor: 'text-blue-600',
        badgeClass: 'bg-blue-50 text-blue-700 ring-blue-200',
    },
    {
        value: 'team',
        title: 'Su equipo',
        description: 'Puede consultar sus propios registros y los de las personas que están bajo su responsabilidad.',
        badge: 'Alcance del equipo',
        icon: Users,
        iconBg: 'bg-emerald-50',
        iconColor: 'text-emerald-600',
        badgeClass: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    },
    {
        value: 'own',
        title: 'Solo sus registros',
        description: 'Puede consultar únicamente la información que le pertenece o que tiene asignada.',
        badge: 'Alcance personal',
        icon: User,
        iconBg: 'bg-amber-50',
        iconColor: 'text-amber-600',
        badgeClass: 'bg-amber-50 text-amber-700 ring-amber-200',
    },
];

const scopeTag = (scope: string) => (scope === 'all' ? 'success' : scope === 'team' ? 'warning' : 'info');

const scopeDescription = (scope: string) => scopeOptions.find((option) => option.value === scope)?.description ?? '';

// ─── Roles ────────────────────────────────────────────────────────────────
const roleDialog = ref(false);
const roleEditing = ref<Role | null>(null);
const roleForm = useForm({ name: '', description: '', data_scope: 'all' as 'all' | 'team' | 'own' });

const openCreateRole = () => {
    roleEditing.value = null;
    roleForm.reset();
    roleForm.clearErrors();
    roleDialog.value = true;
};

const openEditRole = (role: Role) => {
    roleEditing.value = role;
    roleForm.name = role.name;
    roleForm.description = role.description ?? '';
    roleForm.data_scope = role.data_scope;
    roleForm.clearErrors();
    roleDialog.value = true;
};

const submitRole = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            roleDialog.value = false;
        },
    };

    if (roleEditing.value) {
        roleForm.put(route('seguridad.roles.update', roleEditing.value.id), options);
    } else {
        roleForm.post(route('seguridad.roles.store'), options);
    }
};

const deleteRole = (role: Role) => {
    ElMessageBox.confirm(`¿Eliminar el rol «${role.name}»? Esta acción no se puede deshacer.`, 'Confirmar eliminación', {
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonClass: 'btn-black',
        type: 'warning',
    })
        .then(() => router.delete(route('seguridad.roles.destroy', role.id), { preserveScroll: true }))
        .catch(() => {});
};

// ─── Eliminación de roles con usuarios asignados ──────────────────────────
const deleteRoleDialog = ref(false);
const deletingRole = ref<Role | null>(null);
const reassignForm = useForm({ reassign_role_id: '' as number | '' });

const deletingRoleUsers = computed<RoleUser[]>(() => deletingRole.value?.assigned_users ?? []);
const deletingActiveUsers = computed(() => deletingRoleUsers.value.filter((user) => user.is_active));
const deletingInactiveUsers = computed(() => deletingRoleUsers.value.filter((user) => !user.is_active));

/** Roles a los que se pueden mover las cuentas activas del rol en eliminación. */
const reassignCandidates = computed(() =>
    props.roles.filter((role) => role.id !== deletingRole.value?.id && (currentUser.value?.is_super_admin || role.slug !== 'super-admin')),
);

const openDeleteRole = (role: Role) => {
    // Sin usuarios asignados se elimina con la confirmación simple.
    if ((role.assigned_users ?? []).length === 0) {
        deleteRole(role);

        return;
    }

    deletingRole.value = role;
    reassignForm.reset();
    reassignForm.clearErrors();
    deleteRoleDialog.value = true;
};

const submitDeleteRole = () => {
    if (!deletingRole.value) {
        return;
    }

    reassignForm.delete(route('seguridad.roles.destroy', deletingRole.value.id), {
        preserveScroll: true,
        onSuccess: (responsePage) => {
            // Si el servidor rechaza la eliminación se conserva el diálogo abierto.
            if (!responsePage.props.flash?.error) {
                deleteRoleDialog.value = false;
            }
        },
    });
};

// ─── Permisos asignados al rol ────────────────────────────────────────────
const permissionsDialog = ref(false);
const permissionRole = ref<Role | null>(null);
const permissionForm = useForm({ permissions: [] as number[] });

/** Alcance de datos del rol cuyos permisos se están editando. */
const permissionRoleScope = computed(() => scopeOptions.find((option) => option.value === permissionRole.value?.data_scope) ?? scopeOptions[0]);

const groupedPermissions = computed(() => {
    const groups = new Map<string, Permission[]>();

    props.permissions.forEach((permission) => {
        const list = groups.get(permission.module) ?? [];
        list.push(permission);
        groups.set(permission.module, list);
    });

    return Array.from(groups, ([module, items]) => ({ module, items }));
});

const modulePermissionIds = (module: string): number[] =>
    groupedPermissions.value.find((group) => group.module === module)?.items.map((item) => item.id) ?? [];

const openPermissions = (role: Role) => {
    permissionRole.value = role;
    permissionForm.permissions = (role.permissions ?? []).map((permission) => permission.id);
    permissionForm.clearErrors();
    permissionsDialog.value = true;
};

const togglePermission = (id: number, checked: boolean) => {
    permissionForm.permissions = checked
        ? Array.from(new Set([...permissionForm.permissions, id]))
        : permissionForm.permissions.filter((value) => value !== id);
};

const isModuleChecked = (module: string) => {
    const ids = modulePermissionIds(module);

    return ids.length > 0 && ids.every((id) => permissionForm.permissions.includes(id));
};

const isModuleIndeterminate = (module: string) => {
    const ids = modulePermissionIds(module);
    const selected = ids.filter((id) => permissionForm.permissions.includes(id)).length;

    return selected > 0 && selected < ids.length;
};

const toggleModule = (module: string, checked: boolean) => {
    const ids = modulePermissionIds(module);

    permissionForm.permissions = checked
        ? Array.from(new Set([...permissionForm.permissions, ...ids]))
        : permissionForm.permissions.filter((id) => !ids.includes(id));
};

const submitPermissions = () => {
    if (!permissionRole.value) {
        return;
    }

    permissionForm.put(route('seguridad.roles.permissions', permissionRole.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            permissionsDialog.value = false;
        },
    });
};

// ─── Catálogo de permisos ─────────────────────────────────────────────────
const permissionSearch = ref('');
const permissionModule = ref('');
const permissionDialog = ref(false);
const permissionEditing = ref<Permission | null>(null);
const permissionCatalogForm = useForm({ name: '', module: '', description: '' });

const filteredPermissions = computed(() => {
    const term = permissionSearch.value.trim().toLowerCase();

    return props.permissions.filter((permission) => {
        const matchesTerm = !term || permission.name.toLowerCase().includes(term) || permission.slug.toLowerCase().includes(term);
        const matchesModule = !permissionModule.value || permission.module === permissionModule.value;

        return matchesTerm && matchesModule;
    });
});

const openCreatePermission = () => {
    permissionEditing.value = null;
    permissionCatalogForm.reset();
    permissionCatalogForm.clearErrors();
    permissionDialog.value = true;
};

const openEditPermission = (permission: Permission) => {
    permissionEditing.value = permission;
    permissionCatalogForm.name = permission.name;
    permissionCatalogForm.module = permission.module;
    permissionCatalogForm.description = permission.description ?? '';
    permissionCatalogForm.clearErrors();
    permissionDialog.value = true;
};

const submitPermission = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            permissionDialog.value = false;
        },
    };

    if (permissionEditing.value) {
        permissionCatalogForm.put(route('seguridad.permisos.update', permissionEditing.value.id), options);
    } else {
        permissionCatalogForm.post(route('seguridad.permisos.store'), options);
    }
};

const deletePermission = (permission: Permission) => {
    ElMessageBox.confirm(`¿Eliminar el permiso «${permission.name}»? Los roles que lo tengan lo perderán.`, 'Confirmar eliminación', {
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonClass: 'btn-black',
        type: 'warning',
    })
        .then(() => router.delete(route('seguridad.permisos.destroy', permission.id), { preserveScroll: true }))
        .catch(() => {});
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Roles y permisos" />

        <div class="w-full space-y-6 p-4 sm:p-6 lg:p-8">
            <!-- Encabezado -->
            <div>
                <h1 class="flex items-center text-2xl font-semibold tracking-tight text-gray-900">
                    <ShieldCheck class="mr-2 h-6 w-6 text-gray-400" /> Roles y permisos
                </h1>
                <p class="mt-1 text-sm text-gray-500">Define qué módulos y qué datos puede consultar cada tipo de usuario.</p>
            </div>

            <!-- Métricas -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
                    <p class="text-[11px] uppercase tracking-wide text-gray-400">Roles</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ stats.roles }}</p>
                </div>
                <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
                    <p class="text-[11px] uppercase tracking-wide text-gray-400">Permisos</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ stats.permissions }}</p>
                </div>
                <div class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
                    <p class="text-[11px] uppercase tracking-wide text-gray-400">Usuarios con acceso</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ stats.users_with_access }}</p>
                </div>
            </div>

            <!-- Contenido -->
            <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm">
                <el-tabs v-model="activeTab" class="px-4 pt-2">
                    <el-tab-pane label="Roles" name="roles">
                        <div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="space-y-1">
                                <p class="text-sm text-gray-500">Los roles agrupan permisos y definen el alcance de datos.</p>
                                <p class="text-xs text-gray-400">
                                    Los <span class="font-medium text-gray-500">permisos</span> dicen qué puede hacer; el
                                    <span class="font-medium text-gray-500">alcance</span> define qué registros puede ver.
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <button
                                    v-if="can('seguridad.roles.create')"
                                    type="button"
                                    @click="openCreateRole"
                                    class="inline-flex items-center rounded-lg bg-black px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-gray-800"
                                >
                                    <Plus class="mr-2 h-4 w-4" /> Nuevo rol
                                </button>
                            </div>
                        </div>

                        <el-table :data="roles" style="width: 100%" row-key="id" empty-text="Sin roles registrados.">
                            <el-table-column label="Rol" min-width="220">
                                <template #default="{ row }">
                                    <div class="flex flex-col">
                                        <span class="flex items-center text-sm font-medium text-gray-900">
                                            {{ row.name }}
                                            <span v-if="row.is_system" class="ml-2 rounded-full bg-gray-900 px-2 py-0.5 text-[10px] text-white">
                                                SISTEMA
                                            </span>
                                        </span>
                                        <code class="font-mono text-[11px] text-gray-400">{{ row.slug }}</code>
                                    </div>
                                </template>
                            </el-table-column>

                            <el-table-column label="Alcance de datos" width="190">
                                <template #default="{ row }">
                                    <el-tag :type="scopeTag(row.data_scope)" effect="plain" :title="scopeDescription(row.data_scope)">
                                        {{ scopeLabels[row.data_scope] }}
                                    </el-tag>
                                </template>
                            </el-table-column>

                            <el-table-column label="Permisos" width="110" align="center">
                                <template #default="{ row }">
                                    <span class="text-sm text-gray-700">{{ row.permissions_count }}</span>
                                </template>
                            </el-table-column>

                            <el-table-column label="Usuarios" width="110" align="center">
                                <template #default="{ row }">
                                    <span
                                        class="flex items-center justify-center text-sm text-gray-700"
                                        :title="
                                            row.inactive_users_count
                                                ? `${row.active_users_count} activo(s) · ${row.inactive_users_count} inactivo(s)`
                                                : undefined
                                        "
                                    >
                                        <Users class="mr-1 h-3.5 w-3.5 text-gray-400" /> {{ row.users_count }}
                                    </span>
                                </template>
                            </el-table-column>

                            <el-table-column label="Descripción" min-width="240">
                                <template #default="{ row }">
                                    <span class="text-sm text-gray-500">{{ row.description || '—' }}</span>
                                </template>
                            </el-table-column>

                            <el-table-column label="Acciones" width="150" align="right" fixed="right">
                                <template #default="{ row }">
                                    <div class="flex items-center justify-end gap-1">
                                        <button
                                            v-if="can('seguridad.roles.update')"
                                            @click="openPermissions(row)"
                                            class="cursor-pointer p-2 text-gray-500 transition-colors hover:text-blue-600"
                                            title="Asignar permisos"
                                        >
                                            <KeyRound class="h-4 w-4" />
                                        </button>
                                        <button
                                            v-if="can('seguridad.roles.update')"
                                            @click="openEditRole(row)"
                                            class="cursor-pointer p-2 text-gray-500 transition-colors hover:text-blue-600"
                                            title="Editar rol"
                                        >
                                            <Pencil class="h-4 w-4" />
                                        </button>
                                        <button
                                            v-if="can('seguridad.roles.delete')"
                                            @click="openDeleteRole(row)"
                                            :disabled="row.is_system"
                                            class="cursor-pointer p-2 text-gray-500 transition-colors hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-30"
                                            :title="row.is_system ? 'Rol protegido' : 'Eliminar rol'"
                                        >
                                            <Trash2 class="h-4 w-4" />
                                        </button>
                                    </div>
                                </template>
                            </el-table-column>
                        </el-table>
                    </el-tab-pane>

                    <el-tab-pane label="Permisos" name="permisos">
                        <div class="flex flex-col gap-3 py-4 lg:flex-row lg:items-center">
                            <div class="flex flex-1 flex-col gap-3 sm:flex-row">
                                <el-input v-model="permissionSearch" placeholder="Buscar permiso o slug" clearable class="w-full sm:max-w-xs">
                                    <template #prefix><Search class="h-4 w-4 text-gray-400" /></template>
                                </el-input>
                                <el-select v-model="permissionModule" placeholder="Todos los módulos" clearable class="w-full sm:max-w-[190px]">
                                    <el-option label="Todos" value="" />
                                    <el-option v-for="module in modules" :key="module" :label="module" :value="module" />
                                </el-select>
                            </div>
                            <button
                                v-if="can_create_permission"
                                type="button"
                                @click="openCreatePermission"
                                class="inline-flex items-center rounded-lg bg-black px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-gray-800"
                            >
                                <Plus class="mr-2 h-4 w-4" /> Nuevo permiso
                            </button>
                        </div>

                        <p v-if="!can_create_permission" class="-mt-1 mb-3 text-xs text-gray-400">Solo el Super Admin puede crear permisos nuevos.</p>

                        <el-table :data="filteredPermissions" style="width: 100%" row-key="id" empty-text="Sin permisos que coincidan.">
                            <el-table-column label="Permiso" min-width="220">
                                <template #default="{ row }">
                                    <div class="flex flex-col">
                                        <span class="text-sm font-medium text-gray-900">{{ row.name }}</span>
                                        <code class="font-mono text-[11px] text-gray-400">{{ row.slug }}</code>
                                    </div>
                                </template>
                            </el-table-column>

                            <el-table-column label="Módulo" width="130">
                                <template #default="{ row }">
                                    <el-tag effect="plain" type="info">{{ row.module }}</el-tag>
                                </template>
                            </el-table-column>

                            <el-table-column label="Descripción" min-width="260">
                                <template #default="{ row }">
                                    <span class="text-sm text-gray-500">{{ row.description || '—' }}</span>
                                </template>
                            </el-table-column>

                            <el-table-column label="Roles" width="90" align="center">
                                <template #default="{ row }">
                                    <span class="text-sm text-gray-700">{{ row.roles_count }}</span>
                                </template>
                            </el-table-column>

                            <el-table-column label="Tipo" width="120">
                                <template #default="{ row }">
                                    <el-tag :type="row.is_system ? 'warning' : 'success'" effect="plain">
                                        {{ row.is_system ? 'Sistema' : 'Personalizado' }}
                                    </el-tag>
                                </template>
                            </el-table-column>

                            <el-table-column label="Acciones" width="110" align="right" fixed="right">
                                <template #default="{ row }">
                                    <div class="flex items-center justify-end gap-1">
                                        <button
                                            v-if="can('seguridad.permisos.update')"
                                            @click="openEditPermission(row)"
                                            class="cursor-pointer p-2 text-gray-500 transition-colors hover:text-blue-600"
                                            title="Editar permiso"
                                        >
                                            <Pencil class="h-4 w-4" />
                                        </button>
                                        <button
                                            v-if="can('seguridad.permisos.delete')"
                                            @click="deletePermission(row)"
                                            :disabled="row.is_system"
                                            class="cursor-pointer p-2 text-gray-500 transition-colors hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-30"
                                            :title="row.is_system ? 'Permiso del sistema protegido' : 'Eliminar permiso'"
                                        >
                                            <Trash2 class="h-4 w-4" />
                                        </button>
                                    </div>
                                </template>
                            </el-table-column>
                        </el-table>
                    </el-tab-pane>
                </el-tabs>
            </div>
        </div>

        <!-- Dialog: crear / editar rol -->
        <el-dialog v-model="roleDialog" :title="roleEditing ? 'Editar rol' : 'Nuevo rol'" width="560px" style="max-width: 92vw">
            <div class="space-y-4">
                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-gray-700">Nombre</label>
                    <el-input v-model="roleForm.name" placeholder="Ej. Coordinador de zona" />
                    <div v-if="roleForm.errors.name" class="text-xs text-red-500">{{ roleForm.errors.name }}</div>
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-medium text-gray-700">¿Qué registros podrá ver?</label>

                    <div class="space-y-2">
                        <button
                            v-for="scope in scopeOptions"
                            :key="scope.value"
                            type="button"
                            :disabled="roleEditing?.is_system"
                            class="flex w-full cursor-pointer items-start gap-3 rounded-xl border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-60"
                            :class="
                                roleForm.data_scope === scope.value
                                    ? 'border-gray-900 bg-gray-50 ring-1 ring-gray-900/10'
                                    : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'
                            "
                            @click="roleForm.data_scope = scope.value"
                        >
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" :class="scope.iconBg">
                                <component :is="scope.icon" class="h-4 w-4" :class="scope.iconColor" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-medium text-gray-900">{{ scope.title }}</span>
                                    <span
                                        class="inline-flex items-center rounded-full px-1.5 py-0.5 text-[10px] font-medium ring-1 ring-inset"
                                        :class="scope.badgeClass"
                                    >
                                        {{ scope.badge }}
                                    </span>
                                </span>
                                <span class="mt-0.5 block text-xs leading-snug text-gray-500">{{ scope.description }}</span>
                            </span>
                            <span
                                class="mt-1 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border"
                                :class="roleForm.data_scope === scope.value ? 'border-gray-900 bg-gray-900' : 'border-gray-300'"
                            >
                                <span v-if="roleForm.data_scope === scope.value" class="h-1.5 w-1.5 rounded-full bg-white"></span>
                            </span>
                        </button>
                    </div>

                    <p class="text-[11px] text-gray-400">
                        Solo cambia cuántos registros ve; los módulos a los que puede entrar se definen con los permisos.
                    </p>
                    <div v-if="roleForm.errors.data_scope" class="text-xs text-red-500">{{ roleForm.errors.data_scope }}</div>
                </div>

                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-gray-700">Descripción</label>
                    <el-input v-model="roleForm.description" type="textarea" :rows="2" placeholder="Para qué sirve este rol" />
                    <div v-if="roleForm.errors.description" class="text-xs text-red-500">{{ roleForm.errors.description }}</div>
                </div>
            </div>

            <template #footer>
                <el-button @click="roleDialog = false">Cancelar</el-button>
                <el-button class="btn-black" :loading="roleForm.processing" @click="submitRole">Guardar</el-button>
            </template>
        </el-dialog>

        <!-- Dialog: permisos del rol -->
        <el-dialog
            v-model="permissionsDialog"
            :title="`Permisos de ${permissionRole?.name ?? ''}`"
            width="720px"
            style="max-width: 94vw"
            align-center
        >
            <div class="mb-3 rounded-lg border border-gray-100 bg-gray-50/70 px-3 py-2">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md" :class="permissionRoleScope.iconBg">
                        <component :is="permissionRoleScope.icon" class="h-3.5 w-3.5" :class="permissionRoleScope.iconColor" />
                    </span>
                    <span class="text-[13px] text-gray-600">Alcance de datos:</span>
                    <span
                        class="inline-flex items-center rounded-full px-1.5 py-0.5 text-[10px] font-medium ring-1 ring-inset"
                        :class="permissionRoleScope.badgeClass"
                    >
                        {{ permissionRoleScope.badge }}
                    </span>
                    <span class="text-[13px] text-gray-500">{{ permissionRoleScope.description }}</span>
                </div>
                <p class="mt-1 pl-8 text-[11px] text-gray-400">
                    Aquí solo defines a qué módulos entra el rol; cuántos registros ve se ajusta editando el rol.
                </p>
            </div>

            <div v-if="permissionRole?.is_system" class="mb-4 rounded-lg border border-gray-100 bg-gray-50 px-3 py-2 text-[13px] text-gray-600">
                El rol Super Admin siempre tiene todos los permisos y no se puede modificar.
            </div>

            <div class="max-h-[calc(100dvh-24rem)] space-y-3 overflow-y-auto pr-1">
                <div v-for="group in groupedPermissions" :key="group.module" class="rounded-xl border border-gray-100">
                    <div class="flex items-center border-b border-gray-100 bg-gray-50/70 px-4 py-2">
                        <el-checkbox
                            :model-value="isModuleChecked(group.module)"
                            :indeterminate="isModuleIndeterminate(group.module)"
                            :disabled="permissionRole?.is_system"
                            @change="(checked) => toggleModule(group.module, checked)"
                        >
                            <span class="text-sm font-medium capitalize text-gray-800">{{ group.module }}</span>
                        </el-checkbox>
                    </div>
                    <div class="grid grid-cols-1 gap-2 p-4 sm:grid-cols-2">
                        <el-checkbox
                            v-for="permission in group.items"
                            :key="permission.id"
                            :model-value="permissionForm.permissions.includes(permission.id)"
                            :disabled="permissionRole?.is_system"
                            @change="(checked) => togglePermission(permission.id, checked)"
                        >
                            <span class="text-sm text-gray-700">{{ permission.name }}</span>
                            <span class="block font-mono text-[11px] text-gray-400">{{ permission.slug }}</span>
                        </el-checkbox>
                    </div>
                </div>
            </div>

            <template #footer>
                <el-button @click="permissionsDialog = false">Cancelar</el-button>
                <el-button class="btn-black" :loading="permissionForm.processing" :disabled="permissionRole?.is_system" @click="submitPermissions">
                    Guardar permisos
                </el-button>
            </template>
        </el-dialog>

        <!-- Dialog: crear / editar permiso -->
        <el-dialog v-model="permissionDialog" :title="permissionEditing ? 'Editar permiso' : 'Nuevo permiso'" width="520px" style="max-width: 92vw">
            <div class="space-y-4">
                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-gray-700">Nombre</label>
                    <el-input v-model="permissionCatalogForm.name" placeholder="Ej. Ver reportes" />
                    <div v-if="permissionCatalogForm.errors.name" class="text-xs text-red-500">
                        {{ permissionCatalogForm.errors.name }}
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-gray-700">Módulo</label>
                    <el-select
                        v-model="permissionCatalogForm.module"
                        filterable
                        allow-create
                        default-first-option
                        class="w-full"
                        placeholder="reportes"
                        :disabled="permissionEditing?.is_system"
                    >
                        <el-option v-for="module in modules" :key="module" :label="module" :value="module" />
                    </el-select>
                    <p class="text-[11px] text-gray-400">
                        El identificador técnico se arma solo con el módulo y el nombre (por ejemplo
                        <code class="font-mono text-gray-500">reportes.ver_reportes</code>).
                    </p>
                    <div v-if="permissionCatalogForm.errors.module" class="text-xs text-red-500">
                        {{ permissionCatalogForm.errors.module }}
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="block text-sm font-medium text-gray-700">Descripción</label>
                    <el-input v-model="permissionCatalogForm.description" type="textarea" :rows="2" placeholder="Qué permite hacer este permiso" />
                </div>
            </div>

            <template #footer>
                <el-button @click="permissionDialog = false">Cancelar</el-button>
                <el-button class="btn-black" :loading="permissionCatalogForm.processing" @click="submitPermission"> Guardar </el-button>
            </template>
        </el-dialog>

        <!-- Dialog: eliminar rol con usuarios asignados -->
        <el-dialog
            v-model="deleteRoleDialog"
            :title="`Eliminar rol «${deletingRole?.name ?? ''}»`"
            width="640px"
            style="max-width: 94vw"
            destroy-on-close
        >
            <div class="space-y-4">
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Este rol está asignado a
                    <span class="font-semibold">{{ deletingRoleUsers.length }}</span> usuario(s): {{ deletingActiveUsers.length }} activo(s) y
                    {{ deletingInactiveUsers.length }} inactivo(s). Las cuentas activas deben moverse a otro rol para poder eliminar «{{
                        deletingRole?.name
                    }}». Las inactivas quedarán sin rol y se les pedirá uno cuando se reactiven.
                </div>

                <div class="max-h-64 overflow-y-auto rounded-xl border border-gray-100">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-gray-50 text-left text-[11px] uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-3 py-2 font-medium">Usuario</th>
                                <th class="px-3 py-2 font-medium">Origen</th>
                                <th class="px-3 py-2 font-medium">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="user in deletingRoleUsers" :key="user.id">
                                <td class="px-3 py-2">
                                    <p class="font-medium text-gray-900">{{ user.name }}</p>
                                    <p class="text-xs text-gray-400">{{ user.email }}</p>
                                </td>
                                <td class="px-3 py-2 capitalize text-gray-600">{{ user.member_type }}</td>
                                <td class="px-3 py-2">
                                    <el-tag :type="user.is_active ? 'success' : 'info'" effect="plain" size="small">
                                        {{ user.is_active ? 'Activo' : 'Inactivo' }}
                                    </el-tag>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="deletingActiveUsers.length" class="space-y-1.5">
                    <label class="block text-sm font-medium text-gray-700">Reasignar cuentas activas a</label>
                    <el-select v-model="reassignForm.reassign_role_id" placeholder="Selecciona un rol" class="w-full">
                        <el-option
                            v-for="role in reassignCandidates"
                            :key="role.id"
                            :label="`${role.name} · ${scopeLabels[role.data_scope]}`"
                            :value="role.id"
                        />
                    </el-select>
                    <p class="text-[11px] text-gray-400">{{ deletingActiveUsers.length }} cuenta(s) cambiarán de rol antes de eliminar este rol.</p>
                    <div v-if="reassignForm.errors.reassign_role_id" class="text-xs text-red-500">
                        {{ reassignForm.errors.reassign_role_id }}
                    </div>
                </div>
                <p v-else class="text-[13px] text-gray-500">
                    Todas las cuentas con este rol están inactivas, así que puedes eliminar el rol directamente.
                </p>
            </div>

            <template #footer>
                <el-button @click="deleteRoleDialog = false">Cancelar</el-button>
                <el-button
                    class="btn-black"
                    :loading="reassignForm.processing"
                    :disabled="deletingActiveUsers.length > 0 && !reassignForm.reassign_role_id"
                    @click="submitDeleteRole"
                >
                    {{ deletingActiveUsers.length ? 'Reasignar y eliminar' : 'Eliminar rol' }}
                </el-button>
            </template>
        </el-dialog>
    </AppLayout>
</template>

<style scoped>
/*
 * Pestañas «Roles» / «Permisos» con el mismo negro de los botones principales
 * (por defecto Element Plus las pinta con el azul de su color primario).
 */
:deep(.el-tabs__item.is-active) {
    color: #111827;
    font-weight: 600;
}

:deep(.el-tabs__item:hover) {
    color: #111827;
}

:deep(.el-tabs__active-bar) {
    background-color: #111827;
}
</style>

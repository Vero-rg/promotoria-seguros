<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { FileText, LayoutGrid, Settings, ShieldCheck, Users } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();
const currentUser = computed(() => page.props.auth?.user);

const allNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: route('dashboard'),
        icon: LayoutGrid,
        permission: 'dashboard.view',
    },
    {
        title: 'Directorio',
        url: route('directorio'),
        icon: Users,
        permission: 'directorio.view',
    },
    {
        title: 'Pólizas',
        url: route('policies.index'),
        icon: FileText,
        permission: 'polizas.view',
    },
    {
        title: 'Esquemas',
        url: route('esquemas.index'),
        icon: Settings,
        permission: 'esquemas.view',
    },
    {
        title: 'Roles y permisos',
        url: route('seguridad.index'),
        icon: ShieldCheck,
        permission: 'seguridad.view',
    },
];

/**
 * El tablero cambia de nombre según el alcance de datos del rol:
 * promotor → «Mi equipo», agente → «Mi panel», administración → «Dashboard».
 */
const dashboardTitle = computed(() => {
    const scope = currentUser.value?.role?.data_scope;

    if (scope === 'team') {
        return 'Mi equipo';
    }

    if (scope === 'own') {
        return 'Mi panel';
    }

    return 'Dashboard';
});

/**
 * Solo se muestran los módulos para los que el usuario tiene permiso.
 * El Super Admin siempre ve todo el menú.
 */
const mainNavItems = computed(() => {
    const user = currentUser.value;

    return allNavItems
        .filter((item) => {
            if (!item.permission) {
                return true;
            }

            if (!user) {
                return false;
            }

            if (user.is_super_admin) {
                return true;
            }

            return (user.permissions ?? []).includes(item.permission);
        })
        .map((item) => (item.permission === 'dashboard.view' ? { ...item, title: dashboardTitle.value } : item));
});

// const footerNavItems: NavItem[] = [
//     {
//         title: 'Github Repo',
//         href: 'https://github.com/laravel/vue-starter-kit',
//         icon: Folder,
//     },
//     {
//         title: 'Documentation',
//         href: 'https://laravel.com/docs/starter-kits',
//         icon: BookOpen,
//     },
// ];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child tooltip="Gestor de Pólizas">
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>

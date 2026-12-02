import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Expone el usuario autenticado y evalúa sus permisos.
 *
 * Los permisos llegan en las props compartidas de Inertia
 * (`auth.user.permissions`) y el Super Admin siempre puede todo.
 */
export function usePermissions() {
    const page = usePage<SharedData>();

    const user = computed(() => page.props.auth?.user ?? null);

    const can = (permission: string): boolean => {
        if (!user.value) {
            return false;
        }

        if (user.value.is_super_admin) {
            return true;
        }

        return (user.value.permissions ?? []).includes(permission);
    };

    return { can, user };
}

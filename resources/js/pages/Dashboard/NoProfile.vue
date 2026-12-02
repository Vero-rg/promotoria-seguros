<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { UserX } from 'lucide-vue-next';

defineProps<{
    role_label?: string;
}>();
</script>

<template>
    <AppLayout>
        <Head title="Panel" />

        <div class="flex min-h-[70vh] items-center justify-center p-4 sm:p-6 lg:p-8">
            <div class="w-full max-w-lg rounded-2xl border border-gray-100 bg-white p-8 text-center shadow-sm">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-50">
                    <UserX class="h-7 w-7 text-amber-500" stroke-width="1.8" />
                </div>

                <h1 class="mt-4 text-lg font-semibold text-gray-900">Tu usuario aún no está vinculado al directorio</h1>

                <p class="mt-2 text-sm text-gray-500">
                    Tu cuenta tiene el perfil de <strong>{{ role_label || 'usuario' }}</strong>, pero no está asociada a un registro de promotor o
                    agente.
                </p>

                <p class="mt-2 text-sm text-gray-500">
                    Solicita a la administración de la promotoría que vincule tu usuario con tu registro para consultar tus métricas.
                </p>
            </div>
        </div>
    </AppLayout>
</template>

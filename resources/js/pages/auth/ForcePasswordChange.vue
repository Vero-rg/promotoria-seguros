<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { KeyRound, LogOut, ShieldCheck } from 'lucide-vue-next';

defineProps<{
    userName: string;
    userEmail: string;
}>();

const form = useForm({
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.put(route('password.change.update'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Cambiar contraseña" />

    <div class="min-h-screen bg-gray-50 flex flex-col items-center justify-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="flex items-center justify-center mb-6">
                <div class="flex items-center justify-center w-12 h-12 rounded-2xl bg-[#0f0f0f] text-white shadow-sm">
                    <ShieldCheck class="w-6 h-6" />
                </div>
            </div>

            <div class="bg-white rounded-[20px] shadow-[0_2px_8px_rgba(0,0,0,0.04)] border border-gray-100 overflow-hidden">
                <div class="px-8 py-6 border-b border-gray-100/80 bg-gray-50/30">
                    <h1 class="text-xl font-semibold text-gray-900 tracking-tight">Cambia tu contraseña</h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Hola {{ userName }}, por seguridad debes reemplazar la contraseña temporal antes de continuar.
                    </p>
                    <p class="text-[13px] text-gray-400 mt-1">{{ userEmail }}</p>
                </div>

                <form @submit.prevent="submit" class="p-8 space-y-5">
                    <div class="space-y-1.5">
                        <label for="password" class="block text-sm font-medium text-gray-700">Nueva contraseña</label>
                        <el-input
                            id="password"
                            v-model="form.password"
                            type="password"
                            show-password
                            placeholder="Mínimo 8 caracteres"
                            autocomplete="new-password"
                        >
                            <template #prefix>
                                <KeyRound class="w-4 h-4 text-gray-400" />
                            </template>
                        </el-input>
                        <div v-if="form.errors.password" class="text-red-500 text-xs">{{ form.errors.password }}</div>
                    </div>

                    <div class="space-y-1.5">
                        <label for="password_confirmation" class="block text-sm font-medium text-gray-700">
                            Confirma la contraseña
                        </label>
                        <el-input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                            show-password
                            placeholder="Repite la contraseña"
                            autocomplete="new-password"
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full inline-flex items-center justify-center px-6 py-2.5 bg-[#0f0f0f] text-white text-sm font-medium rounded-xl hover:bg-black shadow-[0_4px_10px_rgba(0,0,0,0.1)] disabled:opacity-50 transition-all"
                    >
                        Guardar nueva contraseña
                    </button>
                </form>
            </div>

            <div class="mt-5 flex items-center justify-center">
                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="inline-flex items-center text-sm text-gray-500 hover:text-gray-900 transition-colors"
                >
                    <LogOut class="w-4 h-4 mr-1.5" /> Cerrar sesión
                </Link>
            </div>
        </div>
    </div>
</template>

<style scoped>
:deep(.el-input__wrapper) {
    border-radius: 0.5rem;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.07), 0 1px 3px rgba(0, 0, 0, 0.06) !important;
    padding: 0.25rem 0.75rem;
    transition: all 0.2s ease;
}
:deep(.el-input__wrapper.is-focus) {
    box-shadow: 0 0 0 1px #0f0f0f !important;
}
</style>

<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Camera, Upload, CalendarDays, ShieldCheck, KeyRound, RefreshCw } from 'lucide-vue-next';

const props = defineProps({
    entity: Object,
    type: String, // 'promoter' o 'agent'
    promoters: Array,
    roles: { type: Array, default: () => [] },
    defaultPassword: { type: String, default: 'Promotoria2026*' },
    canManageAccess: { type: Boolean, default: false },
    account: { type: Object, default: () => ({}) },
});

const form = useForm({
    name: props.entity.name,
    promoter_id: props.entity.promoter_id || '',
    photo: null,
    is_active: props.entity.is_active ?? true,
    cedular_tax_enabled: props.entity.cedular_tax_enabled ?? false,
    entry_date: props.entity.entry_date || props.entity.created_at?.split('T')[0] || new Date().toISOString().split('T')[0],
    system_access: props.account?.has_access ?? false,
    email: props.account?.email ?? '',
    role_id: props.account?.role_id ?? '',
    reset_password: false,
});

const hasAccess = ref(props.account?.has_access ?? false);

/**
 * Marca la contraseña para restablecerse a la temporal al guardar.
 */
const markPasswordReset = () => {
    form.reset_password = true;
};

const photoPreview = ref(props.entity.photo ? `/storage/${props.entity.photo}` : null);
const fileInput = ref(null);

const getInitials = (name) => {
    if (!name) return '?';
    return name.split(' ').map(w => w[0]?.toUpperCase()).slice(0, 2).join('');
};

const handlePhotoChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        form.photo = file;
        const reader = new FileReader();
        reader.onload = (ev) => {
            photoPreview.value = ev.target.result;
        };
        reader.readAsDataURL(file);
    }
};

const removePhoto = () => {
    form.photo = null;
    photoPreview.value = null;
};

const submit = () => {
    const routeName = props.type === 'promoter' ? 'promoters.update' : 'agents.update';
    form.put(route(routeName, props.entity.id));
};

const breadcrumbs = [
    {
        title: 'Directorio',
        href: route('directorio'),
    },
    {
        title: `Editar`,
    },
];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="`Editar ${type === 'promoter' ? 'Promotor' : 'Agente'}`" />
        <div class="w-full max-w-5xl mx-auto p-4 sm:p-6 lg:p-8 transition-all duration-300">
            <div class="bg-white rounded-[20px] shadow-[0_2px_8px_rgba(0,0,0,0.04)] border border-gray-100 overflow-hidden">
                
                <!-- Encabezado -->
                <div class="px-8 py-6 border-b border-gray-100/80 bg-gray-50/30">
                    <h1 class="text-xl font-semibold text-gray-900 tracking-tight">Editar {{ type === 'promoter' ? 'Promotor' : 'Agente' }}</h1>
                    <p class="text-sm text-gray-500 mt-1">Actualiza la información del perfil del {{ type === 'promoter' ? 'promotor' : 'agente' }}.</p>
                </div>

                <form @submit.prevent="submit" class="p-8 space-y-8">
                    
                    <!-- Foto de Perfil -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-3">Foto de Perfil</label>
                        <div class="flex items-center space-x-6">
                            <div class="flex-shrink-0 relative group cursor-pointer">
                                <div v-if="photoPreview" class="relative">
                                    <img :src="photoPreview" class="w-20 h-20 rounded-full object-cover shadow-sm border border-gray-100" />
                                    <button type="button" @click="removePhoto" class="absolute -top-1 -right-1 w-6 h-6 bg-white border border-gray-200 text-gray-500 hover:text-red-500 rounded-full flex items-center justify-center text-sm shadow-sm transition-colors z-10">&times;</button>
                                </div>
                                <div v-else class="w-20 h-20 rounded-full bg-gray-50 flex items-center justify-center border border-dashed border-gray-300 group-hover:border-gray-400 group-hover:bg-gray-100 transition-colors shadow-sm cursor-pointer" @click="fileInput?.click()">
                                    <span class="text-gray-400 font-medium text-xl tracking-tight group-hover:text-gray-500 transition-colors">{{ getInitials(form.name) }}</span>
                                </div>
                            </div>
                            <div class="flex-1">
                                <label class="inline-flex items-center px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50 hover:border-gray-300 shadow-sm transition-all cursor-pointer">
                                    <Upload class="w-4 h-4 mr-2 text-gray-500" />
                                    Cambiar foto
                                    <input type="file" accept="image/*" class="hidden" @change="handlePhotoChange" ref="fileInput" />
                                </label>
                                <p class="text-[13px] text-gray-400 mt-2">JPG, PNG o WebP. Tamaño máximo de 2 MB.</p>
                                <div v-if="form.errors.photo" class="text-red-500 text-xs mt-1">{{ form.errors.photo }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Cuadrícula Dinámica -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        
                        <!-- Nombre Completo -->
                        <div class="space-y-1.5">
                            <label for="name" class="block text-sm font-medium text-gray-700">Nombre Completo</label>
                            <el-input id="name" v-model="form.name" type="text" placeholder="Ej. Juan Pérez" class="w-full linear-input" required/>
                            <div v-if="form.errors.name" class="text-red-500 text-xs">{{ form.errors.name }}</div>
                        </div>

                        <!-- Fecha de Ingreso -->
                        <div class="space-y-1.5">
                            <label for="large" class="text-sm font-medium text-gray-700">Fecha de Ingreso</label>
                            <el-date-picker
                                v-model="form.entry_date"
                                type="date"
                                value-format="YYYY-MM-DD"
                                format="DD/MM/YYYY"
                                placeholder="Selecciona una fecha"
                                class="w-full linear-input"
                                style="width: 100%;"
                                :clearable="false"
                            >
                                <template #prefix>
                                    <CalendarDays class="w-4 h-4 text-gray-400" />
                                </template>
                            </el-date-picker>
                            <div v-if="form.errors.entry_date" class="text-red-500 text-xs">{{ form.errors.entry_date }}</div>
                        </div>
                    </div>

                    <!-- Promotor Asignado (Solo Agentes) -->
                    <div v-if="type === 'agent'" class="space-y-1.5">
                        <label for="promoter_id" class="block text-sm font-medium text-gray-700">Promotor Asignado <span class="text-gray-400 font-normal">(Opcional)</span></label>
                        <el-select id="promoter_id" v-model="form.promoter_id" placeholder="Seleccionar promotor" class="w-full linear-input">
                            <el-option value="" label="Sin promotor asignado">Ninguno</el-option>
                            <el-option v-for="promoter in promoters" :key="promoter.id" :value="promoter.id" :label="promoter.name">
                                {{ promoter.name }}
                            </el-option>
                        </el-select>
                        <div v-if="form.errors.promoter_id" class="text-red-500 text-xs">{{ form.errors.promoter_id }}</div>
                    </div>

                    <!-- Impuesto cedular (Solo Agentes) -->
                    <div v-if="type === 'agent'" class="flex items-start justify-between gap-4 bg-gray-50/80 p-4 rounded-xl border border-gray-100">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Impuesto cedular</label>
                            <p class="text-[13px] text-gray-400 mt-0.5">Si está activado, las nuevas pólizas de este agente se registrarán con 5% de impuesto cedular por defecto.</p>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="form.cedular_tax_enabled"
                            @click="form.cedular_tax_enabled = !form.cedular_tax_enabled"
                            :class="form.cedular_tax_enabled ? 'bg-[#0f0f0f]' : 'bg-gray-200'"
                            class="relative inline-flex h-6 w-11 flex-shrink-0 items-center rounded-full transition-colors duration-200"
                        >
                            <span
                                :class="form.cedular_tax_enabled ? 'translate-x-6' : 'translate-x-1'"
                                class="inline-block h-4 w-4 transform rounded-full bg-white shadow-sm transition-transform duration-200"
                            />
                        </button>
                    </div>

                    <!-- Acceso al sistema -->
                    <div v-if="canManageAccess" class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <label class="flex items-center text-sm font-medium text-gray-700">
                                    <ShieldCheck class="w-4 h-4 mr-1.5 text-gray-400" /> Acceso al sistema
                                </label>
                                <p class="text-[13px] text-gray-400 mt-0.5">
                                    Administra la cuenta con la que este registro inicia sesión.
                                </p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="form.system_access"
                                @click="form.system_access = !form.system_access"
                                :class="form.system_access ? 'bg-[#0f0f0f]' : 'bg-gray-200'"
                                class="relative inline-flex h-6 w-11 flex-shrink-0 items-center rounded-full transition-colors duration-200"
                            >
                                <span
                                    :class="form.system_access ? 'translate-x-6' : 'translate-x-1'"
                                    class="inline-block h-4 w-4 transform rounded-full bg-white shadow-sm transition-transform duration-200"
                                />
                            </button>
                        </div>

                        <p v-if="!form.system_access && hasAccess" class="mt-3 rounded-lg bg-red-50 border border-red-100 px-3 py-2 text-[13px] text-red-600">
                            Al guardar se eliminará la cuenta de acceso de este registro.
                        </p>

                        <div v-if="form.system_access" class="mt-5 space-y-5">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div class="space-y-1.5">
                                    <label class="block text-sm font-medium text-gray-700">Correo de acceso</label>
                                    <el-input v-model="form.email" type="email" placeholder="correo@ejemplo.com" class="w-full linear-input" />
                                    <div v-if="form.errors.email" class="text-red-500 text-xs">{{ form.errors.email }}</div>
                                </div>

                                <div class="space-y-1.5">
                                    <label class="block text-sm font-medium text-gray-700">Rol del sistema</label>
                                    <el-select v-model="form.role_id" placeholder="Seleccionar rol" class="w-full linear-input">
                                        <el-option v-for="role in roles" :key="role.id" :value="role.id" :label="role.name" />
                                    </el-select>
                                    <div v-if="form.errors.role_id" class="text-red-500 text-xs">{{ form.errors.role_id }}</div>
                                </div>
                            </div>

                            <p v-if="!form.role_id" class="rounded-lg border border-amber-100 bg-amber-50 px-3 py-2 text-[13px] text-amber-700">
                                Esta cuenta no tiene rol (posiblemente su rol fue eliminado). Selecciona uno para reactivarla.
                            </p>

                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-lg bg-gray-50 border border-gray-100 px-3 py-2 text-[13px] text-gray-500">
                                <span class="flex items-center gap-2">
                                    <KeyRound class="w-4 h-4 text-gray-400" />
                                    Contraseña temporal:
                                    <code class="font-mono text-gray-700">{{ defaultPassword }}</code>
                                </span>

                                <button
                                    v-if="hasAccess"
                                    type="button"
                                    @click="markPasswordReset"
                                    :disabled="form.reset_password"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-60"
                                >
                                    <RefreshCw class="w-3.5 h-3.5" />
                                    {{ form.reset_password ? 'Se restablecerá al guardar' : 'Restablecer contraseña' }}
                                </button>
                            </div>

                            <p v-if="!hasAccess" class="text-[13px] text-amber-600">
                                Se creará una cuenta nueva con esta contraseña y el usuario deberá cambiarla al entrar.
                            </p>
                            <p v-else-if="account?.must_change_password && !form.reset_password" class="text-[13px] text-amber-600">
                                El usuario aún no cambia su contraseña temporal.
                            </p>
                        </div>
                    </div>

                    <!-- Estado Activo / Inactivo -->
                    <div class="pt-2">
                        <label class="block text-sm font-medium text-gray-700 mb-3">Estado de la cuenta</label>
                        <div class="inline-flex items-center space-x-2 bg-gray-50/80 p-1.5 rounded-xl border border-gray-100">
                            <button type="button" @click="form.is_active = true" :class="form.is_active ? 'bg-white text-green-600 shadow-sm ring-1 ring-green-200/50' : 'text-gray-500 hover:text-gray-700'" class="px-5 py-1.5 rounded-lg text-sm font-medium transition-all">
                                Activo
                            </button>
                            <button type="button" @click="form.is_active = false" :class="!form.is_active ? 'bg-white text-red-500 shadow-sm ring-1 ring-red-200/50' : 'text-gray-500 hover:text-gray-700'" class="px-5 py-1.5 rounded-lg text-sm font-medium transition-all">
                                Inactivo
                            </button>
                        </div>
                    </div>

                    <!-- Acciones -->
                    <div class="flex items-center justify-end pt-6 border-t border-gray-100">
                        <button type="button" @click="() => window.history.back()" class="px-5 py-2.5 text-sm font-medium text-gray-600 hover:text-gray-900 transition-colors mr-4">
                            Cancelar
                        </button>
                        <button type="submit" :disabled="form.processing" class="px-6 py-2.5 bg-[#0f0f0f] text-white text-sm font-medium rounded-xl hover:bg-black shadow-[0_4px_10px_rgba(0,0,0,0.1)] hover:shadow-[0_4px_14px_rgba(0,0,0,0.15)] disabled:opacity-50 transition-all">
                            Actualizar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>    
</template>

<style scoped>
/* Estilos para sobreescribir Element Plus a un look "Linear" */
:deep(.el-input__wrapper), :deep(.el-select__wrapper) {
    border-radius: 0.5rem;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.07), 0 1px 3px rgba(0, 0, 0, 0.06) !important;
    padding: 0.25rem 0.75rem;
    transition: all 0.2s ease;
}
:deep(.el-input__wrapper.is-focus), :deep(.el-select__wrapper.is-focus) {
    box-shadow: 0 0 0 1px #0f0f0f !important;
}
</style>
<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight, Users } from 'lucide-vue-next';

type TeamRow = {
    id: number;
    name: string;
    photo: string | null;
    display_id: string;
    policies: { activa: number; pagada: number; no_tomada?: number; total: number };
    pca: number;
    commission: { gross: number; net: number };
    has_production: boolean;
    bonus_total: number;
    bonus_achieved: number;
    next_band: { message?: string } | null;
};

defineProps<{
    team: TeamRow[];
}>();

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 }).format(value || 0);

const initials = (name: string) =>
    (name || '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
</script>

<template>
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <div class="flex items-center gap-2">
                <Users class="h-4 w-4 text-gray-400" stroke-width="1.8" />
                <h3 class="text-sm font-semibold uppercase tracking-wider text-gray-900">Mi equipo</h3>
            </div>
            <span class="text-xs text-gray-400">{{ team.length }} agentes</span>
        </div>

        <ul v-if="team.length > 0" class="divide-y divide-gray-50">
            <li v-for="(member, index) in team" :key="member.id" class="flex items-start gap-3 px-5 py-4 transition-colors hover:bg-gray-50/60">
                <span class="mt-1 w-4 flex-shrink-0 text-xs font-semibold text-gray-300">{{ index + 1 }}</span>

                <div
                    class="flex h-9 w-9 flex-shrink-0 items-center justify-center overflow-hidden rounded-xl bg-indigo-50 text-xs font-semibold text-indigo-600"
                >
                    <img v-if="member.photo" :src="member.photo" :alt="member.name" class="h-9 w-9 object-cover" />
                    <span v-else>{{ initials(member.name) }}</span>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-gray-900">{{ member.name }}</p>
                            <p class="text-[11px] text-gray-400">{{ member.display_id }}</p>
                        </div>

                        <Link
                            :href="route('agents.show', member.id)"
                            class="flex-shrink-0 rounded-lg p-1 text-gray-300 transition-colors hover:bg-gray-100 hover:text-gray-600"
                            title="Ver ficha del agente"
                        >
                            <ArrowUpRight class="h-4 w-4" />
                        </Link>
                    </div>

                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                        <span
                            class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700"
                        >
                            {{ member.policies.activa }} activas
                        </span>
                        <span class="inline-flex items-center gap-1 rounded-md bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700">
                            {{ member.policies.pagada }} pagadas
                        </span>
                        <span
                            v-if="member.policies.no_tomada"
                            class="inline-flex items-center gap-1 rounded-md bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold text-gray-600"
                            title="Pólizas no tomadas en el periodo"
                        >
                            {{ member.policies.no_tomada }} no tomadas
                        </span>
                        <span class="inline-flex items-center gap-1 rounded-md bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold text-gray-600">
                            PCA {{ formatCurrency(member.pca) }}
                        </span>
                        <span class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700">
                            Bonos {{ formatCurrency(member.bonus_total) }}
                        </span>
                    </div>

                    <div class="mt-2 flex items-center justify-between text-[11px]">
                        <span class="text-gray-400">Comisión neta del agente</span>
                        <span class="font-semibold text-gray-800">{{ formatCurrency(member.commission.net) }}</span>
                    </div>

                    <p v-if="member.next_band?.message" class="mt-1 line-clamp-2 rounded-lg bg-amber-50/70 px-2 py-1 text-[11px] text-amber-800">
                        {{ member.next_band.message }}
                    </p>

                    <p v-else-if="!member.has_production" class="mt-1 text-[11px] text-gray-400">Sin pólizas en el periodo.</p>
                </div>
            </li>
        </ul>

        <div v-else class="px-5 py-10 text-center text-sm text-gray-400">Aún no tienes agentes activos en tu equipo.</div>
    </div>
</template>

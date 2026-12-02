<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FileText } from 'lucide-vue-next';

type RecentPolicy = {
    id: number;
    policy_number: string;
    client_name: string | null;
    product_type: string | null;
    status: string;
    issue_date: string | null;
    premium_amount: number;
    pca: number;
    commission_gross: number;
    commission_net: number;
    agent_name: string | null;
};

defineProps<{
    policies: RecentPolicy[];
    title?: string;
}>();

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 }).format(value || 0);

/** Formatea 'YYYY-MM-DD' como 'DD/MM/YYYY' sin desfase de zona horaria. */
const formatDate = (value: string | null) => {
    if (!value) {
        return '—';
    }

    const [year, month, day] = value.split('-');

    return `${day}/${month}/${year}`;
};

const statusClass = (status: string) => {
    const key = (status || '').toLowerCase();

    if (key === 'pagada') {
        return 'bg-blue-100 text-blue-800';
    }

    if (key === 'activa') {
        return 'bg-emerald-100 text-emerald-800';
    }

    return 'bg-gray-100 text-gray-600';
};
</script>

<template>
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm">
        <div class="flex items-center gap-2 border-b border-gray-100 px-5 py-4">
            <FileText class="h-4 w-4 text-gray-400" stroke-width="1.8" />
            <h3 class="text-sm font-semibold uppercase tracking-wider text-gray-900">{{ title || 'Mis pólizas del periodo' }}</h3>
        </div>

        <div v-if="policies.length > 0" class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100">
                <thead class="bg-gray-50/60">
                    <tr>
                        <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">Póliza</th>
                        <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">Producto</th>
                        <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">Emisión</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">PNA</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">PCA</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">Comisión neta</th>
                        <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">Estatus</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <tr v-for="policy in policies" :key="policy.id" class="transition-colors hover:bg-gray-50/60">
                        <td class="px-5 py-3">
                            <Link :href="route('policies.show', policy.id)" class="text-sm font-medium text-gray-800 hover:text-gray-600">
                                {{ policy.policy_number }}
                            </Link>
                            <p class="text-[11px] text-gray-400">{{ policy.client_name || 'Cliente sin nombre' }}</p>
                        </td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ policy.product_type || '—' }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ formatDate(policy.issue_date) }}</td>
                        <td class="px-5 py-3 text-right text-sm text-gray-600">{{ formatCurrency(policy.premium_amount) }}</td>
                        <td class="px-5 py-3 text-right text-sm text-gray-600">{{ formatCurrency(policy.pca) }}</td>
                        <td class="px-5 py-3 text-right text-sm font-semibold text-emerald-700">{{ formatCurrency(policy.commission_net) }}</td>
                        <td class="px-5 py-3">
                            <span
                                class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                :class="statusClass(policy.status)"
                            >
                                {{ policy.status }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else class="px-5 py-10 text-center text-sm text-gray-400">No hay pólizas en el periodo seleccionado.</div>
    </div>
</template>

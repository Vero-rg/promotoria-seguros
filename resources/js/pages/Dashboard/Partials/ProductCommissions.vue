<script setup lang="ts">
import { Layers } from 'lucide-vue-next';

type ProductRow = {
    product: string;
    policies: number;
    pna: number;
    pca: number;
    percentage: number;
    gross: number;
    net: number;
};

defineProps<{
    rows: ProductRow[];
    label?: string;
}>();

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 2 }).format(value || 0);

const formatPercentage = (value: number) => `${new Intl.NumberFormat('es-MX', { maximumFractionDigits: 2 }).format(value || 0)}%`;
</script>

<template>
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm">
        <div class="flex items-center gap-2 border-b border-gray-100 px-5 py-4">
            <Layers class="h-4 w-4 text-gray-400" stroke-width="1.8" />
            <h3 class="text-sm font-semibold uppercase tracking-wider text-gray-900">{{ label || 'Comisiones por producto' }}</h3>
        </div>

        <div v-if="rows && rows.length > 0" class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100">
                <thead class="bg-gray-50/60">
                    <tr>
                        <th class="px-5 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">Producto</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">Pólizas</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">PCA</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">% aplicado</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">Bruta</th>
                        <th class="px-5 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-400">Neta</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <tr v-for="row in rows" :key="row.product" class="transition-colors hover:bg-gray-50/60">
                        <td class="px-5 py-3 text-sm font-medium text-gray-800">{{ row.product }}</td>
                        <td class="px-5 py-3 text-right text-sm text-gray-600">{{ row.policies }}</td>
                        <td class="px-5 py-3 text-right text-sm text-gray-600">{{ formatCurrency(row.pca) }}</td>
                        <td class="px-5 py-3 text-right text-sm text-gray-600">{{ formatPercentage(row.percentage) }}</td>
                        <td class="px-5 py-3 text-right text-sm text-gray-600">{{ formatCurrency(row.gross) }}</td>
                        <td class="px-5 py-3 text-right text-sm font-semibold text-emerald-700">{{ formatCurrency(row.net) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else class="px-5 py-10 text-center text-sm text-gray-400">Sin pólizas pagadas en el periodo seleccionado.</div>
    </div>
</template>

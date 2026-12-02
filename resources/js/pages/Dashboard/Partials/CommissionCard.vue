<script setup lang="ts">
import { Minus, TrendingDown, TrendingUp, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';

type CommissionBreakdown = {
    gross: number;
    isr: number;
    cedular: number;
    billing: number;
    net: number;
};

const props = defineProps<{
    label?: string;
    commissions: CommissionBreakdown;
    prevNet?: number;
    growth?: number;
    footnote?: string;
}>();

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 2 }).format(value || 0);

const net = computed(() => props.commissions?.net ?? 0);
const gross = computed(() => props.commissions?.gross ?? 0);

const netShare = computed(() => (gross.value > 0 ? Math.round((net.value / gross.value) * 100) : 0));

const deductions = computed(() => [
    { label: 'ISR', value: props.commissions?.isr ?? 0 },
    { label: 'Impuesto cedular', value: props.commissions?.cedular ?? 0 },
    { label: 'Costo de facturación', value: props.commissions?.billing ?? 0 },
]);

const growthValue = computed(() => props.growth ?? 0);
const isPositive = computed(() => growthValue.value > 0);
const isNeutral = computed(() => growthValue.value === 0);
</script>

<template>
    <div class="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm transition-shadow hover:shadow-md">
        <div class="flex items-center space-x-3">
            <div class="flex items-center justify-center rounded-xl bg-emerald-50 p-2.5">
                <Wallet class="h-5 w-5 text-emerald-600" stroke-width="1.8" />
            </div>
            <p class="text-sm font-medium text-gray-500">{{ label || 'Comisión neta' }}</p>
        </div>

        <div>
            <p class="text-[26px] font-bold tracking-tight text-gray-900">{{ formatCurrency(net) }}</p>

            <div v-if="growth !== undefined" class="mt-1.5 flex items-center space-x-1.5">
                <div
                    class="flex items-center justify-center rounded p-0.5"
                    :class="isPositive ? 'bg-emerald-50 text-emerald-600' : !isNeutral ? 'bg-red-50 text-red-600' : 'bg-gray-100 text-gray-500'"
                >
                    <TrendingUp v-if="isPositive" class="h-3 w-3" stroke-width="2.5" />
                    <TrendingDown v-else-if="!isNeutral" class="h-3 w-3" stroke-width="2.5" />
                    <Minus v-else class="h-3 w-3" stroke-width="2.5" />
                </div>
                <span class="text-xs font-semibold" :class="isPositive ? 'text-emerald-600' : !isNeutral ? 'text-red-600' : 'text-gray-500'">
                    {{ Math.abs(growthValue) }}%
                </span>
                <span class="text-xs text-gray-400">Anterior: {{ formatCurrency(prevNet ?? 0) }}</span>
            </div>
            <div v-else-if="footnote" class="mt-1.5">
                <span class="text-xs text-gray-400">{{ footnote }}</span>
            </div>
        </div>

        <div class="mt-1 space-y-2 border-t border-gray-100 pt-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-gray-400">Comisión bruta</span>
                <span class="text-sm font-semibold text-gray-800">{{ formatCurrency(gross) }}</span>
            </div>

            <div v-for="deduction in deductions" :key="deduction.label" class="flex items-center justify-between">
                <span class="text-xs text-gray-400">{{ deduction.label }}</span>
                <span class="text-xs font-medium text-red-500">− {{ formatCurrency(deduction.value) }}</span>
            </div>

            <div class="space-y-1 pt-1">
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-emerald-500" :style="{ width: `${netShare}%` }"></div>
                </div>
                <p class="text-[11px] text-gray-400">{{ netShare }}% de la comisión bruta termina como pago neto.</p>
            </div>
        </div>
    </div>
</template>

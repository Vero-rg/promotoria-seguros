<script setup lang="ts">
import { FileText, Minus, TrendingDown, TrendingUp } from 'lucide-vue-next';
import { computed } from 'vue';

type StatusCounts = { activa: number; pagada: number; no_tomada?: number; total: number };

const props = defineProps<{
    label?: string;
    status: StatusCounts;
    prev?: StatusCounts;
    growth?: number;
    footnote?: string;
}>();

const total = computed(() => props.status?.total ?? 0);
const prevTotal = computed(() => props.prev?.total ?? 0);

const percentage = (value: number) => (total.value > 0 ? Math.round((value / total.value) * 100) : 0);

const growthValue = computed(() => props.growth ?? 0);
const isPositive = computed(() => growthValue.value > 0);
const isNeutral = computed(() => growthValue.value === 0);
</script>

<template>
    <div class="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm transition-shadow hover:shadow-md">
        <div class="flex items-center space-x-3">
            <div class="flex items-center justify-center rounded-xl bg-blue-50 p-2.5">
                <FileText class="h-5 w-5 text-blue-600" stroke-width="1.8" />
            </div>
            <p class="text-sm font-medium text-gray-500">{{ label || 'Pólizas del periodo' }}</p>
        </div>

        <div>
            <p class="text-[26px] font-bold tracking-tight text-gray-900">{{ total }}</p>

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
                <span class="text-xs text-gray-400">vs periodo anterior ({{ prevTotal }})</span>
            </div>
            <div v-else-if="footnote" class="mt-1.5">
                <span class="text-xs text-gray-400">{{ footnote }}</span>
            </div>
        </div>

        <div class="mt-1 space-y-2 border-t border-gray-100 pt-3">
            <div class="space-y-1">
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2 text-xs font-medium text-gray-500">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        Activas
                    </span>
                    <span class="text-sm font-semibold text-gray-800">{{ status?.activa ?? 0 }}</span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-emerald-500" :style="{ width: `${percentage(status?.activa ?? 0)}%` }"></div>
                </div>
            </div>

            <div class="space-y-1">
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2 text-xs font-medium text-gray-500">
                        <span class="h-2 w-2 rounded-full bg-blue-500"></span>
                        Pagadas
                    </span>
                    <span class="text-sm font-semibold text-gray-800">{{ status?.pagada ?? 0 }}</span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-blue-500" :style="{ width: `${percentage(status?.pagada ?? 0)}%` }"></div>
                </div>
            </div>

            <div class="space-y-1">
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2 text-xs font-medium text-gray-500">
                        <span class="h-2 w-2 rounded-full bg-gray-400"></span>
                        No tomadas
                    </span>
                    <span class="text-sm font-semibold text-gray-800">{{ status?.no_tomada ?? 0 }}</span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-gray-400" :style="{ width: `${percentage(status?.no_tomada ?? 0)}%` }"></div>
                </div>
            </div>
        </div>
    </div>
</template>

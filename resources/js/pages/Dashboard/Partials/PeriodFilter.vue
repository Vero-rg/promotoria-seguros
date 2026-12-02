<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    filter?: string;
    startDate?: string;
    endDate?: string;
}>();

const periods = [
    { key: 'today', label: 'Hoy' },
    { key: 'month', label: 'Mes' },
    { key: 'q1', label: 'Q1' },
    { key: 'q2', label: 'Q2' },
    { key: 'q3', label: 'Q3' },
    { key: 'q4', label: 'Q4' },
    { key: 'year', label: 'Año' },
    { key: 'custom', label: 'Personalizado' },
];

const activeFilter = ref(props.filter || 'month');
const showCustomRange = ref(props.filter === 'custom');
const customRange = ref<[string, string]>([props.startDate || '', props.endDate || '']);

const fetchDashboard = () => {
    router.get(
        route('dashboard'),
        {
            filter: activeFilter.value,
            start_date: customRange.value[0] || undefined,
            end_date: customRange.value[1] || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const setFilter = (key: string) => {
    activeFilter.value = key;
    showCustomRange.value = key === 'custom';

    if (key !== 'custom') {
        fetchDashboard();
    }
};

const onCustomRangeChange = () => {
    if (customRange.value[0] && customRange.value[1]) {
        fetchDashboard();
    }
};
</script>

<template>
    <div class="flex flex-col items-start gap-3 sm:items-end">
        <div class="flex flex-wrap items-center rounded-xl border border-gray-200/50 bg-gray-100/60 p-0.5">
            <button
                v-for="period in periods"
                :key="period.key"
                type="button"
                class="rounded-lg px-3.5 py-1.5 text-[13px] font-medium transition-all duration-200 ease-out"
                :class="
                    activeFilter === period.key
                        ? 'border border-gray-200/40 bg-white text-gray-900 shadow-sm'
                        : 'text-gray-500 hover:bg-gray-50/50 hover:text-gray-800'
                "
                @click="setFilter(period.key)"
            >
                {{ period.label }}
            </button>
        </div>

        <div v-if="showCustomRange" class="flex items-center gap-3 rounded-2xl border border-gray-100 bg-white p-3 shadow-sm">
            <span class="text-sm font-medium text-gray-500">Rango:</span>
            <el-date-picker
                v-model="customRange"
                type="daterange"
                range-separator="→"
                start-placeholder="Inicio"
                end-placeholder="Fin"
                format="DD/MM/YYYY"
                value-format="YYYY-MM-DD"
                class="max-w-xs !rounded-lg !border-gray-200"
                @change="onCustomRangeChange"
            />
        </div>
    </div>
</template>

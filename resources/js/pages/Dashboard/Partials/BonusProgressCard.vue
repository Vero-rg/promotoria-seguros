<script setup lang="ts">
import { Target } from 'lucide-vue-next';

type NextBand = {
    message?: string | null;
    bonus?: string | null;
    label?: string | null;
    percentage?: number | null;
    gaps?: Array<{ label?: string; current?: number; target?: number }>;
} | null;

defineProps<{
    nextBand: NextBand;
    title?: string;
}>();
</script>

<template>
    <div
        v-if="nextBand && nextBand.message"
        class="flex items-start gap-2.5 rounded-2xl border border-amber-100 bg-amber-50/70 px-4 py-3 text-sm text-amber-800"
    >
        <Target class="mt-0.5 h-4 w-4 flex-shrink-0 text-amber-500" stroke-width="2" />
        <div class="min-w-0">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-600">{{ title || 'Siguiente banda por alcanzar' }}</p>
            <p class="mt-0.5">
                <span v-if="nextBand.bonus" class="font-semibold">{{ nextBand.bonus }}:</span>
                {{ nextBand.message }}
            </p>
        </div>
    </div>
</template>

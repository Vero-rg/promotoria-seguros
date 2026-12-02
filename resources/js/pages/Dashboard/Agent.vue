<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import BonusPanel from '@/Pages/Directory/BonusPanel.vue';
import { Head } from '@inertiajs/vue3';
import { Award, TrendingUp } from 'lucide-vue-next';
import BonusProgressCard from './Partials/BonusProgressCard.vue';
import CommissionCard from './Partials/CommissionCard.vue';
import GlobalKpi from './Partials/GlobalKpi.vue';
import PeriodFilter from './Partials/PeriodFilter.vue';
import PolicyStatusCard from './Partials/PolicyStatusCard.vue';
import ProductCommissions from './Partials/ProductCommissions.vue';
import RecentPolicies from './Partials/RecentPolicies.vue';
import SmartAlerts from './Partials/SmartAlerts.vue';
import TrendsChart from './Partials/TrendsChart.vue';

type StatusCounts = { activa: number; pagada: number; no_tomada: number; total: number };
type CommissionBreakdown = { gross: number; isr: number; cedular: number; billing: number; net: number };
type NextBand = { message?: string | null; bonus?: string | null } | null;

defineProps<{
    filter?: string;
    start_date?: string;
    end_date?: string;
    profile?: {
        id: number;
        name: string;
        photo: string | null;
        display_id: string;
        promoter_name: string | null;
    };
    kpis?: {
        policies: StatusCounts;
        prev_policies: StatusCounts;
        policies_growth: number;
        pna: number;
        pca: number;
        prev_pna: number;
        prev_pca: number;
        pca_growth: number;
        commission: CommissionBreakdown;
        prev_commission: CommissionBreakdown;
        commission_growth: number;
        bonus_total: number;
        bonus_pending: number;
        bonus_achieved: number;
        bonus_total_schemes: number;
        next_band: NextBand;
    };
    bonuses?: Array<Record<string, unknown>>;
    by_product?: Array<{
        product: string;
        policies: number;
        pna: number;
        pca: number;
        percentage: number;
        gross: number;
        net: number;
    }>;
    recent_policies?: Array<{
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
    }>;
    alerts?: Array<{ type: string; message: string; icon: string }>;
    trends?: Array<{ date: string; label: string; count: number; premium: number }>;
    trend_grouping?: 'day' | 'month';
}>();

const emptyStatus: StatusCounts = { activa: 0, pagada: 0, no_tomada: 0, total: 0 };
const emptyCommission: CommissionBreakdown = { gross: 0, isr: 0, cedular: 0, billing: 0, net: 0 };

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 }).format(value || 0);

const initials = (name?: string) =>
    (name || '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
</script>

<template>
    <AppLayout>
        <Head title="Mi panel" />

        <div class="max-w-full space-y-6 p-4 sm:p-6 lg:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-12 w-12 flex-shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-emerald-50 text-lg font-semibold text-emerald-600"
                    >
                        <img v-if="profile?.photo" :src="profile.photo" :alt="profile.name" class="h-12 w-12 object-cover" />
                        <span v-else>{{ initials(profile?.name) }}</span>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-gray-900">Mi panel</h1>
                        <p class="mt-0.5 text-sm text-gray-400">
                            {{ profile?.name }} · {{ profile?.display_id }}
                            <template v-if="profile?.promoter_name"> · Promotoría: {{ profile.promoter_name }}</template>
                        </p>
                    </div>
                </div>

                <PeriodFilter :filter="filter" :start-date="start_date" :end-date="end_date" />
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <PolicyStatusCard
                    label="Mis pólizas"
                    :status="kpis?.policies || emptyStatus"
                    :prev="kpis?.prev_policies"
                    :growth="kpis?.policies_growth"
                />

                <CommissionCard
                    label="Mi comisión neta"
                    :commissions="kpis?.commission || emptyCommission"
                    :prev-net="kpis?.prev_commission?.net || 0"
                    :growth="kpis?.commission_growth"
                />

                <GlobalKpi
                    label="Mi PCA"
                    :value="formatCurrency(kpis?.pca || 0)"
                    :icon="TrendingUp"
                    icon-bg-class="bg-blue-50"
                    icon-color-class="text-blue-600"
                    :growth="kpis?.pca_growth"
                    :detail="[
                        { label: 'PNA (Prima neta acumulada)', current: formatCurrency(kpis?.pna || 0) },
                        { label: 'Periodo anterior', current: formatCurrency(kpis?.prev_pca || 0) },
                    ]"
                />

                <GlobalKpi
                    label="Mis bonos del periodo"
                    :value="formatCurrency(kpis?.bonus_total || 0)"
                    :icon="Award"
                    icon-bg-class="bg-amber-50"
                    icon-color-class="text-amber-600"
                    :detail="[
                        { label: 'Bonos desbloqueados', current: `${kpis?.bonus_achieved ?? 0} de ${kpis?.bonus_total_schemes ?? 0}` },
                        { label: 'Monto aún en juego', current: formatCurrency(kpis?.bonus_pending || 0) },
                    ]"
                />
            </div>

            <BonusProgressCard :next-band="kpis?.next_band || null" title="Lo que falta para tu siguiente banda" />

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                <BonusPanel :bonuses="bonuses || []" type="agent" :user-id="profile?.id || 0" />
                <SmartAlerts :alerts="alerts || []" />
            </div>

            <RecentPolicies :policies="recent_policies || []" />

            <ProductCommissions :rows="by_product || []" label="Mis comisiones por producto" />

            <TrendsChart :data="trends || []" :grouping="trend_grouping" />
        </div>
    </AppLayout>
</template>

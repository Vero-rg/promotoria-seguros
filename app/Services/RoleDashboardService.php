<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Policy;
use App\Models\Promoter;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Agrega las métricas de los tableros por rol (promotor / agente).
 *
 * Reglas de negocio acordadas:
 * - Los tableros por rol cuentan y listan pólizas con estatus «Activa»,
 *   «No tomada» y «Pagada».
 * - PNA / PCA, comisiones y bonos se calculan únicamente sobre pólizas «Pagada»
 *   (las activas y las no tomadas aún no generan comisión).
 * - Todas las consultas respetan el alcance de datos del usuario (DataScope).
 */
class RoleDashboardService
{
    /** Productos vigentes de la promotoría. */
    public const PRODUCTS = ['METALIFE', 'PERFECTLIFE', 'PRIMORDIAL'];

    /**
     * Estatus que generan comisión. Se usa en el panel de comisiones por
     * producto, donde las «No tomada» no deben aparecer.
     */
    public const VISIBLE_STATUSES = [Policy::STATUS_ACTIVA, Policy::STATUS_PAGADA];

    /** Estatus que se cuentan y listan en los tableros por rol. */
    public const COUNTED_STATUSES = [
        Policy::STATUS_ACTIVA,
        Policy::STATUS_NO_TOMADA,
        Policy::STATUS_PAGADA,
    ];

    public function __construct(
        private CommissionBreakdownService $commissions,
        private BonusOrchestratorService $bonuses,
        private ProductCommissionService $productCommissions,
    ) {}

    /**
     * Pólizas del periodo visibles para el usuario: «Activa», «No tomada» y
     * «Pagada». Las «No tomada» solo se cuentan y se listan; no generan dinero.
     *
     * @return Collection<int, Policy>
     */
    public function periodPolicies(?User $user, Carbon $start, Carbon $end): Collection
    {
        return Policy::with(['agent.promoter'])
            ->visibleTo($user)
            ->whereBetween('issue_date', [$start, $end])
            ->whereIn('status', self::COUNTED_STATUSES)
            ->get();
    }

    /**
     * Conteo de pólizas del periodo por estatus. Las «No tomada» suman al total
     * aunque no generen PNA / PCA ni comisión.
     *
     * @param  Collection<int, Policy>  $policies
     * @return array{activa: int, pagada: int, no_tomada: int, total: int}
     */
    public function statusCounts(Collection $policies): array
    {
        $activa = $policies->where('status', Policy::STATUS_ACTIVA)->count();
        $pagada = $policies->where('status', Policy::STATUS_PAGADA)->count();
        $noTomada = $policies->where('status', Policy::STATUS_NO_TOMADA)->count();

        return [
            'activa' => $activa,
            'pagada' => $pagada,
            'no_tomada' => $noTomada,
            'total' => $activa + $pagada + $noTomada,
        ];
    }

    /**
     * PNA (prima neta acumulada) y PCA (prima computable acumulada) del periodo.
     *
     * @param  Collection<int, Policy>  $policies
     * @return array{pna: float, pca: float}
     */
    public function totals(Collection $policies): array
    {
        $paid = $policies->where('status', Policy::STATUS_PAGADA);

        return [
            'pna' => round((float) $paid->sum('premium_amount'), 2),
            'pca' => round((float) $paid->sum(fn (Policy $policy) => $policy->pcaAmount()), 2),
        ];
    }

    /**
     * Desglose de comisiones (bruto → ISR → cedular → facturación → neto).
     *
     * @param  Collection<int, Policy>  $policies
     * @return array{gross: float, isr: float, cedular: float, billing: float, net: float}
     */
    public function commissionTotals(Collection $policies, string $role): array
    {
        return $this->commissions->summarize(
            $policies->where('status', Policy::STATUS_PAGADA),
            $role,
        );
    }

    /**
     * Comisiones agrupadas por producto, con el porcentaje aplicado.
     *
     * @param  Collection<int, Policy>  $policies
     * @return array<int, array{product: string, policies: int, pna: float, pca: float, percentage: float, gross: float, net: float}>
     */
    public function commissionsByProduct(Collection $policies, string $role): array
    {
        // Las «No tomada» no generan comisión: se excluyen de este panel.
        $policies = $policies->whereIn('status', self::VISIBLE_STATUSES)->values();

        $schemeMap = $this->productCommissions->map();
        $products = self::PRODUCTS;

        // Incluye cualquier producto extra que aparezca en las pólizas.
        foreach ($policies->pluck('product_type')->filter()->unique() as $productType) {
            if (! in_array($productType, $products, true)) {
                $products[] = $productType;
            }
        }

        $rows = [];

        foreach ($products as $product) {
            $subset = $policies->where('product_type', $product);

            if ($subset->isEmpty()) {
                continue;
            }

            $breakdown = $this->commissionTotals($subset, $role);
            $totals = $this->totals($subset);

            $rows[] = [
                'product' => $product,
                'policies' => $subset->count(),
                'pna' => $totals['pna'],
                'pca' => $totals['pca'],
                'percentage' => $this->appliedPercentage($subset, $role, $schemeMap[$product] ?? []),
                'gross' => $breakdown['gross'],
                'net' => $breakdown['net'],
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['policies'] <=> $a['policies']);

        return $rows;
    }

    /**
     * Resumen de bonos del promotor o agente, con la banda siguiente a alcanzar.
     *
     * @return array{
     *     items: array<int, array>,
     *     total_amount: float,
     *     achieved: int,
     *     total: int,
     *     next_band: array|null,
     *     pending_amount: float
     * }
     */
    public function bonusSummary(
        Agent|Promoter $entity,
        Carbon $start,
        Carbon $end,
        bool $monthlyView = false,
    ): array {
        try {
            $raw = $this->bonuses->calculateAll(
                user: $entity,
                periodStart: $start,
                periodEnd: $end,
                visualRangeStart: $start,
                visualRangeEnd: $end,
                monthlyView: $monthlyView,
            );
        } catch (\Throwable $e) {
            return [
                'items' => [],
                'total_amount' => 0.0,
                'achieved' => 0,
                'total' => 0,
                'next_band' => null,
                'pending_amount' => 0.0,
            ];
        }

        $items = $this->bonuses->toFrontendFormat($raw);

        $nextBand = null;
        $pendingAmount = 0.0;

        foreach ($items as $item) {
            if (! ($item['unlocked'] ?? false)) {
                $pendingAmount += (float) ($item['amount'] ?? 0);
            }

            if ($nextBand === null && ! empty($item['next_level']['message'])) {
                $nextBand = array_merge($item['next_level'], ['bonus' => $item['name'] ?? null]);
            }
        }

        return [
            'items' => $items,
            'total_amount' => round((float) ($raw['summary']['total_amount'] ?? 0), 2),
            'achieved' => (int) ($raw['summary']['total_achieved'] ?? 0),
            'total' => (int) ($raw['summary']['total_schemes_evaluated'] ?? count($items)),
            'next_band' => $nextBand,
            'pending_amount' => round($pendingAmount, 2),
        ];
    }

    /**
     * Filas del equipo de un promotor: producción, comisiones y avance de bonos.
     *
     * @return array<int, array<string, mixed>>
     */
    public function teamRows(Promoter $promoter, Carbon $start, Carbon $end, int $limit = 10): array
    {
        $agents = Agent::with(['policies' => function ($query) use ($start, $end) {
            $query->whereBetween('issue_date', [$start, $end])
                ->whereIn('status', self::COUNTED_STATUSES);
        }])
            ->where('promoter_id', $promoter->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $rows = $agents->map(function (Agent $agent) {
            $policies = $agent->policies;

            return [
                'agent' => $agent,
                'policies' => $this->statusCounts($policies),
                'pca' => $this->totals($policies)['pca'],
                'commission' => $this->commissionTotals($policies, CommissionBreakdownService::ROLE_AGENT),
                'has_production' => $policies->isNotEmpty(),
            ];
        })->sortByDesc(fn (array $row) => $row['policies']['total'])->values();

        return $rows->take($limit)->map(function (array $row) use ($start, $end) {
            /** @var Agent $agent */
            $agent = $row['agent'];

            $bonus = $this->bonusSummary($agent, $start, $end);

            return [
                'id' => $agent->id,
                'name' => $agent->name,
                'photo' => $agent->photo,
                'display_id' => 'A'.$agent->id,
                'policies' => $row['policies'],
                'pca' => $row['pca'],
                'commission' => $row['commission'],
                'has_production' => $row['has_production'],
                'bonus_total' => (float) ($bonus['total_amount'] ?? 0),
                'bonus_achieved' => (int) ($bonus['achieved'] ?? 0),
                'next_band' => $bonus['next_band'] ?? null,
            ];
        })->values()->all();
    }

    /**
     * Últimas pólizas del periodo con su comisión neta.
     *
     * @param  Collection<int, Policy>  $policies
     * @return array<int, array<string, mixed>>
     */
    public function recentPolicies(Collection $policies, string $role, int $limit = 10): array
    {
        return $policies
            ->sortByDesc(fn (Policy $policy) => $policy->issue_date?->timestamp ?? 0)
            ->take($limit)
            ->map(function (Policy $policy) use ($role) {
                $breakdown = $this->commissions->forPolicy($policy, $role);

                return [
                    'id' => $policy->id,
                    'policy_number' => $policy->policy_number,
                    'client_name' => $policy->client_name,
                    'product_type' => $policy->product_type,
                    'status' => $policy->status,
                    'issue_date' => $policy->issue_date?->toDateString(),
                    'premium_amount' => round((float) $policy->premium_amount, 2),
                    'pca' => $policy->pcaAmount(),
                    'commission_gross' => $breakdown['gross'],
                    'commission_net' => $breakdown['net'],
                    'agent_name' => $policy->agent?->name,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Serie de tendencia de pólizas pagadas, agrupada por día (periodos de hasta
     * 62 días) o por mes (periodos más largos).
     *
     * @return array{grouping: string, points: array<int, array{date: string, label: string, count: int, premium: float}>}
     */
    public function buildTrend(Carbon $startDate, Carbon $endDate, ?User $user = null): array
    {
        $grouping = $startDate->diffInDays($endDate) <= 62 ? 'day' : 'month';

        $rows = Policy::query()
            ->visibleTo($user)
            ->whereBetween('issue_date', [$startDate, $endDate])
            ->where('status', Policy::STATUS_PAGADA)
            ->selectRaw('DATE(issue_date) as date, COUNT(*) as aggregate, COALESCE(SUM(premium_amount), 0) as premium')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $key = $grouping === 'day' ? $row->date : substr($row->date, 0, 7);

            $totals[$key] ??= ['count' => 0, 'premium' => 0.0];
            $totals[$key]['count'] += (int) $row->aggregate;
            $totals[$key]['premium'] += (float) $row->premium;
        }

        $points = [];
        $cursor = $grouping === 'day' ? $startDate->copy()->startOfDay() : $startDate->copy()->startOfMonth();
        $last = $endDate->copy()->startOfDay();

        while ($cursor->lessThanOrEqualTo($last)) {
            $key = $cursor->format($grouping === 'day' ? 'Y-m-d' : 'Y-m');

            $totals[$key] ??= ['count' => 0, 'premium' => 0.0];

            $points[] = [
                'date' => $cursor->toDateString(),
                'label' => $cursor->translatedFormat($grouping === 'day' ? 'd M' : 'M Y'),
                'count' => $totals[$key]['count'],
                'premium' => round($totals[$key]['premium'], 2),
            ];

            $grouping === 'day' ? $cursor->addDay() : $cursor->addMonth();
        }

        return ['grouping' => $grouping, 'points' => $points];
    }

    /**
     * Variación porcentual entre dos periodos. Sin base de comparación es 0.
     */
    public function percentChange(float $current, float $previous): float
    {
        if ($previous <= 0) {
            return 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * Porcentaje aplicado de comisión: promedio de las pólizas con porcentaje
     * guardado y, si no hay, el del esquema activo del producto.
     *
     * @param  Collection<int, Policy>  $policies
     * @param  array{agent_percentage?: float, promoter_percentage?: float}  $schemeEntry
     */
    private function appliedPercentage(Collection $policies, string $role, array $schemeEntry): float
    {
        $attribute = $role === CommissionBreakdownService::ROLE_PROMOTER
            ? 'promoter_commission_percentage'
            : 'commission_percentage';

        $stored = $policies
            ->map(fn (Policy $policy) => (float) $policy->{$attribute})
            ->filter(fn (float $percentage) => $percentage > 0);

        if ($stored->isNotEmpty()) {
            return round((float) $stored->avg(), 2);
        }

        $key = $role === CommissionBreakdownService::ROLE_PROMOTER
            ? 'promoter_percentage'
            : 'agent_percentage';

        return round((float) ($schemeEntry[$key] ?? 0), 2);
    }
}

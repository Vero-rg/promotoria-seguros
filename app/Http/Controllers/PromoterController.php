<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesDirectoryAccounts;
use App\Models\Agent;
use App\Models\Policy;
use App\Models\Promoter;
use App\Models\Scheme;
use App\Services\BonusOrchestratorService;
use App\Services\CommissionBreakdownService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class PromoterController extends Controller
{
    use ManagesDirectoryAccounts;

    public function __construct(private CommissionBreakdownService $commissions) {}

    public function index(Request $request)
    {
        $search = $request->query('search');
        $type = $request->query('type');
        $date = $request->query('date');
        $status = $request->query('status');

        $promoters = collect();
        $agents = collect();

        $promoterIdSearch = null;
        $agentIdSearch = null;

        // Detectar si la búsqueda incluye la letra P o A seguida de un número
        if ($search) {
            if (preg_match('/^[pP](\d+)$/', $search, $matches)) {
                $promoterIdSearch = $matches[1];
            } elseif (preg_match('/^[aA](\d+)$/', $search, $matches)) {
                $agentIdSearch = $matches[1];
            }
        }

        if (! $type || $type === 'promoter') {
            $promoters = Promoter::with(['agents', 'user.role'])
                ->visibleTo($request->user())
                ->when($search, function ($query, $search) use ($promoterIdSearch) {
                    $query->where(function ($q) use ($search, $promoterIdSearch) {
                        $q->where('name', 'like', "%{$search}%");
                        if ($promoterIdSearch) {
                            $q->orWhere('id', $promoterIdSearch);
                        } elseif (is_numeric($search)) {
                            $q->orWhere('id', $search);
                        }
                    });
                })
                ->when($date, function ($query, $date) {
                    $query->whereDate('created_at', $date);
                })
                ->when($status !== null && $status !== '', function ($query) use ($status) {
                    $query->where('is_active', $status === 'active');
                })
                ->latest()
                ->get()
                ->map(function ($item) {
                    $item->type = 'promoter';
                    $item->uid = 'promoter_'.$item->id;
                    $item->display_id = 'P'.$item->id;
                    $item->access = $this->accessSummary($item->user);

                    return $item;
                });
        }

        if (! $type || $type === 'agent') {
            $agents = Agent::with(['promoter', 'user.role'])
                ->visibleTo($request->user())
                ->when($search, function ($query, $search) use ($agentIdSearch) {
                    $query->where(function ($q) use ($search, $agentIdSearch) {
                        $q->where('name', 'like', "%{$search}%");
                        if ($agentIdSearch) {
                            $q->orWhere('id', $agentIdSearch);
                        } elseif (is_numeric($search)) {
                            $q->orWhere('id', $search);
                        }
                    });
                })
                ->when($date, function ($query, $date) {
                    $query->whereDate('created_at', $date);
                })
                ->when($status !== null && $status !== '', function ($query) use ($status) {
                    $query->where('is_active', $status === 'active');
                })
                ->latest()
                ->get()
                ->map(function ($item) {
                    $item->type = 'agent';
                    $item->uid = 'agent_'.$item->id;
                    $item->display_id = 'A'.$item->id;
                    $item->access = $this->accessSummary($item->user);

                    return $item;
                });
        }

        // Unimos las colecciones, las ordenamos por fecha de creación y reseteamos las llaves
        $directory = $promoters->concat($agents)->sortByDesc('created_at')->values();

        return Inertia::render('Directory/Index', [
            'directory' => $directory,
            'filters' => [
                'search' => $search,
                'type' => $type,
                'date' => $date,
                'status' => $status,
            ],
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Directory/Create', [
            'promoters' => Promoter::orderBy('name')->get(),
            'roles' => $this->assignableRoles($request->user()),
            'defaultPassword' => config('rbac.default_password'),
            'canManageAccess' => $request->user()->hasPermission('directorio.access'),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureCanManageAccess($request);

        $validated = $request->validate(
            array_merge([
                'name' => 'required|string|max:255',
                'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'is_active' => 'boolean',
            ], $this->accessRules($request)),
            $this->accessMessages(),
            $this->accessAttributes(),
        );

        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo')->store('photos', 'public');
        }

        $promoter = Promoter::create($validated);

        if ($request->has('system_access')) {
            $this->syncDirectoryAccount($promoter, $validated, 'promoter_id');
        }

        return redirect()->route('directorio')->with('success', 'Promotor registrado correctamente.');
    }

    public function show(Request $request, Promoter $promoter)
    {
        $this->authorize('view', $promoter);

        $startDate = $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', now()->endOfMonth()->toDateString());

        // Cargar agentes con sus pólizas filtradas por el rango de fechas.
        // Solo se incluyen agentes activos O inactivos dados de baja en el mes del periodo o después.
        $promoter->load(['user.role', 'agents' => function ($query) use ($startDate, $endDate) {
            $query->activeInPeriod($endDate)
                ->with(['policies' => function ($q) use ($startDate, $endDate) {
                    $q->whereBetween('issue_date', [$startDate, $endDate])
                        ->whereIn('status', [Policy::STATUS_ACTIVA, Policy::STATUS_PAGADA])
                        ->latest('issue_date');
                }]);
        }]);

        $agents = $promoter->agents;

        // ─── 4 Tarjetas de Estadísticas ─────────────────

        // 1. Agentes Activos (total en su red)
        $activeAgentsCount = $agents->where('is_active', true)->count();

        // 2. Nuevos Reclutamientos (agentes creados en el periodo)
        $newRecruitments = Agent::where('promoter_id', $promoter->id)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        // 3. Volumen de Venta del Equipo (suma de primas en el periodo)
        $teamSalesVolume = $agents->sum(function ($agent) {
            return $agent->policies->where('status', Policy::STATUS_PAGADA)->sum('premium_amount');
        });

        // ─── Esquemas de Bono para Promotores (Orquestador Strategy) ────
        //    El orquestador expande automáticamente el periodo para bonos
        //    trimestrales/anuales según la frecuencia de cada esquema.
        $bonusOrchestrator = app(BonusOrchestratorService::class);

        $visualStart = Carbon::parse($startDate);
        $visualEnd = Carbon::parse($endDate);

        $orchestratorResult = $bonusOrchestrator->calculateAll(
            user: $promoter,
            periodStart: $visualStart,
            periodEnd: $visualEnd,
            visualRangeStart: $visualStart,
            visualRangeEnd: $visualEnd,
            monthlyView: true,
        );

        $bonusesProgress = $bonusOrchestrator->toFrontendFormat($orchestratorResult);

        // 4. Bonos Alcanzados
        $bonusesAchieved = count(array_filter($bonusesProgress, fn ($b) => $b['unlocked'] ?? false));
        $bonusesTotal = count($bonusesProgress);

        // ─── Comisiones del Promotor (per-policy) ────
        //     Cada comisión descuenta ISR → impuesto cedular → facturación
        $commissionSchemeName = Scheme::where('type', 'commission')
            ->where('is_active', true)
            ->whereIn('target', ['promoter', 'both'])
            ->value('name');

        $commissionsByAgent = [];

        foreach ($agents as $agent) {
            $breakdown = $this->commissions->summarize($agent->policies, CommissionBreakdownService::ROLE_PROMOTER);

            if ($breakdown['gross'] <= 0 && $agent->policies->isEmpty()) {
                continue;
            }

            $commissionsByAgent[] = [
                'agent_id' => $agent->id,
                'agent_name' => $agent->name,
                'photo' => $agent->photo,
                'total_gross' => $breakdown['gross'],
                'total_isr' => $breakdown['isr'],
                'total_cedular' => $breakdown['cedular'],
                'total_billing' => $breakdown['billing'],
                'total_net' => $breakdown['net'],
                'policies_count' => $agent->policies->count(),
                'policies' => $agent->policies->map(function ($policy) {
                    return [
                        'id' => $policy->id,
                        'client_name' => $policy->client_name,
                        'product_type' => $policy->product_type,
                        'premium_amount' => (float) $policy->premium_amount,
                        'percentage' => $this->commissions->percentageFor($policy, CommissionBreakdownService::ROLE_PROMOTER),
                        'commission' => $this->commissions->grossCommission($policy, CommissionBreakdownService::ROLE_PROMOTER),
                        'status' => $policy->status,
                    ];
                })->values(),
            ];
        }

        $teamCommissionBreakdown = $this->commissions->summarize(
            $agents->flatMap(fn ($agent) => $agent->policies),
            CommissionBreakdownService::ROLE_PROMOTER
        );

        // ─── Datos por Agente para el Directorio Operativo ─────────────────
        $agentsData = $agents->map(function ($agent) {
            // Determinar el producto requerido revisando los esquemas de bono de desarrollo
            $requiredProduct = null;
            $minPoliciesForBonus = 1;

            // Buscar si algún bono activo de tipo desarrollo exige producto específico
            $activeBonusSchemes = Scheme::with(['versions.tiers'])
                ->where('type', 'bonus')
                ->where('target', 'promoter')
                ->where('is_active', true)
                ->get();

            $developmentBonus = $activeBonusSchemes->filter(function ($s) {
                return stripos($s->name, 'desarrollo') !== false;
            })->first();

            if ($developmentBonus) {
                $latestVersion = $developmentBonus->versions->sortByDesc('starts_at')->first();
                if ($latestVersion && $latestVersion->tiers->isNotEmpty()) {
                    $tier = $latestVersion->tiers->first();
                    $conditions = $tier->conditions ?? [];
                    $requiredProduct = $conditions['required_product'] ?? null;
                    $minPoliciesForBonus = (int) ($conditions['min_policies'] ?? 1);
                }
            }

            $meetsRequirement = false;
            if ($requiredProduct) {
                $meetsRequirement = $agent->policies->where('product_type', $requiredProduct)->count() >= $minPoliciesForBonus;
            } else {
                $meetsRequirement = $agent->policies->count() >= $minPoliciesForBonus;
            }

            return [
                'id' => $agent->id,
                'name' => $agent->name,
                'photo' => $agent->photo,
                'is_active' => $agent->is_active,
                'policies_count' => $agent->policies->count(),
                'policies' => $agent->policies->map(function ($p) {
                    return [
                        'id' => $p->id,
                        'client_name' => $p->client_name,
                        'product_type' => $p->product_type,
                        'issue_date' => $p->issue_date->toDateString(),
                        'premium_amount' => (float) $p->premium_amount,
                        'commission_amount' => (float) $p->commission_amount,
                        'resolved_commission_amount' => $this->commissions->grossCommission($p, CommissionBreakdownService::ROLE_PROMOTER),
                        'status' => $p->status,
                    ];
                })->values(),
                'meets_requirement' => $meetsRequirement,
                'required_product' => $requiredProduct,
                'min_policies_for_bonus' => $minPoliciesForBonus,
            ];
        })->values();

        return Inertia::render('Directory/Show', [
            'entity' => $promoter,
            'type' => 'promoter',
            'stats' => [
                'active_agents' => $activeAgentsCount,
                'new_recruitments' => $newRecruitments,
                'team_sales_volume' => round($teamSalesVolume, 2),
                'bonuses_achieved' => $bonusesAchieved,
                'bonuses_total' => $bonusesTotal,
                'bonuses' => $bonusesProgress,
                'agents' => $agentsData,
                'commissions' => $commissionsByAgent,
                'team_commission_breakdown' => $teamCommissionBreakdown,
                'commission_scheme_name' => $commissionSchemeName,
            ],
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'access' => $this->accessDetail($promoter->user),
            'canManageAccess' => $request->user()->hasPermission('directorio.access')
                && $request->user()->hasPermission('directorio.update'),
        ]);
    }

    public function edit(Request $request, Promoter $promoter)
    {
        $this->authorize('update', $promoter);

        $account = $promoter->user;

        return Inertia::render('Directory/Edit', [
            'entity' => $promoter,
            'type' => 'promoter',
            'promoters' => Promoter::orderBy('name')->get(),
            'roles' => $this->assignableRoles($request->user()),
            'defaultPassword' => config('rbac.default_password'),
            'canManageAccess' => $request->user()->hasPermission('directorio.access'),
            'account' => [
                'email' => $account?->email ?? '',
                'role_id' => $account?->role_id,
                'has_access' => $account !== null,
                'must_change_password' => (bool) $account?->must_change_password,
            ],
        ]);
    }

    public function update(Request $request, Promoter $promoter)
    {
        $this->authorize('update', $promoter);
        $this->ensureCanManageAccess($request);

        $validated = $request->validate(
            array_merge([
                'name' => 'sometimes|required|string|max:255',
                'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'is_active' => 'boolean',
            ], $this->accessRules($request, $promoter->user)),
            $this->accessMessages(),
            $this->accessAttributes(),
        );

        $this->ensureRoleOnReactivation($promoter, $validated);

        if ($request->hasFile('photo')) {
            // Delete old photo if exists
            if ($promoter->photo && Storage::disk('public')->exists($promoter->photo)) {
                Storage::disk('public')->delete($promoter->photo);
            }
            $validated['photo'] = $request->file('photo')->store('photos', 'public');
        }

        $promoter->update($validated);

        if ($request->has('system_access')) {
            $this->syncDirectoryAccount($promoter, $validated, 'promoter_id');
        }

        return redirect()->route('directorio')->with('success', 'Promotor actualizado correctamente.');
    }

    public function destroy(Promoter $promoter)
    {
        $this->authorize('delete', $promoter);

        $promoter->user?->delete();
        $promoter->delete();

        return redirect()->route('directorio')->with('success', 'Promotor eliminado correctamente.');
    }
}

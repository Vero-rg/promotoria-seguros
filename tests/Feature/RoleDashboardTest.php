<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Policy;
use App\Models\Promoter;
use App\Models\Role;
use App\Models\Scheme;
use App\Models\SchemeTier;
use App\Models\SchemeVersion;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Cubre el despacho del tablero según el alcance de datos del rol:
 * all → Dashboard/Index, team → Dashboard/Promoter, own → Dashboard/Agent.
 */
class RoleDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $slug, array $attributes = []): User
    {
        $role = Role::where('slug', $slug)->firstOrFail();

        return User::factory()->create(array_merge(['role_id' => $role->id], $attributes));
    }

    /**
     * Póliza con comisiones conocidas (bruto/neta del agente y del promotor).
     */
    private function policyFor(Agent $agent, array $attributes = []): Policy
    {
        return Policy::factory()->for($agent)->create(array_merge([
            'issue_date' => now()->startOfMonth()->toDateString(),
            'premium_amount' => 100_000,
            'commission_percentage' => 56,
            'commission_amount' => 55_244,
            'promoter_commission_percentage' => 14,
            'promoter_commission_amount' => 13_811,
            'isr_retention' => 10,
            'cedular_tax' => 5,
            'billing_retention' => 5,
            'status' => Policy::STATUS_PAGADA,
            'product_type' => 'METALIFE',
            'payment_method' => Policy::PAYMENT_METHOD_AUTOMATIC,
        ], $attributes));
    }

    public function test_promotor_gets_the_team_dashboard(): void
    {
        $promoter = Promoter::factory()->create(['name' => 'Promotoría Norte']);
        $user = $this->userWithRole('promotor', ['promoter_id' => $promoter->id]);

        $agent = Agent::factory()->for($promoter)->create(['name' => 'Agente Uno']);
        $this->policyFor($agent);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Promoter')
                ->where('profile.name', 'Promotoría Norte')
                ->where('profile.team_size', 1)
                ->has('team', 1)
                ->where('kpis.policies.total', 1)
                ->where('kpis.policies.pagada', 1)
                ->where('kpis.commission.net', 11_217.98)
                ->missing('kpis.net_income'));
    }

    public function test_agente_gets_the_personal_dashboard_with_only_own_policies(): void
    {
        $promoter = Promoter::factory()->create();
        $agent = Agent::factory()->for($promoter)->create(['name' => 'Agente Uno']);
        $teammate = Agent::factory()->for($promoter)->create(['name' => 'Agente Dos']);

        $user = $this->userWithRole('agente', [
            'agent_id' => $agent->id,
            'promoter_id' => $promoter->id,
        ]);

        $this->policyFor($agent);
        $this->policyFor($teammate);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Agent')
                ->where('profile.name', 'Agente Uno')
                ->where('profile.promoter_name', $promoter->name)
                ->where('kpis.policies.total', 1)
                ->has('recent_policies', 1)
                ->where('kpis.commission.net', 44_871.94)
                ->missing('kpis.net_income'));
    }

    public function test_role_dashboards_count_no_tomada_policies_without_mixing_them_into_money(): void
    {
        $promoter = Promoter::factory()->create();
        $agent = Agent::factory()->for($promoter)->create();
        $user = $this->userWithRole('agente', ['agent_id' => $agent->id]);

        $this->policyFor($agent, ['status' => Policy::STATUS_ACTIVA]);
        $this->policyFor($agent, ['status' => Policy::STATUS_PAGADA]);
        $this->policyFor($agent, ['status' => Policy::STATUS_NO_TOMADA]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Agent')
                ->where('kpis.policies.activa', 1)
                ->where('kpis.policies.pagada', 1)
                ->where('kpis.policies.no_tomada', 1)
                ->where('kpis.policies.total', 3)
                // Las «No tomada» también se listan en las pólizas recientes.
                ->has('recent_policies', 3)
                // Las «No tomada» no generan PNA / PCA ni comisión.
                ->where('kpis.pca', 98_650)
                ->where('kpis.commission.net', 44_871.94));
    }

    public function test_promotor_dashboard_counts_its_team_no_tomada_policies(): void
    {
        $promoter = Promoter::factory()->create();
        $user = $this->userWithRole('promotor', ['promoter_id' => $promoter->id]);

        $agent = Agent::factory()->for($promoter)->create(['name' => 'Agente Uno']);

        $this->policyFor($agent, ['status' => Policy::STATUS_PAGADA]);
        $this->policyFor($agent, ['status' => Policy::STATUS_NO_TOMADA]);
        $this->policyFor($agent, ['status' => Policy::STATUS_NO_TOMADA]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Promoter')
                ->where('kpis.policies.pagada', 1)
                ->where('kpis.policies.no_tomada', 2)
                ->where('kpis.policies.total', 3)
                // El ranking por agente también refleja las no tomadas.
                ->where('team.0.policies.pagada', 1)
                ->where('team.0.policies.no_tomada', 2)
                ->where('team.0.policies.total', 3)
                // Pero el dinero sigue calculándose solo con las pagadas.
                ->where('kpis.pca', 98_650)
                ->where('kpis.commission.net', 11_217.98));
    }

    public function test_agent_commissions_only_use_paid_policies(): void
    {
        $promoter = Promoter::factory()->create();
        $agent = Agent::factory()->for($promoter)->create();
        $user = $this->userWithRole('agente', ['agent_id' => $agent->id]);

        $this->policyFor($agent);
        $this->policyFor($agent, ['status' => Policy::STATUS_ACTIVA]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('kpis.commission.gross', 55_244)
                ->where('kpis.commission.net', 44_871.94)
                ->where('kpis.pca', 98_650));
    }

    public function test_promotor_team_is_scoped_to_its_own_agents(): void
    {
        $promoterA = Promoter::factory()->create();
        $promoterB = Promoter::factory()->create();

        Agent::factory()->for($promoterA)->create(['name' => 'Propio Uno']);
        Agent::factory()->for($promoterA)->create(['name' => 'Propio Dos']);
        Agent::factory()->for($promoterB)->create(['name' => 'Ajeno']);

        $user = $this->userWithRole('promotor', ['promoter_id' => $promoterA->id]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Promoter')
                ->where('profile.team_size', 2)
                ->where('team', function ($team) {
                    $names = collect($team)->pluck('name');

                    return $names->count() === 2
                        && $names->contains('Propio Uno')
                        && $names->contains('Propio Dos')
                        && ! $names->contains('Ajeno');
                }));
    }

    public function test_promotor_without_directory_record_sees_the_no_profile_dashboard(): void
    {
        $user = $this->userWithRole('promotor');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/NoProfile')
                ->where('role_label', 'promotor'));
    }

    public function test_agente_without_directory_record_sees_the_no_profile_dashboard(): void
    {
        $user = $this->userWithRole('agente');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/NoProfile')
                ->where('role_label', 'agente'));
    }

    public function test_role_dashboard_respects_the_period_filters(): void
    {
        $promoter = Promoter::factory()->create();
        $agent = Agent::factory()->for($promoter)->create();
        $user = $this->userWithRole('agente', ['agent_id' => $agent->id]);

        $issueDate = now()->startOfYear()->toDateString();
        $this->policyFor($agent, ['issue_date' => $issueDate]);

        $this->actingAs($user)
            ->get(route('dashboard', ['filter' => 'year']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Agent')
                ->where('filter', 'year')
                ->where('kpis.policies.total', 1));

        $this->actingAs($user)
            ->get(route('dashboard', [
                'filter' => 'custom',
                'start_date' => $issueDate,
                'end_date' => now()->startOfYear()->addDays(30)->toDateString(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filter', 'custom')
                ->where('kpis.policies.total', 1));

        $this->actingAs($user)
            ->get(route('dashboard', [
                'filter' => 'custom',
                'start_date' => now()->startOfYear()->subMonths(6)->startOfMonth()->toDateString(),
                'end_date' => now()->startOfYear()->subMonths(6)->endOfMonth()->toDateString(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('kpis.policies.total', 0));
    }

    public function test_agent_dashboard_exposes_bonus_progress_from_the_orchestrator(): void
    {
        $promoter = Promoter::factory()->create();
        $agent = Agent::factory()->for($promoter)->create(['name' => 'Agente Bono']);
        $user = $this->userWithRole('agente', ['agent_id' => $agent->id]);

        // 3 pólizas PRIMORDIAL cubren el requisito de producto del bono.
        for ($i = 0; $i < 3; $i++) {
            Policy::factory()->for($agent)->create([
                'issue_date' => now()->toDateString(),
                'premium_amount' => 20_000,
                'status' => Policy::STATUS_PAGADA,
                'product_type' => 'PRIMORDIAL',
            ]);
        }

        // La PCA la aporta una póliza Vida: 20,000 − 1,350 = 18,650.
        Policy::factory()->for($agent)->create([
            'issue_date' => now()->toDateString(),
            'premium_amount' => 20_000,
            'status' => Policy::STATUS_PAGADA,
            'product_type' => 'Vida',
        ]);

        $scheme = Scheme::create([
            'name' => 'Producción 1er Año',
            'type' => 'bonus',
            'template_key' => 'agent_first_year_production',
            'target' => 'agent',
            'is_active' => true,
            'metric_base' => 'PCA',
            'frequency' => 'trimestral',
            'requires_product' => [['product_type' => 'PRIMORDIAL', 'min_count' => 3]],
        ]);

        $version = SchemeVersion::create([
            'scheme_id' => $scheme->id,
            'version_name' => 'v1',
            'starts_at' => now()->startOfYear()->toDateString(),
            'ends_at' => null,
        ]);

        SchemeTier::create([
            'scheme_version_id' => $version->id,
            'conditions' => ['min_pca' => 10_000],
            'agent_percentage' => 10,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Agent')
                ->has('bonuses', 1)
                ->where('bonuses.0.name', 'Producción 1er Año')
                ->where('bonuses.0.unlocked', true)
                ->where('by_product', fn ($rows) => collect($rows)->pluck('product')->contains('Vida')));
    }
}

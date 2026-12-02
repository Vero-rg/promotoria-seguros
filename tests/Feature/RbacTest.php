<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Policy;
use App\Models\Promoter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function role(string $slug): Role
    {
        return Role::where('slug', $slug)->firstOrFail();
    }

    private function userWithRole(string $slug, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role_id' => $this->role($slug)->id], $attributes));
    }

    public function test_super_admin_can_access_the_security_module(): void
    {
        $superAdmin = $this->userWithRole('super-admin');

        $this->actingAs($superAdmin)
            ->get(route('seguridad.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Security/Index')
                ->has('roles')
                ->has('permissions')
                ->where('can_create_permission', true));
    }

    public function test_roles_without_permission_cannot_access_protected_modules(): void
    {
        $agentUser = $this->userWithRole('agente');

        $this->actingAs($agentUser)->get(route('seguridad.index'))->assertForbidden();
        $this->actingAs($agentUser)->get(route('directorio'))->assertForbidden();
        $this->actingAs($agentUser)->get(route('policies.index'))->assertOk();
    }

    public function test_super_admin_role_cannot_be_deleted(): void
    {
        $administrator = $this->userWithRole('administrador');
        $superAdminRole = $this->role('super-admin');

        $this->actingAs($administrator)
            ->delete(route('seguridad.roles.destroy', $superAdminRole))
            ->assertRedirect();

        $this->assertDatabaseHas('roles', ['id' => $superAdminRole->id, 'is_system' => true]);
    }

    public function test_only_super_admin_can_create_new_permissions(): void
    {
        $payload = [
            'name' => 'Ver reportes',
            'slug' => 'reportes.view',
            'module' => 'reportes',
            'description' => 'Acceso al módulo de reportes.',
        ];

        $this->actingAs($this->userWithRole('administrador'))
            ->post(route('seguridad.permisos.store'), $payload)
            ->assertForbidden();

        $this->assertDatabaseMissing('permissions', ['slug' => 'reportes.view']);

        $this->actingAs($this->userWithRole('super-admin'))
            ->post(route('seguridad.permisos.store'), $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('permissions', ['slug' => 'reportes.view', 'is_system' => false]);
    }

    public function test_role_identifier_is_generated_from_the_name(): void
    {
        $this->actingAs($this->userWithRole('administrador'))
            ->post(route('seguridad.roles.store'), [
                'name' => 'Coordinador de zona',
                'data_scope' => Role::SCOPE_TEAM,
                'description' => 'Coordina a los promotores de una zona.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('roles', [
            'name' => 'Coordinador de zona',
            'slug' => 'coordinador-de-zona',
            'data_scope' => Role::SCOPE_TEAM,
            'is_system' => false,
        ]);
    }

    public function test_generated_role_identifier_avoids_name_collisions(): void
    {
        $administrator = $this->userWithRole('administrador');

        foreach (['Coordinador', 'Coordinador'] as $name) {
            $this->actingAs($administrator)
                ->post(route('seguridad.roles.store'), [
                    'name' => $name,
                    'data_scope' => Role::SCOPE_TEAM,
                ])
                ->assertSessionHas('success');
        }

        $this->assertDatabaseHas('roles', ['slug' => 'coordinador']);
        $this->assertDatabaseHas('roles', ['slug' => 'coordinador-2']);
    }

    public function test_renaming_a_role_keeps_its_identifier(): void
    {
        $role = Role::create([
            'name' => 'Coordinador de zona',
            'slug' => 'coordinador-de-zona',
            'data_scope' => Role::SCOPE_TEAM,
            'is_system' => false,
        ]);

        $this->actingAs($this->userWithRole('administrador'))
            ->put(route('seguridad.roles.update', $role), [
                'name' => 'Coordinador regional',
                'data_scope' => Role::SCOPE_ALL,
            ])
            ->assertSessionHas('success');

        $role->refresh();

        $this->assertSame('Coordinador regional', $role->name);
        $this->assertSame('coordinador-de-zona', $role->slug);
        $this->assertSame(Role::SCOPE_ALL, $role->data_scope);
    }

    public function test_permission_identifier_is_generated_from_module_and_name(): void
    {
        $superAdmin = $this->userWithRole('super-admin');

        $this->actingAs($superAdmin)
            ->post(route('seguridad.permisos.store'), [
                'name' => 'Ver reportes',
                'module' => 'reportes',
                'description' => 'Consulta de reportes de producción.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('permissions', [
            'name' => 'Ver reportes',
            'module' => 'reportes',
            'slug' => 'reportes.ver_reportes',
            'is_system' => false,
        ]);

        // Repetir el mismo permiso agrega un sufijo en lugar de fallar.
        $this->actingAs($superAdmin)
            ->post(route('seguridad.permisos.store'), [
                'name' => 'Ver reportes',
                'module' => 'reportes',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('permissions', ['slug' => 'reportes.ver_reportes_2']);
    }

    public function test_users_with_temporary_password_are_forced_to_change_it(): void
    {
        $user = $this->userWithRole('super-admin', ['must_change_password' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.change'));
        $this->actingAs($user)->get(route('password.change'))->assertOk();

        $this->actingAs($user)
            ->put(route('password.change.update'), [
                'password' => 'NuevaClave2026*',
                'password_confirmation' => 'NuevaClave2026*',
            ])
            ->assertRedirect(route('dashboard'));

        $user->refresh();

        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('NuevaClave2026*', $user->password));
    }

    public function test_agent_scope_only_shows_their_own_policies(): void
    {
        $agentA = Agent::factory()->create();
        $agentB = Agent::factory()->create();

        $ownPolicy = Policy::factory()->for($agentA)->create();
        $otherPolicy = Policy::factory()->for($agentB)->create();

        $agentUser = $this->userWithRole('agente', ['agent_id' => $agentA->id]);

        $this->actingAs($agentUser)
            ->get(route('policies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('policies', 1)
                ->where('policies.0.agent_id', $agentA->id));

        $this->actingAs($agentUser)->get(route('policies.show', $otherPolicy))->assertForbidden();
        $this->actingAs($agentUser)->get(route('policies.show', $ownPolicy))->assertOk();
    }

    public function test_directory_show_exposes_system_access_details(): void
    {
        $promoter = Promoter::factory()->create(['name' => 'Promotor Demo']);

        User::factory()->create([
            'name' => 'Promotor Demo',
            'email' => 'promotor.demo@example.com',
            'role_id' => $this->role('promotor')->id,
            'promoter_id' => $promoter->id,
            'must_change_password' => true,
        ]);

        $agent = Agent::factory()->create(['promoter_id' => $promoter->id]);

        User::factory()->create([
            'name' => $agent->name,
            'email' => 'agente.demo@example.com',
            'role_id' => $this->role('agente')->id,
            'agent_id' => $agent->id,
        ]);

        $this->actingAs($this->userWithRole('super-admin'));

        $this->get(route('promoters.show', $promoter))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Directory/Show')
                ->where('type', 'promoter')
                ->where('access.email', 'promotor.demo@example.com')
                ->where('access.role', $this->role('promotor')->name)
                ->where('access.role_slug', 'promotor')
                ->where('access.data_scope', Role::SCOPE_TEAM)
                ->where('access.must_change_password', true)
                ->where('canManageAccess', true));

        $this->get(route('agents.show', $agent))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Directory/Show')
                ->where('type', 'agent')
                ->where('access.email', 'agente.demo@example.com')
                ->where('access.role', $this->role('agente')->name)
                ->where('access.role_slug', 'agente')
                ->where('access.must_change_password', false)
                ->where('canManageAccess', true));
    }

    public function test_directory_show_returns_null_access_without_an_account(): void
    {
        $promoter = Promoter::factory()->create();

        $this->actingAs($this->userWithRole('super-admin'))
            ->get(route('promoters.show', $promoter))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Directory/Show')
                ->where('access', null));
    }

    public function test_directory_show_hides_access_management_for_read_only_roles(): void
    {
        $promoter = Promoter::factory()->create();
        $readOnly = $this->userWithRole('consulta');

        $this->actingAs($readOnly)
            ->get(route('promoters.show', $promoter))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Directory/Show')
                ->where('canManageAccess', false));
    }

    public function test_directory_create_page_exposes_assignable_roles(): void
    {
        $this->actingAs($this->userWithRole('super-admin'))
            ->get(route('promoters.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Directory/Create')
                ->has('roles', 5)
                ->where('canManageAccess', true));
    }

    public function test_directory_can_create_a_system_access_with_temporary_password(): void
    {
        $superAdmin = $this->userWithRole('super-admin');
        $agentRole = $this->role('agente');

        $this->actingAs($superAdmin)
            ->post(route('agents.store'), [
                'name' => 'Agente con acceso',
                'is_active' => true,
                'system_access' => true,
                'email' => 'agente.acceso@example.com',
                'role_id' => $agentRole->id,
            ])
            ->assertRedirect(route('directorio'));

        $account = User::where('email', 'agente.acceso@example.com')->firstOrFail();
        $agent = Agent::where('name', 'Agente con acceso')->firstOrFail();

        $this->assertSame($agent->id, $account->agent_id);
        $this->assertSame($agentRole->id, $account->role_id);
        $this->assertTrue($account->must_change_password);
        $this->assertTrue(Hash::check(config('rbac.default_password'), $account->password));

        $this->actingAs($account)->get(route('dashboard'))->assertRedirect(route('password.change'));
    }
}

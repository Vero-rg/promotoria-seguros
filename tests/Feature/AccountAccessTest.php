<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Promoter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Acceso al sistema: cuentas inactivas, roles eliminados y reasignación
 * de usuarios antes de borrar un rol.
 */
class AccountAccessTest extends TestCase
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

    private function account(string $slug, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role_id' => $this->role($slug)->id], $attributes));
    }

    private function customRole(string $name = 'Coordinador', string $slug = 'coordinador'): Role
    {
        return Role::create([
            'name' => $name,
            'slug' => $slug,
            'description' => 'Rol de prueba',
            'data_scope' => Role::SCOPE_TEAM,
            'is_system' => false,
        ]);
    }

    // ─── Inicio de sesión ─────────────────────────────────────────────────

    public function test_an_inactive_agent_cannot_log_in(): void
    {
        $agent = Agent::factory()->create(['is_active' => false]);
        $user = $this->account('agente', ['agent_id' => $agent->id]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors([
                'email' => 'Tu cuenta está inactiva. Contacta al administrador de la promotoría.',
            ]);

        $this->assertGuest();
    }

    public function test_an_inactive_promoter_cannot_log_in(): void
    {
        $promoter = Promoter::factory()->create(['is_active' => false]);
        $user = $this->account('promotor', ['promoter_id' => $promoter->id]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors([
                'email' => 'Tu cuenta está inactiva. Contacta al administrador de la promotoría.',
            ]);

        $this->assertGuest();
    }

    public function test_an_active_account_without_role_cannot_log_in(): void
    {
        $agent = Agent::factory()->create();
        $user = User::factory()->create(['role_id' => null, 'agent_id' => $agent->id]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors([
                'email' => 'Tu cuenta no tiene un rol asignado. Contacta al administrador.',
            ]);

        $this->assertGuest();
    }

    public function test_inactivity_message_takes_precedence_over_a_missing_role(): void
    {
        $agent = Agent::factory()->create(['is_active' => false]);
        $user = User::factory()->create(['role_id' => null, 'agent_id' => $agent->id]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors([
                'email' => 'Tu cuenta está inactiva. Contacta al administrador de la promotoría.',
            ]);

        $this->assertGuest();
    }

    public function test_an_active_account_can_log_in(): void
    {
        $agent = Agent::factory()->create();
        $user = $this->account('agente', ['agent_id' => $agent->id]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    // ─── Sesiones abiertas ────────────────────────────────────────────────

    public function test_a_deactivated_member_loses_access_on_the_next_request(): void
    {
        $promoter = Promoter::factory()->create();
        $user = $this->account('promotor', ['promoter_id' => $promoter->id]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $promoter->update(['is_active' => false]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_a_member_whose_role_was_removed_loses_access(): void
    {
        $agent = Agent::factory()->create();
        $user = $this->account('agente', ['agent_id' => $agent->id]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['role_id' => null])->save();

        $this->actingAs($user->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Tu cuenta no tiene un rol asignado o su rol fue eliminado. Contacta al administrador.');

        $this->assertGuest();
    }

    // ─── Eliminación de roles ─────────────────────────────────────────────

    public function test_the_security_index_lists_the_users_assigned_to_each_role(): void
    {
        $role = $this->customRole();
        $agent = Agent::factory()->create();
        $user = $this->account('agente', ['role_id' => $role->id, 'agent_id' => $agent->id]);

        $this->actingAs($this->account('super-admin'))
            ->get(route('seguridad.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Security/Index')
                ->where('roles', function ($roles) use ($user) {
                    $target = collect($roles)->firstWhere('slug', 'coordinador');

                    return $target !== null
                        && $target['active_users_count'] === 1
                        && $target['assigned_users'][0]['email'] === $user->email
                        && $target['assigned_users'][0]['member_type'] === 'agente';
                }));
    }

    public function test_a_role_assigned_to_active_users_cannot_be_deleted(): void
    {
        $administrator = $this->account('administrador');
        $role = $this->customRole();
        $agent = Agent::factory()->create();
        $this->account('agente', ['role_id' => $role->id, 'agent_id' => $agent->id]);

        $this->actingAs($administrator)
            ->from(route('seguridad.index'))
            ->delete(route('seguridad.roles.destroy', $role))
            ->assertRedirect(route('seguridad.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_a_role_can_be_deleted_after_reassigning_its_active_users(): void
    {
        $administrator = $this->account('administrador');
        $role = $this->customRole();
        $agent = Agent::factory()->create();
        $user = $this->account('agente', ['role_id' => $role->id, 'agent_id' => $agent->id]);

        $this->actingAs($administrator)
            ->delete(route('seguridad.roles.destroy', $role), [
                'reassign_role_id' => $this->role('agente')->id,
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertSame($this->role('agente')->id, $user->fresh()->role_id);
    }

    public function test_inactive_accounts_are_left_without_role_when_their_role_is_deleted(): void
    {
        $administrator = $this->account('administrador');
        $role = $this->customRole();
        $agent = Agent::factory()->create(['is_active' => false]);
        $user = $this->account('agente', ['role_id' => $role->id, 'agent_id' => $agent->id]);

        $this->actingAs($administrator)
            ->delete(route('seguridad.roles.destroy', $role))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertNull($user->fresh()->role_id);
    }

    public function test_the_super_admin_role_is_still_protected(): void
    {
        $this->actingAs($this->account('administrador'))
            ->delete(route('seguridad.roles.destroy', $this->role('super-admin')))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['slug' => 'super-admin']);
    }

    // ─── Reactivación de registros ────────────────────────────────────────

    public function test_reactivating_a_member_requires_a_role_for_its_account(): void
    {
        $administrator = $this->account('administrador');
        $promoter = Promoter::factory()->create(['is_active' => false]);
        $user = User::factory()->create(['role_id' => null, 'promoter_id' => $promoter->id]);

        $this->actingAs($administrator)
            ->put(route('promoters.update', $promoter), [
                'name' => $promoter->name,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('role_id');

        $this->assertFalse($promoter->fresh()->is_active);
        $this->assertNull($user->fresh()->role_id);
    }

    public function test_reactivating_a_member_with_a_role_restores_the_account(): void
    {
        $administrator = $this->account('administrador');
        $promoter = Promoter::factory()->create(['is_active' => false]);
        $user = User::factory()->create(['role_id' => null, 'promoter_id' => $promoter->id]);

        $this->actingAs($administrator)
            ->put(route('promoters.update', $promoter), [
                'name' => $promoter->name,
                'is_active' => true,
                'system_access' => true,
                'email' => $user->email,
                'role_id' => $this->role('promotor')->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($promoter->fresh()->is_active);
        $this->assertSame($this->role('promotor')->id, $user->fresh()->role_id);
    }
}

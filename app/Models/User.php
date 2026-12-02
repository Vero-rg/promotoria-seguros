<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'promoter_id',
        'agent_id',
        'must_change_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * Rol del usuario dentro del sistema.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Registro del directorio vinculado (si es promotor).
     */
    public function promoter(): BelongsTo
    {
        return $this->belongsTo(Promoter::class);
    }

    /**
     * Registro del directorio vinculado (si es agente).
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Registro del directorio vinculado a la cuenta (promotor o agente).
     */
    public function directoryMember(): Promoter|Agent|null
    {
        return $this->promoter ?? $this->agent;
    }

    /**
     * ¿La cuenta puede seguir operando?
     *
     * Dar de baja a un promotor o agente del directorio desactiva de
     * inmediato su acceso al sistema.
     */
    public function isAccountActive(): bool
    {
        $member = $this->directoryMember();

        return $member === null || (bool) $member->is_active;
    }

    /**
     * ¿La cuenta quedó sin rol? Ocurre cuando su rol fue eliminado o nunca
     * se le asignó uno; en ambos casos no puede operar en el sistema.
     */
    public function requiresRoleAssignment(): bool
    {
        return $this->role_id === null;
    }

    /**
     * ¿El usuario es Super Admin? Siempre tiene acceso total.
     */
    public function isSuperAdmin(): bool
    {
        return $this->role?->isSuperAdmin() ?? false;
    }

    /**
     * Slugs de los permisos asignados al rol del usuario.
     *
     * @return list<string>
     */
    public function permissionSlugs(): array
    {
        if ($this->isSuperAdmin()) {
            return Permission::query()->pluck('slug')->all();
        }

        $this->loadMissing('role.permissions');

        return $this->role?->permissions->pluck('slug')->unique()->values()->all() ?? [];
    }

    /**
     * ¿El usuario tiene el permiso indicado?
     */
    public function hasPermission(string $slug): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($slug, $this->permissionSlugs(), true);
    }

    /**
     * Alcance de datos heredado del rol.
     */
    public function dataScope(): string
    {
        return $this->role?->data_scope ?? Role::SCOPE_OWN;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use HasFactory;

    public const SCOPE_ALL = 'all';

    public const SCOPE_TEAM = 'team';

    public const SCOPE_OWN = 'own';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'data_scope',
        'is_system',
    ];

    protected $casts = [
        'is_system' => 'boolean',
    ];

    /**
     * Permisos asignados al rol.
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    /**
     * Usuarios que tienen este rol.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * ¿Es el rol protegido de Super Admin?
     */
    public function isSuperAdmin(): bool
    {
        return $this->slug === config('rbac.super_admin_slug');
    }

    /**
     * Etiqueta legible del alcance de datos.
     */
    public function scopeLabel(): string
    {
        return match ($this->data_scope) {
            self::SCOPE_TEAM => 'Su equipo',
            self::SCOPE_OWN => 'Solo sus registros',
            default => 'Todos los registros',
        };
    }
}

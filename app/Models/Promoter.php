<?php

namespace App\Models;

use App\Support\DataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Promoter extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'photo',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    // Relación: Un promotor tiene muchos agentes
    public function agents()
    {
        return $this->hasMany(Agent::class);
    }

    /**
     * Cuenta de acceso al sistema vinculada a este promotor.
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'promoter_id');
    }

    /**
     * Limita la consulta al alcance de datos del usuario autenticado.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (DataScope::isAll($user)) {
            return $query;
        }

        return $query->whereKey($user?->promoter_id ?? 0);
    }
}

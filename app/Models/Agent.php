<?php

namespace App\Models;

use App\Support\DataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Agent extends Model
{
    use HasFactory;

    protected $fillable = [
        'promoter_id',
        'name',
        'photo',
        'is_active',
        'deactivated_at',
        'cedular_tax_enabled',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'deactivated_at' => 'datetime',
        'cedular_tax_enabled' => 'boolean',
    ];

    // Relación: Un agente pertenece a un promotor
    public function promoter()
    {
        return $this->belongsTo(Promoter::class);
    }

    /**
     * Nombre corto del agente para desgloses.
     *
     * Quita el prefijo del promotor cuando el nombre del agente lo repite
     * (p. ej. «PRUEBA B - Anticipo mensual · Agente 1» → «Agente 1»).
     */
    public function shortName(?string $promoterName = null): string
    {
        $name = trim((string) $this->name);

        if ($name === '') {
            return '';
        }

        $promoterName = trim((string) ($promoterName ?? $this->promoter?->name ?? ''));

        if ($promoterName === '' || mb_stripos($name, $promoterName) !== 0) {
            return $name;
        }

        $stripped = preg_replace('/^[\s·\-:|–—]+/u', '', mb_substr($name, mb_strlen($promoterName)));
        $stripped = trim((string) $stripped);

        return $stripped !== '' ? $stripped : $name;
    }

    // Relación: Un agente tiene muchas pólizas (ventas)
    public function policies()
    {
        return $this->hasMany(Policy::class);
    }

    /**
     * Cuenta de acceso al sistema vinculada a este agente.
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'agent_id');
    }

    /**
     * Limita la consulta al alcance de datos del usuario autenticado.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return match (DataScope::for($user)) {
            Role::SCOPE_ALL => $query,
            Role::SCOPE_TEAM => $query->where('promoter_id', $user?->promoter_id ?? 0),
            default => $query->whereKey($user?->agent_id ?? 0),
        };
    }

    /**
     * Scope: Agentes que deben considerarse "activos" para un periodo dado.
     *
     * Un agente inactivo SOLO aparece hasta el mes en que fue dado de baja.
     * Si el periodo termina en un mes posterior al de su baja, se excluye.
     *
     * Ejemplo: dado de baja el 13/05/2026 → aparece en mayo, desaparece en junio.
     *
     * @param  Builder  $query
     * @param  string  $periodEnd  Fecha de fin del periodo (Y-m-d).
     * @return Builder
     */
    public function scopeActiveInPeriod($query, string $periodEnd)
    {
        $monthKey = substr($periodEnd, 0, 7); // "YYYY-MM"

        // Función de formato del mes según el motor de BD (MySQL en producción, SQLite en pruebas).
        $monthExpression = match ($query->getModel()->getConnection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', deactivated_at)",
            'pgsql' => "to_char(deactivated_at, 'YYYY-MM')",
            default => "DATE_FORMAT(deactivated_at, '%Y-%m')",
        };

        return $query->where(function ($q) use ($monthKey, $monthExpression) {
            $q->where('is_active', true)
                ->orWhere(function ($q2) use ($monthKey, $monthExpression) {
                    $q2->where('is_active', false)
                        ->whereNotNull('deactivated_at')
                        ->whereRaw("{$monthExpression} >= ?", [$monthKey]);
                });
        });
    }
}

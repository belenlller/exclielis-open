<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'study_type_id',
        'payer_id',
        'calculation_type',
        'value',
        'applies_to',
        'requires_material',
        'active',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'requires_material' => 'boolean',
        'active' => 'boolean',
    ];

    public function studyType(): BelongsTo
    {
        return $this->belongsTo(StudyType::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * Resuelve la regla de honorarios vigente por especificidad:
     * los honorarios son DATOS (fee_rules), nunca código, y el lookup va
     * de lo más específico a lo más general:
     *   study_type+payer → study_type → payer → global (ambas claves NULL).
     *
     * El orden por especificidad se logra con `study_type_id DESC, payer_id DESC`: tanto
     * en MariaDB (dev) como en SQLite (tests) los valores NO nulos ordenan ANTES que NULL
     * bajo DESC, de modo que la regla con ambas claves puestas gana, luego la de study_type,
     * luego la de payer y por último la global. `study_type_id` es la clave primaria del
     * orden, así que ante empate de nivel el estudio pesa más que el pagador.
     *
     * Solo considera reglas activas; devuelve null si ninguna aplica. Fuente ÚNICA de verdad:
     * antes esta consulta estaba duplicada verbatim en WorklistController y
     * AgendaController.
     */
    public static function resolveFor(?int $studyTypeId, ?int $payerId): ?self
    {
        return static::query()
            ->where('active', true)
            ->where(function (Builder $query) use ($studyTypeId, $payerId) {
                $query->where(function (Builder $q) use ($studyTypeId, $payerId) {
                    $q->where('study_type_id', $studyTypeId)->where('payer_id', $payerId);
                })->orWhere(function (Builder $q) use ($studyTypeId) {
                    $q->where('study_type_id', $studyTypeId)->whereNull('payer_id');
                })->orWhere(function (Builder $q) use ($payerId) {
                    $q->whereNull('study_type_id')->where('payer_id', $payerId);
                })->orWhere(function (Builder $q) {
                    $q->whereNull('study_type_id')->whereNull('payer_id');
                });
            })
            ->orderByRaw('study_type_id DESC, payer_id DESC')
            ->first();
    }
}

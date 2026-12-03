<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nota clínica NOM-004 (historia clínica, evolución, interconsulta, referencia,
 * ingreso, egreso). Versionado patrón interpretations: vigente is_current=true,
 * históricas is_current=NULL. Finalizada (finalized_at) = inmutable: corregir
 * crea SIEMPRE una versión nueva.
 */
class ClinicalNote extends Model
{
    public const TYPES = [
        'historia_clinica' => 'Historia clínica',
        'evolucion' => 'Nota de evolución',
        'interconsulta' => 'Nota de interconsulta',
        'referencia_traslado' => 'Referencia / traslado',
        'ingreso' => 'Nota de ingreso',
        'egreso' => 'Nota de egreso / alta',
    ];

    protected $fillable = [
        'patient_id', 'study_id', 'user_id', 'type', 'content', 'note_group',
        'is_current', 'version', 'finalized_at', 'approved_by',
    ];

    protected function casts(): array
    {
        return ['finalized_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function study(): BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Usuario que APROBÓ/validó (puede diferir del autor). */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Consentimiento informado (NOM-004 §10). signed_at null = pendiente de firma. */
class ConsentForm extends Model
{
    public const TYPES = [
        'procedimiento' => 'Procedimiento quirúrgico',
        'anestesia' => 'Anestesia',
        'fotografia_clinica' => 'Fotografía clínica',
        'transfusion' => 'Transfusión',
        'datos_personales' => 'Datos personales (LFPDPPP)',
    ];

    protected $fillable = [
        'patient_id', 'study_id', 'created_by', 'type', 'content',
        'signature_path', 'witness', 'signed_at',
    ];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function study(): BelongsTo
    {
        return $this->belongsTo(Study::class);
    }
}

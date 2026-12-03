<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Adjunto del expediente: resultado de laboratorio, imagen u otro documento. */
class ClinicalFile extends Model
{
    public const KINDS = [
        'laboratorio' => 'Laboratorio',
        'imagen' => 'Imagen',
        'otro' => 'Otro documento',
    ];

    protected $fillable = [
        'patient_id', 'study_id', 'uploaded_by', 'kind', 'title',
        'file_path', 'mime', 'size',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

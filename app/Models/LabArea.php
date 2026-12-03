<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Área del laboratorio (Hematología, Química Clínica, Microbiología…).
 *
 * Sustituye a la `Modality` heredada del RIS de origen:
 * en un laboratorio el agrupador natural del trabajo es la SECCIÓN donde se
 * procesa la muestra, no la modalidad del equipo. El analito concreto lo modela
 * `StudyType` (y su catálogo de analitos).
 */
class LabArea extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
    ];

    public function studyTypes(): HasMany
    {
        return $this->hasMany(StudyType::class);
    }
}

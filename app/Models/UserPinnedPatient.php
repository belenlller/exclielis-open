<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pin de un paciente por parte de un usuario (patrón transversal).
 * El pin es personal: `user_id` es su dueño. La verificación de ownership
 * vive en el controlador (sin IDOR).
 */
class UserPinnedPatient extends Model
{
    protected $fillable = [
        'user_id',
        'patient_id',
        'status',
        'reason',
        'sort_order',
    ];

    /** Niveles de seguimiento válidos (fuente única en el backend). */
    public const STATUSES = ['Critico', 'Estable', 'Observacion', 'Nuevo'];

    /**
     * Color semántico ya resuelto para el tema (Tailwind/shadcn: slate/teal).
     * Tolerante a acentos y mayúsculas por datos históricos sucios.
     */
    public static function colorFor(?string $status): string
    {
        $key = strtolower(strtr($status ?? '', ['á' => 'a', 'í' => 'i', 'ó' => 'o', 'é' => 'e', 'ú' => 'u']));

        return match ($key) {
            'critico' => 'rose',
            'observacion' => 'amber',
            'estable' => 'teal',
            default => 'slate', // Nuevo / desconocido
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

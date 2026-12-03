<?php

namespace App\Domain\Ai\Enums;

/**
 * Funciones de IA del LIS. Cada una decide su modelo por defecto (Flash económico para tareas de
 * alto volumen / extracción; Pro para razonamiento clínico). El valor string se guarda en
 * ai_usage_logs.feature para reportar el consumo por función.
 */
enum AiFeature: string
{
    // Captura
    case CAPTURA_ID_PACIENTE = 'captura_id_paciente'; // foto de identificación → datos del paciente

    // Médicos (a futuro)
    case DICTADO_REPORTE = 'dictado_reporte';
    case APOYO_INTERPRETACION = 'apoyo_interpretacion';

    // Administración (a futuro)
    case REPORTE_NARRADO = 'reporte_narrado';

    public function label(): string
    {
        return match ($this) {
            self::CAPTURA_ID_PACIENTE => 'Captura de paciente por foto de ID',
            self::DICTADO_REPORTE => 'Dictado de reporte',
            self::APOYO_INTERPRETACION => 'Apoyo de interpretación',
            self::REPORTE_NARRADO => 'Reporte narrado',
        };
    }

    /** Slug del modelo por defecto (debe existir en ai_models.slug). */
    public function defaultModelSlug(): string
    {
        return match ($this) {
            self::CAPTURA_ID_PACIENTE,
            self::DICTADO_REPORTE,
            self::REPORTE_NARRADO => 'gemini-3.8-flash',

            self::APOYO_INTERPRETACION => 'gemini-3.1-pro',
        };
    }
}

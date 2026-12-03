<?php

namespace Database\Seeders;

use App\Models\CieCode;
use Illuminate\Database\Seeder;

/**
 * Catálogo CIE inicial para el LIS (diagnóstico presuntivo del médico solicitante).
 *
 * Sustituye al bloque CIE del `WardSeeder` quirúrgico (ya retirado): aquellos
 * códigos eran de cirugía plástica/traumatología; estos son los motivos de
 * solicitud habituales de un laboratorio clínico.
 *
 * Edición **CIE-10**, no CIE-11: los catálogos oficiales exigibles son CIE-10/CIE-9MC
 * — CIE-11 es adelanto, no cumplimiento. El catálogo completo se importa después;
 * el modelo ya es buscable.
 */
class CieCodeSeeder extends Seeder
{
    public function run(): void
    {
        $codes = [
            ['code' => 'E11', 'title' => 'Diabetes mellitus tipo 2'],
            ['code' => 'E78.5', 'title' => 'Hiperlipidemia no especificada'],
            ['code' => 'E03.9', 'title' => 'Hipotiroidismo no especificado'],
            ['code' => 'E05.9', 'title' => 'Tirotoxicosis no especificada'],
            ['code' => 'D50.9', 'title' => 'Anemia por deficiencia de hierro'],
            ['code' => 'D64.9', 'title' => 'Anemia no especificada'],
            ['code' => 'N39.0', 'title' => 'Infección de vías urinarias, sitio no especificado'],
            ['code' => 'N18.9', 'title' => 'Enfermedad renal crónica no especificada'],
            ['code' => 'K76.0', 'title' => 'Degeneración grasa del hígado'],
            ['code' => 'B15.9', 'title' => 'Hepatitis aguda tipo A sin coma hepático'],
            ['code' => 'I10', 'title' => 'Hipertensión esencial (primaria)'],
            ['code' => 'M10.9', 'title' => 'Gota no especificada'],
            ['code' => 'E66.9', 'title' => 'Obesidad no especificada'],
            ['code' => 'R50.9', 'title' => 'Fiebre no especificada'],
            ['code' => 'A09', 'title' => 'Diarrea y gastroenteritis de presunto origen infeccioso'],
            ['code' => 'Z34.9', 'title' => 'Supervisión de embarazo normal no especificado'],
            ['code' => 'Z00.0', 'title' => 'Examen médico general (chequeo)'],
            ['code' => 'Z01.7', 'title' => 'Examen de laboratorio'],
            ['code' => 'D68.9', 'title' => 'Defecto de la coagulación no especificado'],
            ['code' => 'B24', 'title' => 'Enfermedad por VIH sin otra especificación'],
        ];

        foreach ($codes as $c) {
            CieCode::firstOrCreate(['code' => $c['code']], [...$c, 'edition' => 'CIE-10', 'active' => true]);
        }
    }
}

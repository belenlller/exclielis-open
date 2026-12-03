<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Página de captura `GET /studies/{study}/capturar`.
 *
 * Fija el contrato del render de Inertia que monta la UI Vue de captura:
 *   1. autorización por rol vía gate `capturar-resultado` (técnico SÍ, recepción NO);
 *   2. renderiza el componente `Results/Capture` con el MISMO payload que el JSON
 *      (una sola fuente de verdad: el builder `captureData()`);
 *   3. la bandera fuera-de-rango llega DERIVADA y PINTADA server-side: el color
 *      lo decide el backend, la Vue no re-mapea la semántica.
 */
class ResultCapturePageTest extends TestCase
{
    use RefreshDatabase;

    /** Analito de hemoglobina con rango masculino adulto [13.5, 17.5]. */
    private function makeAnalyte(): Analyte
    {
        $area = \App\Models\LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true, 'active' => true,
        ]);

        $analyte = Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Hemoglobina',
            'loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true,
        ]);

        $analyte->referenceRanges()->create([
            'sex' => 'M', 'unit_ucum' => 'g/dL', 'low' => 13.5, 'high' => 17.5,
            'age_min_days' => 6570, 'active' => true,
        ]);

        return $analyte;
    }

    private function makeStudyWithType(Patient $patient, StudyType $studyType): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);
        $study->studyTypes()->attach($studyType->id);

        return $study;
    }

    private function patient(array $attrs = []): Patient
    {
        return Patient::create(array_merge([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'gender' => 'Masculino', 'birth_date' => '1990-01-01',
            'municipality' => 'CHIHUAHUA', 'phone_primary' => '6140000000',
        ], $attrs));
    }

    private function user(UserRole $role, string $email): User
    {
        return User::create([
            'name' => 'U '.$email, 'email' => $email,
            'password' => bcrypt('x'), 'role' => $role, 'active' => true,
        ]);
    }

    public function test_recepcion_no_puede_ver_la_pagina_de_captura(): void
    {
        $analyte = $this->makeAnalyte();
        $study = $this->makeStudyWithType($this->patient(), $analyte->studyType);
        $recepcion = $this->user(UserRole::RECEPCION, 'rec@lis.test');

        $this->actingAs($recepcion)
            ->get("/studies/{$study->id}/capturar")
            ->assertForbidden();
    }

    public function test_renderiza_componente_con_bandera_pintada_server_side(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        // Valor 13.0 < low 13.5 → BAJO (amber, fuera de rango).
        Result::recordForStudy($study, $analyte->id, [
            'value_num' => 13.0, 'unit_ucum' => 'g/dL',
        ], $tecnico);

        $this->actingAs($tecnico)
            ->get("/studies/{$study->id}/capturar")
            ->assertOk()
            // 2.º arg `false`: se asegura el NOMBRE del componente, pero se salta el check
            // de existencia en disco — el path por defecto de Inertia es `js/pages` y el
            // proyecto usa `js/Pages` (Linux es case-sensitive); mismatch de config global.
            // Con `config/inertia.php` publicado (pages.paths → resources/js/Pages,
            // `P` mayúscula), el check de existencia en disco vuelve a ser válido en
            // Linux (case-sensitive): se afirma NOMBRE + existencia real del archivo.
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Results/Capture')
                ->where('study.id', $study->id)
                ->where('study.patient.name', $patient->full_name)
                ->where('analytes.0.name', 'Hemoglobina')
                ->where('analytes.0.result.version', 1)
                // Bandera derivada y pintada en el backend.
                ->where('analytes.0.result.flag.label', 'Bajo')
                ->where('analytes.0.result.flag.color', 'amber')
                ->where('analytes.0.result.flag.out_of_range', true)
            );
    }
}

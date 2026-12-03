<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use App\Services\AnalyteResultSheetPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * HOJA DE RESULTADOS DE ANALITO en PDF (impreso trazable con folio+QR).
 *
 * Fija el contrato del entregable central del laboratorio:
 *   1. autorización por rol vía gate `capturar-resultado` (técnico SÍ, recepción NO);
 *   2. el acceso a PHI queda sellado en `audit_log` (append-only);
 *   3. la bandera del impreso SE DERIVA (Result::flagDescriptor()/flagFor()), no se cachea;
 *   4. el folio del documento es el #id del estudio (trazable al portal por el QR).
 */
class AnalyteResultSheetPdfTest extends TestCase
{
    use RefreshDatabase;

    private function makeAnalyte(): Analyte
    {
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true, 'active' => true,
        ]);

        $analyte = Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Hemoglobina',
            'loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true,
        ]);

        // Rango masculino adulto [13.5, 17.5]: un valor de 13.0 sale BAJO.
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

    /** Estudio con un resultado capturado (13.0 → BAJO) para pintar la bandera. */
    private function seedResult(): array
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $result = Result::recordForStudy($study, $analyte->id, [
            'value_num' => 13.0, 'unit_ucum' => $analyte->unit_ucum,
        ]);

        return compact('analyte', 'patient', 'study', 'result');
    }

    public function test_tecnico_descarga_la_hoja_pdf_y_queda_en_audit_log(): void
    {
        ['study' => $study, 'patient' => $patient] = $this->seedResult();
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $response = $this->actingAs($tecnico)->get("/studies/{$study->id}/hoja-resultados/pdf");

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');

        // Acceso a PHI sellado en la bitácora append-only.
        $this->assertDatabaseHas('audit_log', [
            'action' => 'ANALYTE_RESULT_SHEET_PDF',
            'study_id' => $study->id,
            'patient_id' => $patient->id,
            'model_type' => Study::class,
            'model_id' => $study->id,
        ]);
    }

    public function test_recepcion_no_puede_descargar_la_hoja(): void
    {
        ['study' => $study] = $this->seedResult();
        $recepcion = $this->user(UserRole::RECEPCION, 'rec@lis.test');

        $this->actingAs($recepcion)
            ->get("/studies/{$study->id}/hoja-resultados/pdf")
            ->assertForbidden();
    }

    public function test_la_hoja_deriva_la_bandera_del_rango_y_lleva_folio(): void
    {
        ['study' => $study, 'result' => $result] = $this->seedResult();

        $data = app(AnalyteResultSheetPdfService::class)->sheetData($study);

        // Folio = #id del estudio (lo que el QR referencia al portal).
        $this->assertSame($study->id, $data['study']->id);

        // La bandera del impreso es la MISMA que se deriva en lectura (no cacheada):
        // 13.0 en [13.5, 17.5] → BAJO.
        $row = collect($data['rows'])->firstWhere('name', 'Hemoglobina');
        $this->assertNotNull($row['result']);
        $this->assertSame($result->flagDescriptor(), $row['flag']);
        $this->assertTrue($row['flag']['out_of_range']);
        $this->assertSame('13.5 – 17.5 g/dL', $row['range_label']);
    }
}

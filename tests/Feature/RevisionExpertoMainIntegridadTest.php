<?php

namespace Tests\Feature;

use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\ClinicalFile;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Arreglos de la revisión experta del 2026-11-23 (rama de la demo, commit fa18320) llevados a main:
 * una orden que el portal ya entrega no cambia de paciente ni de estudios desde Worklist, y el tipo
 * del adjunto del expediente lo decide el servidor. Cada prueba repite la petición que disparaba el
 * defecto en main. Datos ficticios.
 */
class RevisionExpertoMainIntegridadTest extends TestCase
{
    use RefreshDatabase;

    private int $branchId;

    private int $payerId;

    private StudyType $type;

    private StudyType $otherType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Ficticia']);
        $this->payerId = DB::table('payers')->insertGetId(['name' => 'Pagador Ficticio', 'active' => true]);
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $this->type = StudyType::create(['lab_area_id' => $area->id, 'name' => 'Biometría Ficticia', 'is_interpretable' => true, 'active' => true]);
        $this->otherType = StudyType::create(['lab_area_id' => $area->id, 'name' => 'Química Ficticia', 'is_interpretable' => true, 'active' => true]);
    }

    private function patient(string $lastName): Patient
    {
        return Patient::create([
            'first_name' => 'Paciente', 'paternal_last_name' => $lastName, 'gender' => 'F',
            'birth_date' => '1990-01-01', 'state' => 'Estado Ficticio', 'municipality' => 'Municipio Ficticio',
            'phone_primary' => '5550000000',
        ]);
    }

    private function study(StudyStatus $status, bool $withResult = true): Study
    {
        $study = Study::create([
            'patient_id' => $this->patient('Ficticio '.$status->name)->id, 'branch_id' => $this->branchId,
            'payer_id' => $this->payerId, 'study_date' => now(), 'status' => $status,
        ]);
        $study->studyTypes()->attach($this->type->id);

        if ($withResult) {
            $analyte = Analyte::firstOrCreate(['study_type_id' => $this->type->id, 'name' => 'Hemoglobina'],
                ['loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true]);
            Result::recordForStudy($study, $analyte->id, ['value_num' => 14.0, 'unit_ucum' => 'g/dL']);
        }

        return $study;
    }

    private function recepcion(): User
    {
        return User::create([
            'name' => 'Recepción Ficticia', 'email' => 'recepcion@lab.test', 'password' => bcrypt('x'),
            'role' => UserRole::RECEPCION, 'branch_id' => null, 'active' => true,
        ]);
    }

    /** Lo que manda el GUARDAR de recepción. */
    private function payload(Study $study, int $patientId, array $typeIds, string $notes = 'Nota ficticia'): array
    {
        return [
            'patient_id' => $patientId, 'payer_id' => $study->payer_id, 'doctor_id' => null,
            'technician_id' => null, 'radiologist_id' => null, 'study_date' => now()->toDateTimeString(),
            'study_type_ids' => $typeIds, 'notes' => $notes,
        ];
    }

    // --- Worklist: una orden entregada no cambia de paciente ni de estudios ----------------------

    public function test_worklist_no_pasa_a_otro_paciente_una_orden_entregable(): void
    {
        $recepcion = $this->recepcion();
        $otroPaciente = $this->patient('Otro Ficticio')->id;

        foreach ([StudyStatus::PARA_ENTREGA, StudyStatus::ENTREGADO, StudyStatus::APROBADO] as $status) {
            $orden = $this->study($status);

            // Pasarla a otro paciente se rechaza y no cambia nada: sus resultados aparecían en el portal
            // del otro paciente.
            $this->actingAs($recepcion)->put("/studies/{$orden->id}", $this->payload($orden, $otroPaciente, [$this->type->id]))
                ->assertSessionHasErrors('error');
            $this->assertSame($orden->patient_id, $orden->fresh()->patient_id, "Estado {$status->name}");
            $this->assertNull($orden->fresh()->notes);
        }
    }

    public function test_worklist_no_cambia_los_estudios_de_una_orden_entregable(): void
    {
        $recepcion = $this->recepcion();
        $orden = $this->study(StudyStatus::PARA_ENTREGA);

        // Quitar el estudio (y con él sus analitos de la hoja) o agregar otro: rechazado.
        $this->actingAs($recepcion)->put("/studies/{$orden->id}", $this->payload($orden, $orden->patient_id, [$this->otherType->id]))
            ->assertSessionHasErrors('error');
        $this->actingAs($recepcion)->put("/studies/{$orden->id}", $this->payload($orden, $orden->patient_id, [$this->type->id, $this->otherType->id]))
            ->assertSessionHasErrors('error');
        $this->assertSame([$this->type->id], $orden->fresh()->studyTypes->pluck('id')->all());

        // Los demás datos del renglón sí se editan (los id llegan como texto desde el formulario).
        $this->actingAs($recepcion)->put("/studies/{$orden->id}", $this->payload($orden, $orden->patient_id, [(string) $this->type->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame('Nota ficticia', $orden->fresh()->notes);
    }

    public function test_worklist_no_pasa_a_otro_paciente_una_orden_con_informe_aprobado(): void
    {
        // Aún en revisión, pero con un informe aprobado que el portal ya entrega (results.pdf).
        $orden = $this->study(StudyStatus::EN_REVISION, withResult: false);
        Interpretation::create([
            'study_id' => $orden->id, 'study_type_id' => $this->type->id, 'text' => 'Texto ficticio',
            'is_current' => true, 'version' => 1, 'status' => StudyStatus::APROBADO->value, 'approved_at' => now(),
        ]);

        $this->actingAs($this->recepcion())
            ->put("/studies/{$orden->id}", $this->payload($orden, $this->patient('Otro Ficticio')->id, [$this->type->id]))
            ->assertSessionHasErrors('error');
        $this->assertSame($orden->patient_id, $orden->fresh()->patient_id);
    }

    public function test_worklist_si_corrige_el_paciente_de_una_orden_en_proceso(): void
    {
        $recepcion = $this->recepcion();
        $otroPaciente = $this->patient('Otro Ficticio')->id;

        // En proceso con resultados capturados, sin entregar ni informe aprobado: recepción corrige.
        $enProceso = $this->study(StudyStatus::EN_PROCESO);
        $this->actingAs($recepcion)->put("/studies/{$enProceso->id}", $this->payload($enProceso, $otroPaciente, [$this->type->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($otroPaciente, $enProceso->fresh()->patient_id);

        // Informe reemplazado (ya no vigente) no cuenta como entregado.
        $enRevision = $this->study(StudyStatus::EN_REVISION, withResult: false);
        Interpretation::create([
            'study_id' => $enRevision->id, 'study_type_id' => $this->type->id, 'text' => 'Versión vieja ficticia',
            'is_current' => null, 'version' => 1, 'status' => StudyStatus::APROBADO->value, 'approved_at' => now(),
        ]);
        $this->actingAs($recepcion)->put("/studies/{$enRevision->id}", $this->payload($enRevision, $otroPaciente, [$this->type->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($otroPaciente, $enRevision->fresh()->patient_id);
    }

    // --- Adjuntos del expediente: el tipo lo decide el servidor ----------------------------------

    public function test_adjunto_del_expediente_guarda_el_tipo_detectado_y_no_el_declarado(): void
    {
        Storage::fake(config('filesystems.uploads_disk'));
        $patient = $this->patient('Adjunto Ficticio');
        $tmp = tempnam(sys_get_temp_dir(), 'lis-adj-');
        file_put_contents($tmp, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");

        try {
            // PDF real que el navegador declara como text/html: se servía después con ese Content-Type.
            $this->actingAs($this->recepcion())
                ->post("/patients/{$patient->id}/files", [
                    'kind' => array_key_first(ClinicalFile::KINDS), 'title' => 'Adjunto ficticio',
                    'file' => new UploadedFile($tmp, 'informe.pdf', 'text/html', null, true),
                ])->assertSessionHasNoErrors();
        } finally {
            @unlink($tmp);
        }

        $file = ClinicalFile::where('patient_id', $patient->id)->sole();
        $this->assertSame('application/pdf', $file->mime);

        $this->get(route('expediente.files.download', ['id' => $file->id], false))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}

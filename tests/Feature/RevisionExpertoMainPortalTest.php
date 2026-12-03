<?php

namespace Tests\Feature;

use App\Enums\StudyStatus;
use App\Models\Analyte;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\ResultToken;
use App\Models\Study;
use App\Models\StudyType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Arreglos de la revisión experta del 2026-11-23 (rama de la demo, commits 9522c47 y 16181f3)
 * llevados a main: portal del paciente (fijación de sesión y datos de más) y rutas `/storage` del
 * framework sobre el disco de los PDF. Cada prueba repite la petición que disparaba el defecto en
 * main. Datos ficticios.
 */
class RevisionExpertoMainPortalTest extends TestCase
{
    use RefreshDatabase;

    private function study(StudyStatus $status = StudyStatus::PARA_ENTREGA): Study
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Sucursal Ficticia']);
        $payer = DB::table('payers')->insertGetId(['name' => 'Pagador Ficticio', 'active' => true]);
        $patient = Patient::create([
            'first_name' => 'Paciente', 'paternal_last_name' => 'Ficticio', 'gender' => 'F',
            'birth_date' => '1990-01-01', 'state' => 'Estado Ficticio', 'municipality' => 'Municipio Ficticio',
            'phone_primary' => '5550000000', 'email' => 'paciente.ficticio@example.test',
        ]);

        return Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branch, 'payer_id' => $payer,
            'study_date' => now(), 'status' => $status,
        ]);
    }

    private function studyType(Study $study, string $name): StudyType
    {
        $area = LabArea::firstOrCreate(['code' => 'HEM'], ['name' => 'Hematología']);
        $type = StudyType::create(['lab_area_id' => $area->id, 'name' => $name, 'is_interpretable' => true, 'active' => true]);
        $study->studyTypes()->attach($type->id);

        return $type;
    }

    // --- Portal del paciente: fijación de sesión ------------------------------------------------

    public function test_canjear_el_enlace_del_paciente_cambia_el_identificador_de_sesion(): void
    {
        $study = $this->study();
        $token = ResultToken::issueFor($study);
        $fijado = str_repeat('a', 40); // identificador que un tercero le habría fijado al paciente

        $this->withCookie(config('session.cookie'), $fijado)
            ->get('/resultados/ver/'.$token->token)
            ->assertRedirect(route('results.dashboard'));

        $this->assertSame($study->patient_id, session('patient_auth_id'));
        $this->assertNotSame($fijado, session()->getId(), 'La sesión del paciente siguió con el identificador fijado.');
    }

    // --- Portal del paciente: solo lo que pinta el tablero ----------------------------------------

    public function test_portal_del_paciente_no_recibe_notas_internas_ni_datos_de_la_orden(): void
    {
        $study = $this->study();
        $type = $this->studyType($study, 'Biometría Ficticia');
        $analyte = Analyte::create(['study_type_id' => $type->id, 'name' => 'Hemoglobina', 'loinc_code' => '718-7',
            'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true]);
        Result::recordForStudy($study, $analyte->id, ['value_num' => 14.0, 'unit_ucum' => 'g/dL']);
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $type->id, 'text' => 'Texto ficticio del informe aprobado',
            'is_current' => true, 'version' => 1, 'status' => StudyStatus::APROBADO->value, 'approved_at' => now(),
        ]);
        $study->update(['notes' => 'Nota interna ficticia de recepción', 'delivered_to' => 'Familiar ficticio']);

        $this->withSession(['patient_auth_id' => $study->patient_id])
            ->get('/resultados/dashboard')
            ->assertOk()
            ->assertDontSee('Nota interna ficticia')
            ->assertDontSee('Familiar ficticio')
            ->assertDontSee('Texto ficticio del informe')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('studies', 1)
                ->where('studies.0.id', $study->id)
                ->where('studies.0.has_analyte_results', true)
                ->where('studies.0.study_types.0.name', 'Biometría Ficticia')
                ->where('studies.0.branch.name', 'Sucursal Ficticia')
                ->has('studies.0.interpretations', 1)
                ->missing('studies.0.interpretations.0.text')
                ->missing('studies.0.notes')
                ->missing('studies.0.delivered_to')
                ->missing('studies.0.doctor_id')
                ->missing('studies.0.payer_id')
                ->missing('studies.0.technician_id')
                ->etc());
    }

    public function test_portal_no_lista_un_informe_reemplazado_que_ya_no_se_puede_bajar(): void
    {
        $study = $this->study(StudyStatus::EN_REVISION);
        $type = $this->studyType($study, 'Química Ficticia');
        // Versión 1 aprobada y luego reemplazada; la 2 sigue en revisión.
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $type->id, 'text' => 'Versión uno ficticia',
            'is_current' => null, 'version' => 1, 'status' => StudyStatus::APROBADO->value, 'approved_at' => now(),
        ]);
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $type->id, 'text' => 'Versión dos ficticia',
            'is_current' => true, 'version' => 2, 'status' => StudyStatus::EN_REVISION->value,
        ]);

        $this->withSession(['patient_auth_id' => $study->patient_id])
            ->get('/resultados/dashboard')
            ->assertOk()
            ->assertDontSee('Versión uno ficticia')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('studies.0.interpretations', 0)->etc());

        // Coincide con la descarga: el informe vigente no está aprobado.
        $this->withSession(['patient_auth_id' => $study->patient_id])
            ->get(route('results.pdf', ['studyId' => $study->id], false))
            ->assertNotFound();
    }

    // --- Disco de los PDF sin rutas /storage del framework ----------------------------------------

    public function test_el_disco_local_no_publica_rutas_storage(): void
    {
        // Con `serve` en true Laravel registraba GET y PUT /storage/{path} (con URL firmada) sobre el
        // disco de los adjuntos y PDF de pacientes. Nadie genera esas URL.
        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.local.upload'));

        $this->get('/storage/expedientes/1/adjunto.pdf')->assertNotFound();
        $this->put('/storage/expedientes/1/adjunto.pdf')->assertNotFound();
    }
}

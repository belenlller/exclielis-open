<?php

namespace Tests\Feature;

use App\Enums\ResultFlag;
use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cableado de la captura: `Result::recordForStudy()` deriva
 * los insumos de la bandera (sexo/edad) del PACIENTE del estudio al momento de medir y
 * sella quién capturó (`entered_by`), sin duplicar el mapa sexo→rango en el controlador.
 *
 * Fija tres verdades del cableado:
 *   1. `Patient::sexCode()` normaliza el campo heterogéneo `gender` ('M'/'Masculino'/
 *      'F'/'Femenino'/'Otro') a 'M'/'F'/'any' — nunca fabrica sexo;
 *   2. la edad se captura EN DÍAS AL MOMENTO DE MEDIR (no la de hoy), para que la
 *      bandera histórica sea reproducible aunque el paciente se corrija después;
 *   3. `entered_by` queda cableado al usuario que captura y la bandera derivada
 *      coincide con el rango resuelto (nunca se cachea).
 */
class ResultCaptureWiringTest extends TestCase
{
    use RefreshDatabase;

    private function makeAnalyte(): Analyte
    {
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true, 'active' => true,
        ]);

        return Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Hemoglobina',
            'loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true,
        ]);
    }

    private function makeStudyFor(Patient $patient): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        return Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);
    }

    private function patient(array $attrs = []): Patient
    {
        return Patient::create(array_merge([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'birth_date' => '1990-01-01', 'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000',
        ], $attrs));
    }

    public function test_sexcode_normaliza_el_campo_gender_heterogeneo(): void
    {
        // El clon convive con códigos ('M'/'F'/'O') y texto ('Masculino'/…): se
        // normaliza por la inicial; cualquier otra cosa → 'any' (no se fabrica sexo).
        $casos = [
            'M' => 'M', 'F' => 'F',
            'Masculino' => 'M', 'Femenino' => 'F',
            'Otro' => 'any', 'O' => 'any', '' => 'any',
        ];

        foreach ($casos as $gender => $expected) {
            $this->assertSame(
                $expected,
                (new Patient(['gender' => $gender]))->sexCode(),
                "gender '{$gender}' debería mapear a '{$expected}'."
            );
        }

        // gender ausente/null también cae en el neutro.
        $this->assertSame('any', (new Patient())->sexCode());
    }

    public function test_ageindaysat_usa_la_fecha_de_medicion_no_la_de_hoy(): void
    {
        $patient = $this->patient(['birth_date' => '2000-01-01']);

        // Edad al 2000-01-11 = 10 días; la de hoy sería muchísimo mayor.
        $this->assertSame(10, $patient->ageInDaysAt(Carbon::parse('2000-01-11')));

        // Sin birth_date la edad es desconocida (null honesto, no 0) — camino defensivo
        // aunque el esquema exija birth_date en pacientes persistidos.
        $this->assertNull((new Patient())->ageInDaysAt(Carbon::now()));
    }

    public function test_recordforstudy_deriva_sexo_edad_del_paciente_y_sella_entered_by(): void
    {
        $patient = $this->patient(['gender' => 'Masculino', 'birth_date' => '1990-01-01']);
        $study = $this->makeStudyFor($patient);
        $analyte = $this->makeAnalyte();
        $tecnico = User::create([
            'name' => 'Tec Uno', 'email' => 'tec@lis.test',
            'password' => bcrypt('x'), 'role' => UserRole::TECNICO, 'active' => true,
        ]);

        // Rango masculino adulto [13.5, 17.5]: un valor de 13.0 debe salir BAJO.
        $analyte->referenceRanges()->create([
            'sex' => 'M', 'unit_ucum' => 'g/dL', 'low' => 13.5, 'high' => 17.5,
            'age_min_days' => 6570, 'active' => true,
        ]);

        $measuredAt = Carbon::parse('2026-01-01 09:00:00');
        $result = Result::recordForStudy($study, $analyte->id, [
            'value_num' => 13.0, 'unit_ucum' => 'g/dL',
        ], $tecnico, $measuredAt);

        // Sexo/edad tomados del expediente al medir (no del cliente).
        $this->assertSame('M', $result->sex, 'sex se deriva de gender del paciente.');
        $expectedAge = $patient->ageInDaysAt($measuredAt);
        $this->assertSame($expectedAge, $result->age_days, 'age_days se captura al momento de medir.');
        $this->assertSame($tecnico->id, $result->entered_by, 'entered_by queda cableado al capturista.');
        $this->assertTrue($measuredAt->equalTo($result->measured_at));

        // La bandera se deriva del rango resuelto con esos insumos, no se cachea.
        $this->assertSame(ResultFlag::LOW, $result->flag());
    }

    public function test_recordforstudy_ignora_sexo_edad_provistos_por_el_cliente(): void
    {
        // El capturista pone el VALOR; el sistema fija sexo/edad desde el expediente.
        // Aunque el payload intente inyectar sex/age_days, el derivado gana.
        $patient = $this->patient(['gender' => 'Femenino', 'birth_date' => '1990-01-01']);
        $study = $this->makeStudyFor($patient);
        $analyte = $this->makeAnalyte();

        $measuredAt = Carbon::parse('2026-01-01 09:00:00');
        $result = Result::recordForStudy($study, $analyte->id, [
            'value_num' => 14.0, 'unit_ucum' => 'g/dL',
            'sex' => 'M', 'age_days' => 1, // intento de inyección desde el cliente
        ], null, $measuredAt);

        $this->assertSame('F', $result->sex, 'El sexo lo fija el expediente, no el payload.');
        $this->assertSame($patient->ageInDaysAt($measuredAt), $result->age_days, 'La edad la fija el expediente.');
        $this->assertNull($result->entered_by, 'Sin usuario, entered_by queda null (baja/auto).');
    }
}

<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserPinnedPatient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * El pin de pacientes es PERSONAL (patrón transversal EXCLIE).
 *
 * Estos tests anclan la regla de seguridad estructural: un usuario solo puede
 * fijar/desfijar por sí mismo (sin IDOR). El usuario A NUNCA puede quitar el pin
 * del usuario B, ni ver los fijados de B en su listado.
 */
class PinnedPatientOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private int $userSeq = 0;

    /**
     * Crea un usuario directo (sin el UserFactory heredado del RIS de origen, que asume
     * columnas ausentes en el esquema del clon).
     */
    private function makeUser(): User
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $this->userSeq++;

        // Rol RECEPCION: tiene el gate `ver-pacientes` (matriz de permisos por rol),
        // el mismo que abre el expediente al que navega el atajo del pin.
        return User::create([
            'name' => "Recepción {$this->userSeq}",
            'email' => "recepcion{$this->userSeq}@prueba.test",
            'password' => 'secret',
            'role' => UserRole::RECEPCION,
            'branch_id' => $branchId,
            'active' => true,
        ]);
    }

    private function makePatient(string $name = 'Ana'): Patient
    {
        return Patient::create([
            'first_name' => $name,
            'paternal_last_name' => 'Prueba',
            'birth_date' => '1990-01-01',
            'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000',
        ]);
    }

    public function test_un_usuario_puede_fijar_y_listar_su_paciente(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $this->actingAs($user)
            ->post(route('pinned-patients.store', $patient), ['status' => 'Critico'])
            ->assertRedirect();

        $this->assertDatabaseHas('user_pinned_patients', [
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'status' => 'Critico',
        ]);

        $res = $this->actingAs($user)->getJson(route('pinned-patients.index'));
        $res->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('patients.0.patient_id', $patient->id)
            ->assertJsonPath('patients.0.color', 'rose'); // Critico → rose, resuelto en backend
    }

    public function test_fijar_dos_veces_es_idempotente(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $this->actingAs($user)->post(route('pinned-patients.store', $patient));
        $this->actingAs($user)->post(route('pinned-patients.store', $patient));

        // El unique(user_id, patient_id) + firstOrCreate garantiza una sola fila.
        $this->assertEquals(1, UserPinnedPatient::where('user_id', $user->id)
            ->where('patient_id', $patient->id)->count());
    }

    public function test_un_usuario_no_puede_desfijar_por_otro(): void
    {
        $owner = $this->makeUser();
        $intruso = $this->makeUser();
        $patient = $this->makePatient();

        $pin = UserPinnedPatient::create([
            'user_id' => $owner->id,
            'patient_id' => $patient->id,
            'status' => 'Nuevo',
        ]);

        // El intruso intenta borrar el pin ajeno → 403, y el pin sobrevive.
        $this->actingAs($intruso)
            ->delete(route('pinned-patients.destroy', $pin))
            ->assertForbidden();

        $this->assertDatabaseHas('user_pinned_patients', ['id' => $pin->id]);

        // El dueño sí puede quitarlo.
        $this->actingAs($owner)
            ->delete(route('pinned-patients.destroy', $pin))
            ->assertRedirect();

        $this->assertDatabaseMissing('user_pinned_patients', ['id' => $pin->id]);
    }

    public function test_el_listado_de_pacientes_expone_pinnedPins_solo_del_usuario(): void
    {
        $owner = $this->makeUser();
        $intruso = $this->makeUser();
        $patient = $this->makePatient();

        $pin = UserPinnedPatient::create([
            'user_id' => $owner->id,
            'patient_id' => $patient->id,
            'status' => 'Nuevo',
        ]);

        // El dueño ve su pin en el mapa que alimenta el botón toggle de la lista.
        $this->actingAs($owner)->get(route('patients.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where("pinnedPins.{$patient->id}", $pin->id));

        // Un tercero NO ve el pin ajeno en su propia lista (sin fuga entre usuarios).
        $this->actingAs($intruso)->get(route('patients.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('pinnedPins', []));
    }

    public function test_el_listado_solo_muestra_los_fijados_del_usuario(): void
    {
        $userA = $this->makeUser();
        $userB = $this->makeUser();
        $patientA = $this->makePatient('Ana');
        $patientB = $this->makePatient('Beto');

        UserPinnedPatient::create(['user_id' => $userA->id, 'patient_id' => $patientA->id]);
        UserPinnedPatient::create(['user_id' => $userB->id, 'patient_id' => $patientB->id]);

        $this->actingAs($userA)->getJson(route('pinned-patients.index'))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('patients.0.patient_id', $patientA->id);
    }
}

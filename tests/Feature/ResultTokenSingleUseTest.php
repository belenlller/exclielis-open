<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\ResultToken;
use App\Models\Study;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * El magic-link de resultados debe ser un-solo-uso REAL.
 *
 * El clon heredó del RIS de origen un `ResultToken` que LEÍA `used_at` (isValid/scope) pero
 * nunca lo ESCRIBÍA: el enlace servía el PHI del paciente cuantas veces se abriera
 * dentro del TTL. Estos tests anclan que el token se sella al canjearse y que un
 * segundo canje se rechaza (contra el marco transversal #3 y NOM-024 control de acceso).
 */
class ResultTokenSingleUseTest extends TestCase
{
    use RefreshDatabase;

    /** Arma el grafo mínimo (branch → payer → patient → study) para un token canjeable. */
    private function makeStudy(): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $patient = Patient::create([
            'first_name' => 'Ana',
            'paternal_last_name' => 'Prueba',
            'birth_date' => '1990-01-01',
            'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000',
        ]);

        return Study::create([
            'patient_id' => $patient->id,
            'branch_id' => $branchId,
            'payer_id' => $payerId,
            'study_date' => now(),
        ]);
    }

    private function issueToken(Study $study): ResultToken
    {
        return ResultToken::create([
            'study_id' => $study->id,
            'token' => Str::random(40),
            'expires_at' => now()->addHours(72),
        ]);
    }

    public function test_canjear_el_token_sella_used_at_y_abre_la_sesion(): void
    {
        $study = $this->makeStudy();
        $token = $this->issueToken($study);

        $this->assertNull($token->used_at, 'El token nace sin canjear.');

        $response = $this->get(route('results.token', ['token' => $token->token]));

        $response->assertRedirect(route('results.dashboard'));
        $this->assertNotNull($token->fresh()->used_at, 'Tras el canje, used_at debe quedar sellado.');
        $this->assertEquals($study->patient_id, session('patient_auth_id'));
    }

    public function test_el_segundo_canje_del_mismo_token_se_rechaza(): void
    {
        $study = $this->makeStudy();
        $token = $this->issueToken($study);

        // Primer canje: válido.
        $this->get(route('results.token', ['token' => $token->token]))
            ->assertRedirect(route('results.dashboard'));

        // Simula un visitante nuevo (sin sesión de portal) reusando el MISMO enlace.
        session()->forget(['patient_auth_id', 'highlight_study_id']);

        $response = $this->get(route('results.token', ['token' => $token->token]));

        $response->assertRedirect(route('results.portal'));
        $response->assertSessionHas('error');
        $this->assertNull(session('patient_auth_id'), 'El reuso NO debe abrir sesión.');
    }

    public function test_markasused_es_atomico_solo_uno_gana(): void
    {
        $study = $this->makeStudy();
        $token = $this->issueToken($study);

        // Dos instancias del mismo registro (dos peticiones concurrentes).
        $a = ResultToken::find($token->id);
        $b = ResultToken::find($token->id);

        $this->assertTrue($a->markAsUsed(), 'La primera llamada consume el token.');
        $this->assertFalse($b->markAsUsed(), 'La segunda llamada NO puede reconsumirlo.');
    }
}

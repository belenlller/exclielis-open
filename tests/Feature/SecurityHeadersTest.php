<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\ResultToken;
use App\Models\Study;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Cabeceras de seguridad HTTP en el grupo `web`.
 *
 * Se comprueban en `/login` (staff) y en el canje del magic-link del portal del paciente
 * (`/resultados/ver/{token}`, la superficie con PHI). Si se quita `SecurityHeaders` del
 * grupo `web` en `bootstrap/app.php`, estos tests fallan (mutación).
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    /**
     * En el portal `/resultados*` la ruta endurece `Referrer-Policy` a `no-referrer`
     * (`portal.secure`) y `SecurityHeaders` la respeta; en el resto queda la del grupo `web`.
     */
    private function assertBaseHeaders(TestResponse $response, string $referrerPolicy = 'strict-origin-when-cross-origin'): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', $referrerPolicy);
    }

    /** Grafo mínimo (branch → payer → patient → study) + token canjeable. */
    private function issueToken(): ResultToken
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

        $study = Study::create([
            'patient_id' => $patient->id,
            'branch_id' => $branchId,
            'payer_id' => $payerId,
            'study_date' => now(),
        ]);

        return ResultToken::create([
            'study_id' => $study->id,
            'token' => Str::random(40),
            'expires_at' => now()->addHours(72),
        ]);
    }

    public function test_login_emite_las_cabeceras_y_sin_https_no_emite_hsts(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $this->assertBaseHeaders($response);
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_login_bajo_https_emite_hsts(): void
    {
        $response = $this->get('https://localhost/login');

        $response->assertOk();
        $this->assertBaseHeaders($response);
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_el_magic_link_del_portal_emite_las_cabeceras(): void
    {
        $token = $this->issueToken();

        $response = $this->get(route('results.token', ['token' => $token->token]));

        $response->assertRedirect(route('results.dashboard'));
        $this->assertBaseHeaders($response, 'no-referrer');
    }

    public function test_la_entrada_publica_del_portal_emite_las_cabeceras(): void
    {
        $response = $this->get(route('results.portal'));

        $response->assertOk();
        $this->assertBaseHeaders($response, 'no-referrer');
    }
}

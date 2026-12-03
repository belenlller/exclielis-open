<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cada ruta con freno (`throttle`) cuenta sus propias peticiones (revisión 2026-11-25).
 *
 * `throttle:N,M` sin nombre arma su llave solo con el usuario o con «dominio de la ruta | IP»
 * (`ThrottleRequests::resolveRequestSignature`), sin nada de la ruta. Así, las tres rutas públicas con
 * freno compartían un solo contador por IP: tres solicitudes de «olvidé mi contraseña» dejaban sin cupo
 * la solicitud de enlace del portal, y seis bloqueaban el restablecimiento. Cada prueba repite esa
 * secuencia desde una misma IP. Datos ficticios.
 */
class ThrottleCountersTest extends TestCase
{
    use RefreshDatabase;

    private function forgot(): \Illuminate\Testing\TestResponse
    {
        return $this->post('/forgot-password', ['email' => 'nadie@lab.test']);
    }

    private function reset(): \Illuminate\Testing\TestResponse
    {
        return $this->post('/reset-password', [
            'token' => 'token-ficticio', 'email' => 'nadie@lab.test',
            'password' => 'clave-ficticia-123', 'password_confirmation' => 'clave-ficticia-123',
        ]);
    }

    private function requestLink(): \Illuminate\Testing\TestResponse
    {
        return $this->post('/resultados/solicitar-enlace', ['email' => 'nadie@lab.test']);
    }

    public function test_olvide_mi_contrasena_no_agota_la_solicitud_de_enlace_del_portal(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertNotSame(429, $this->forgot()->status());
        }

        $this->assertNotSame(429, $this->requestLink()->status(), 'La solicitud de enlace usó el cupo de otra ruta.');
    }

    public function test_olvide_mi_contrasena_no_agota_el_restablecimiento(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->assertNotSame(429, $this->forgot()->status());
        }

        $this->assertNotSame(429, $this->reset()->status(), 'El restablecimiento usó el cupo de otra ruta.');
    }

    public function test_el_portal_no_agota_olvide_mi_contrasena(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertNotSame(429, $this->requestLink()->status());
        }
        $this->requestLink()->assertStatus(429);

        // Tres más en «olvidé mi contraseña» darían 6 en un contador compartido.
        for ($i = 0; $i < 6; $i++) {
            $this->assertNotSame(429, $this->forgot()->status(), "Intento {$i} frenado por el cupo del portal.");
        }
    }

    public function test_cada_ruta_conserva_su_propio_limite(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertNotSame(429, $this->requestLink()->status());
        }
        $this->requestLink()->assertStatus(429);

        for ($i = 0; $i < 6; $i++) {
            $this->assertNotSame(429, $this->forgot()->status());
        }
        $this->forgot()->assertStatus(429);

        for ($i = 0; $i < 6; $i++) {
            $this->assertNotSame(429, $this->reset()->status());
        }
        $this->reset()->assertStatus(429);
    }

    public function test_el_limite_es_por_ip(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10']);
        for ($i = 0; $i < 3; $i++) {
            $this->assertNotSame(429, $this->requestLink()->status());
        }
        $this->requestLink()->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.11']);
        $this->assertNotSame(429, $this->requestLink()->status());
    }
}

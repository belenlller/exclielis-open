<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\TrustedProxies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Proxies de confianza (revisión 2026-11-25).
 *
 * Con `trustProxies(at: '*')` la app tomaba como proxy a quien fuera, así que un `X-Forwarded-For`
 * inventado cambiaba `ip()` (y con él el freno del login y la bitácora) y un `X-Forwarded-Proto`,
 * `-Host`, `-Port` o `-Prefix` cambiaban el esquema y las URL. Ahora, por omisión, no se confía en
 * ningún proxy; con `TRUSTED_PROXIES` se confía solo en esas IP y solo en sus cabeceras
 * `X-Forwarded-For` y `X-Forwarded-Proto`. IP de documentación (RFC 5737) y datos ficticios.
 */
class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENTE = '198.51.100.7';

    private const PROXY = '10.0.0.5';

    private const IP_REAL = '203.0.113.50';

    /** Cabeceras que un cliente puede inventar. */
    private function cabecerasFalsas(string $for = '203.0.113.99'): array
    {
        return [
            'X-Forwarded-For' => $for,
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'evil.example',
            'X-Forwarded-Port' => '8443',
            'X-Forwarded-Prefix' => '/evil',
        ];
    }

    private function ultimaIp(string $accion): ?string
    {
        return AuditLog::where('action', $accion)->latest('id')->value('ip_address');
    }

    /** Redirección de invitado a la entrada: su `Location` se arma con el esquema, host, puerto y prefijo que ve la app. */
    private function redireccionDeInvitado(): array
    {
        $location = $this->get('http://localhost/main')->assertRedirect()->headers->get('Location');

        return parse_url($location) + ['port' => null, 'path' => '/'];
    }

    public function test_por_omision_no_se_confia_en_ningun_proxy(): void
    {
        $this->assertSame([], config('trustedproxy.proxies'));
    }

    public function test_trusted_proxies_acepta_ip_y_cidr_y_descarta_cualquier_origen(): void
    {
        $this->assertSame([], TrustedProxies::fromEnv(null));
        $this->assertSame([], TrustedProxies::fromEnv(''));
        $this->assertSame([], TrustedProxies::fromEnv(true));
        $this->assertSame(['10.0.0.5', '10.0.1.0/24'], TrustedProxies::fromEnv(' 10.0.0.5 , 10.0.1.0/24 ,'));
        // `*`, `**` y `REMOTE_ADDR` confían en cualquier origen: se descartan.
        $this->assertSame([], TrustedProxies::fromEnv('*'));
        $this->assertSame([], TrustedProxies::fromEnv('**'));
        $this->assertSame(['10.0.0.5'], TrustedProxies::fromEnv('10.0.0.5,REMOTE_ADDR,remote_addr,*'));
    }

    public function test_trusted_proxies_con_comodin_no_confia_en_nadie(): void
    {
        config(['trustedproxy.proxies' => TrustedProxies::fromEnv('*')]);

        $this->withServerVariables(['REMOTE_ADDR' => self::CLIENTE])
            ->withHeader('X-Forwarded-For', self::IP_REAL)
            ->post('http://localhost/forgot-password', ['email' => 'nadie@lab.test']);

        $this->assertSame(self::CLIENTE, $this->ultimaIp('PASSWORD_RESET_REQUESTED'));
    }

    public function test_desde_un_origen_no_confiable_las_cabeceras_falsas_no_cambian_ip_esquema_ni_host(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::CLIENTE])->withHeaders($this->cabecerasFalsas());

        $this->post('http://localhost/forgot-password', ['email' => 'nadie@lab.test']);
        $this->assertSame(self::CLIENTE, $this->ultimaIp('PASSWORD_RESET_REQUESTED'));

        // `X-Forwarded-Proto: https` no vuelve segura una petición http (sin HSTS).
        $this->get('http://localhost/login')->assertOk()->assertHeaderMissing('Strict-Transport-Security');

        $url = $this->redireccionDeInvitado();
        $this->assertSame('localhost', $url['host']);
        $this->assertNull($url['port']);
        $this->assertStringNotContainsString('evil', $url['path']);
    }

    public function test_x_forwarded_for_rotando_no_evade_el_freno_del_login(): void
    {
        User::create(['name' => 'Usuario Ficticio', 'email' => 'frenado@lab.test', 'password' => bcrypt('clave-buena-ficticia'),
            'role' => UserRole::RECEPCION, 'active' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => self::CLIENTE]);

        for ($i = 1; $i <= 5; $i++) {
            $this->withHeader('X-Forwarded-For', "203.0.113.{$i}")
                ->post('/login', ['email' => 'frenado@lab.test', 'password' => 'mala'])
                ->assertSessionHasErrors('email');
        }

        // El sexto intento llega frenado aunque traiga la contraseña buena y otra IP inventada.
        $this->withHeader('X-Forwarded-For', '203.0.113.6')
            ->post('/login', ['email' => 'frenado@lab.test', 'password' => 'clave-buena-ficticia'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_log', ['action' => 'LOGIN_THROTTLED', 'ip_address' => self::CLIENTE]);
        $this->assertSame([self::CLIENTE], AuditLog::where('action', 'LOGIN_FAILED')->distinct()->pluck('ip_address')->all());
    }

    public function test_x_forwarded_for_rotando_no_evade_el_freno_del_portal(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::CLIENTE]);

        for ($i = 1; $i <= 3; $i++) {
            $this->withHeader('X-Forwarded-For', "203.0.113.{$i}")
                ->post('/resultados/solicitar-enlace', ['email' => 'nadie@lab.test'])
                ->assertRedirect();
        }

        $this->withHeader('X-Forwarded-For', '203.0.113.4')
            ->post('/resultados/solicitar-enlace', ['email' => 'nadie@lab.test'])
            ->assertStatus(429);
    }

    public function test_desde_el_proxy_de_confianza_se_usan_su_x_forwarded_for_y_su_esquema(): void
    {
        config(['trustedproxy.proxies' => self::PROXY]);
        $this->withServerVariables(['REMOTE_ADDR' => self::PROXY])->withHeaders($this->cabecerasFalsas(self::IP_REAL));

        $this->post('http://localhost/forgot-password', ['email' => 'nadie@lab.test']);
        $this->assertSame(self::IP_REAL, $this->ultimaIp('PASSWORD_RESET_REQUESTED'));

        // El proxy terminó TLS: la petición cuenta como https y lleva HSTS.
        $this->get('http://localhost/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        // Host, puerto y prefijo no se toman ni del proxy de confianza: el Host manda.
        $url = $this->redireccionDeInvitado();
        $this->assertSame('https', $url['scheme']);
        $this->assertSame('localhost', $url['host']);
        $this->assertNull($url['port']);
        $this->assertStringNotContainsString('evil', $url['path']);
    }

    public function test_desde_el_proxy_de_confianza_no_se_puede_anteponer_otra_ip(): void
    {
        config(['trustedproxy.proxies' => self::PROXY]);

        // El cliente mandó su propio X-Forwarded-For y el proxy agregó la IP real al final.
        $this->withServerVariables(['REMOTE_ADDR' => self::PROXY])
            ->withHeader('X-Forwarded-For', '192.0.2.1, '.self::IP_REAL)
            ->post('http://localhost/forgot-password', ['email' => 'nadie@lab.test']);

        $this->assertSame(self::IP_REAL, $this->ultimaIp('PASSWORD_RESET_REQUESTED'));
    }

    public function test_varios_proxies_separados_por_coma(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.9, '.self::PROXY]);

        $this->withServerVariables(['REMOTE_ADDR' => self::PROXY])
            ->withHeader('X-Forwarded-For', self::IP_REAL)
            ->post('http://localhost/forgot-password', ['email' => 'nadie@lab.test']);

        $this->assertSame(self::IP_REAL, $this->ultimaIp('PASSWORD_RESET_REQUESTED'));
    }
}

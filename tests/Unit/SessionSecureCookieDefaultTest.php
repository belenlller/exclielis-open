<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Revisión 2026-11-23: la cookie de sesión debe salir con `Secure` cuando APP_URL es https aunque el
 * .env no defina SESSION_SECURE_COOKIE (el de la demo no la define). Lee config/session.php tal cual
 * (con la aplicación arrancada, porque el archivo usa storage_path()).
 */
class SessionSecureCookieDefaultTest extends TestCase
{
    private array $backup = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['APP_URL', 'SESSION_SECURE_COOKIE'] as $k) {
            $this->backup[$k] = [$_ENV[$k] ?? null, $_SERVER[$k] ?? null, getenv($k)];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->backup as $k => [$env, $server, $put]) {
            $env === null ? \Illuminate\Support\Arr::forget($_ENV, $k) : $_ENV[$k] = $env;
            $server === null ? \Illuminate\Support\Arr::forget($_SERVER, $k) : $_SERVER[$k] = $server;
            $put === false ? putenv($k) : putenv("{$k}={$put}");
        }
        parent::tearDown();
    }

    private function secureWith(?string $appUrl, ?string $secureFlag): mixed
    {
        foreach (['APP_URL' => $appUrl, 'SESSION_SECURE_COOKIE' => $secureFlag] as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k], $_SERVER[$k]);
                putenv($k);
            } else {
                $_ENV[$k] = $_SERVER[$k] = $v;
                putenv("{$k}={$v}");
            }
        }

        return (require __DIR__.'/../../config/session.php')['secure'];
    }

    public function test_https_sin_variable_marca_secure(): void
    {
        $this->assertTrue($this->secureWith('https://lab.example.test', null));
    }

    public function test_http_local_no_marca_secure(): void
    {
        $this->assertFalse($this->secureWith('http://localhost', null));
    }

    public function test_la_variable_explicita_manda(): void
    {
        $this->assertFalse($this->secureWith('https://lab.example.test', 'false'));
        $this->assertTrue($this->secureWith('http://localhost', 'true'));
    }
}

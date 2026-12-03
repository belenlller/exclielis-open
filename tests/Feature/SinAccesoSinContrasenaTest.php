<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * NADIE ENTRA SIN CONTRASEÑA.
 *
 * Revisión 2026-12-02: con `APP_ENV=local`, el valor de `.env.example`, se registraban tres rutas de
 * depuración que hacían `Auth::login()` como el primer usuario del rol pedido, sin credenciales; una
 * instalación hecha con el README quedaba abierta. Se quitaron. Las rutas que dependen del entorno no se
 * registran en las pruebas (`APP_ENV=testing`), así que esta prueba lee el código: falla si vuelve una de
 * esas rutas o cualquier inicio de sesión por código fuera del login con contraseña (`Auth::attempt`).
 */
class SinAccesoSinContrasenaTest extends TestCase
{
    /** Formas de abrir una sesión sin pasar por la contraseña. */
    private const INICIO_POR_CODIGO = '/(Auth::|auth\(\)->|guard\([^)]*\)->)(login|loginUsingId|onceUsingId)\s*\(/';

    public function test_las_rutas_de_depuracion_no_existen_en_ningun_entorno(): void
    {
        $rutas = (string) file_get_contents(base_path('routes/web.php'));

        foreach (['/test-dashboard', '/test-agenda', '/test-reports'] as $uri) {
            $this->assertStringNotContainsString("'{$uri}'", $rutas);
        }
        $this->assertDoesNotMatchRegularExpression('/environment\(\s*[\'"]local[\'"]\s*\)/', $rutas,
            'Una ruta registrada solo con APP_ENV=local queda abierta en cualquier instalación hecha con la plantilla.');
    }

    public function test_ninguna_ruta_ni_clase_inicia_sesion_por_codigo(): void
    {
        $hallazgos = [];

        foreach (['app', 'routes', 'bootstrap', 'config'] as $carpeta) {
            $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($carpeta), FilesystemIterator::SKIP_DOTS));
            foreach ($archivos as $archivo) {
                $ruta = $archivo->getPathname();
                if ($archivo->getExtension() !== 'php' || str_starts_with($ruta, base_path('bootstrap/cache'))) {
                    continue;
                }
                if (preg_match(self::INICIO_POR_CODIGO, (string) file_get_contents($ruta))) {
                    $hallazgos[] = substr($ruta, strlen(base_path()) + 1);
                }
            }
        }

        $this->assertSame([], $hallazgos, implode("\n", array_merge(
            ['Inicio de sesión sin contraseña en:'],
            array_map(fn ($h) => "  · {$h}", $hallazgos),
            ['', 'Las cuentas entran por /login (Auth::attempt). Para probar un perfil, usa las cuentas de demostración.'],
        )));
    }
}

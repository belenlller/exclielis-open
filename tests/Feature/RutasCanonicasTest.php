<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * CADA PANTALLA TIENE UNA SOLA DIRECCIÓN.
 *
 * Las direcciones alternas que imitaban las de un sistema anterior (rutas con nombre `*.legacy`,
 * como `/finanzas/cheques` o `/mk/ver/slug/{slug}`) se quitaron: una instalación nueva no tiene
 * enlaces viejos que conservar, y cada alias es una ruta más que proteger. Esta prueba falla si
 * vuelve un alias y si falta alguna de las rutas que los sustituyen.
 */
class RutasCanonicasTest extends TestCase
{
    public function test_no_hay_rutas_alias_de_un_sistema_anterior(): void
    {
        $alias = [];
        foreach (Route::getRoutes() as $ruta) {
            if (str_ends_with((string) $ruta->getName(), '.legacy')) {
                $alias[] = $ruta->getName().' ('.$ruta->uri().')';
            }
        }

        $this->assertSame([], $alias, 'Rutas alias que no deben volver: '.implode(', ', $alias));
    }

    public function test_las_rutas_que_sustituyen_a_los_alias_siguen_registradas(): void
    {
        $esperadas = [
            'interpretations.index' => 'interpretations',
            'catalogs.services' => 'servicios',
            'finances.index' => 'finances',
            'reports.index' => 'reports',
            'ai-credits.index' => 'ai-credits',
            'patients.index' => 'patients',
            'patients.history' => 'patients/history',
            'marketing.index' => 'marketing',
            'marketing.public' => 'mk/ver/{slug}',
        ];

        foreach ($esperadas as $nombre => $uri) {
            $ruta = Route::getRoutes()->getByName($nombre);
            $this->assertNotNull($ruta, "Falta la ruta {$nombre}.");
            $this->assertSame($uri, $ruta->uri(), "La ruta {$nombre} cambió de dirección.");
        }
    }
}

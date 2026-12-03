<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras del portal del paciente `/resultados*` (alias `portal.secure`).
 *
 * Las respuestas del portal llevan PHI (dashboard, PDF de resultados) o la abren (canje del token):
 * - no-store: el navegador no guarda la respuesta; en un equipo compartido (sala de espera,
 *   cibercafé) el dashboard y el PDF no quedan en caché ni en el «atrás» tras `/resultados/logout`.
 *   El default de Symfony (`no-cache, private`) sí permite guardarla.
 * - noindex: un enlace de resultados nunca debe quedar indexable.
 * - no-referrer: la URL con el token no viaja a ningún otro origen.
 *
 * Es middleware de ruta, así que corre por dentro de `SecurityHeaders` (grupo `web`): este fija
 * `Referrer-Policy` primero y aquel lo respeta, porque no pisa lo que la ruta ya puso.
 */
class PortalSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}

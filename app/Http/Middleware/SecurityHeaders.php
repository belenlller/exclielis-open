<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad HTTP de todo el grupo `web`.
 *
 * Se cierra antes del primer despliegue para que el servicio nazca con ellas:
 * - nosniff: el navegador no reinterpreta adjuntos/PDF de resultados como HTML/JS.
 * - DENY: ninguna página (portal con PHI incluido) se puede incrustar en un iframe ajeno
 *   (clickjacking). La app no incrusta páginas propias, así que no hace falta SAMEORIGIN.
 * - Referrer-Policy: la ruta (p. ej. `/resultados/ver/{token}`) no sale hacia otros orígenes.
 * - HSTS solo bajo HTTPS: emitirlo en http local no tiene efecto y confunde.
 *
 * No pisa una cabecera que el controlador ya haya puesto (una ruta puede endurecerla más).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}

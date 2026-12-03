<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxies de confianza (revisión 2026-11-25). Antes `trustProxies(at: '*')`: cualquiera contaba
        // como proxy y un X-Forwarded-For inventado cambiaba `ip()` (frenos de login y portal, bitácora).
        // Ahora ninguno por omisión; la lista sale de TRUSTED_PROXIES (config/trustedproxy.php) y de esos
        // proxies solo se aceptan X-Forwarded-For y X-Forwarded-Proto. Host, puerto y prefijo salen
        // siempre de la propia petición, así que `X-Forwarded-Host`, `-Port` y `-Prefix` no cuentan.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        // El Host se acota aparte: `trustHosts()` solo acepta el host de APP_URL y
        // sus subdominios; cualquier otro responde 400. Laravel lo desactiva en `local` y en tests. Los
        // enlaces que salen por correo o QR no dependen de esto: se arman con App\Support\PublicUrl.
        $middleware->trustHosts();

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            // Cabeceras de seguridad HTTP: nosniff, DENY, Referrer-Policy y HSTS bajo HTTPS.
            \App\Http\Middleware\SecurityHeaders::class,
            // Cuenta desactivada: se le cierra la sesión (revisión 2026-11-23). Va por dentro de Inertia,
            // para que el redireccionamiento salga con el código que Inertia espera, y de SecurityHeaders,
            // para que esa respuesta también lleve las cabeceras.
            \App\Http\Middleware\EnsureUserIsActive::class,
        ]);

        // Alias para gatear rutas que consumen IA por saldo de créditos; `portal.secure` endurece
        // el portal del paciente con PHI: no-store, noindex y Referrer-Policy no-referrer.
        $middleware->alias([
            'ai.balance' => \App\Http\Middleware\CheckAiBalance::class,
            'portal.secure' => \App\Http\Middleware\PortalSecurityHeaders::class,
        ]);

        // El webhook de Stripe llega sin token CSRF; se valida por firma en el controlador.
        $middleware->validateCsrfTokens(except: [
            'stripe/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();

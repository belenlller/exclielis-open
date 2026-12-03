<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta desactivada (`users.active = false`) deja de operar (revisión 2026-11-23).
 *
 * El interruptor «Activo» del catálogo de usuarios no cortaba nada: la cuenta seguía entrando con su
 * contraseña y, con «Recordarme», con una cookie que dura más de un año. El login ya exige `active`
 * (AuthController); este middleware cierra además la sesión que estuviera abierta y, al cerrar,
 * Laravel cambia el `remember_token`, así que la cookie «Recordarme» también deja de servir.
 *
 * Solo `false` explícito cuenta como desactivada: un modelo recién creado en memoria no trae la
 * columna (su valor por defecto en la base es `true`).
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->active === false) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Tu cuenta está desactivada.'], 401)
                : redirect('/')->withErrors(['email' => 'Tu cuenta está desactivada. Consulta a quien administra el sistema.']);
        }

        return $next($request);
    }
}

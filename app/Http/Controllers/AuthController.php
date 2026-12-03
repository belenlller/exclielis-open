<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    /** Intentos fallidos seguidos que se admiten por correo e IP antes de pedir una pausa de un minuto. */
    private const MAX_LOGIN_ATTEMPTS = 5;

    /**
     * Show the login form.
     */
    public function showLoginForm(): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('worklist');
        }

        return Inertia::render('Auth/Login');
    }

    /**
     * Handle authentication attempt.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Freno a la fuerza bruta (revisión 2026-11-23): el login no tenía límite de intentos. Cuenta los
        // fallos por correo e IP y se borra al entrar bien.
        $throttleKey = 'login:'.Str::transliterate(Str::lower($credentials['email'])).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            \App\Models\AuditLog::create([
                'action' => 'LOGIN_THROTTLED',
                'description' => 'Demasiados intentos fallidos de inicio de sesión para el correo: ' . $credentials['email'],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return back()->withErrors([
                'email' => 'Demasiados intentos. Espera '.RateLimiter::availableIn($throttleKey).' segundos y vuelve a intentar.',
            ])->onlyInput('email');
        }

        // Solo cuentas activas: una cuenta desactivada en el catálogo ya no entra (antes sí entraba).
        if (Auth::attempt([...$credentials, 'active' => true], $request->boolean('remember'))) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            // Store audit log for successful login
            \App\Models\AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'LOGIN_SUCCESS',
                'description' => 'Usuario inició sesión exitosamente.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return redirect()->intended('/main');
        }

        RateLimiter::hit($throttleKey, 60);

        // Store audit log for failed login attempt
        \App\Models\AuditLog::create([
            'action' => 'LOGIN_FAILED',
            'description' => 'Intento fallido de inicio de sesión para el correo: ' . $credentials['email'],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->withErrors([
            'email' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ])->onlyInput('email');
    }

    /**
     * Handle logout.
     */
    public function logout(Request $request)
    {
        $userId = Auth::id();

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($userId) {
            \App\Models\AuditLog::create([
                'user_id' => $userId,
                'action' => 'LOGOUT',
                'description' => 'Usuario cerró sesión.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return redirect('/');
    }
}

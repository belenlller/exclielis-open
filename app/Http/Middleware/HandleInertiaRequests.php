<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'role' => $request->user()->role?->value ?? $request->user()->role,
                    // Fuente única de la etiqueta de rol — evita mapas duplicados en Vue.
                    'role_label' => $request->user()->role?->label() ?? 'Personal',
                    'branch_id' => $request->user()->branch_id,
                ] : null,
                // Permisos por rol para ocultar en la UI lo que el usuario no puede hacer.
                // La seguridad real vive en el backend (middleware can: + Gate); esto es solo UX.
                'can' => $request->user() ? [
                    'catalogos' => $request->user()->can('gestionar-catalogos'),
                    'finanzas' => $request->user()->can('ver-finanzas'),
                    'reportes' => $request->user()->can('ver-reportes'),
                    'marketing' => $request->user()->can('gestionar-marketing'),
                    'legales' => $request->user()->can('gestionar-legales'),
                    'inventario' => $request->user()->can('gestionar-inventario'),
                    'capturar_resultado' => $request->user()->can('capturar-resultado'),
                    'cobrar' => $request->user()->can('cobrar'),
                    'aprobar_interpretacion' => $request->user()->can('aprobar-interpretacion'),
                    'todas_sucursales' => $request->user()->can('ver-todas-sucursales'),
                    // Acceso por pantalla (matriz de permisos por rol)
                    'agenda' => $request->user()->can('ver-agenda'),
                    'worklist' => $request->user()->can('ver-worklist'),
                    'pacientes' => $request->user()->can('ver-pacientes'),
                    'interpretaciones' => $request->user()->can('ver-interpretaciones'),
                ] : [],
            ],
            // Identidad de marca white-label — fuente única
            // config/branding.php ← env, expuesta al frontend para que ninguna vista
            // Vue hardcodee al cliente. Neutro por defecto (cae a APP_NAME).
            'branding' => [
                'name' => config('branding.name'),
                'tagline' => config('branding.tagline'),
                'website' => config('branding.website'),
                'address' => config('branding.address'),
            ],
            // Mensajes flash (ej. confirmación neutra de recuperación de contraseña).
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
            'errors' => $request->session()->get('errors')
                ? $request->session()->get('errors')->getBag('default')->getMessages()
                : (object) [],
        ];
    }
}

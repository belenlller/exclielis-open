<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (config('app.env') === 'production' || str_starts_with(config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        $this->defineGates();
        $this->defineRateLimiters();
    }

    /**
     * Frenos con nombre de las rutas públicas (revisión 2026-11-25); en las rutas van como `throttle:<nombre>`.
     *
     * Un `throttle:N,M` sin nombre arma su llave solo con el usuario o con «dominio de la ruta | IP», sin
     * nada de la ruta, así que todas las rutas con freno compartían un contador: tres solicitudes de
     * «olvidé mi contraseña» dejaban sin cupo la solicitud de enlace del portal. Con nombre, cada ruta
     * cuenta aparte; la llave repite el nombre con separador para que dos nombres nunca choquen.
     */
    private function defineRateLimiters(): void
    {
        $porMinuto = [
            'olvide-contrasena' => 6,        // POST /forgot-password
            'restablecer-contrasena' => 6,   // POST /reset-password
            'portal-solicitar-enlace' => 3,  // POST /resultados/solicitar-enlace
        ];

        foreach ($porMinuto as $nombre => $limite) {
            RateLimiter::for($nombre, static fn (Request $request) => Limit::perMinute($limite)
                ->by($nombre.'|'.self::throttleSignature($request)));
        }
    }

    /** Quién gasta el cupo: el usuario con sesión o, sin sesión, la IP (la misma regla que `throttle:N,M`). */
    public static function throttleSignature(Request $request): string
    {
        $user = $request->user();

        return $user !== null ? 'usuario:'.$user->getAuthIdentifier() : 'ip:'.$request->ip();
    }

    /**
     * Autorización por rol. El PIN NO autoriza nada — solo identifica al cobrador.
     * Fuente de verdad del rol: App\Enums\UserRole. Estos Gates se usan en rutas (middleware
     * `can:`), en controladores (`Gate::authorize`) y se exponen a la UI vía HandleInertiaRequests.
     */
    private function defineGates(): void
    {
        // Helper: ¿el rol del usuario está en la lista permitida?
        $isAny = fn (User $u, array $roles) => in_array($u->role, $roles, true);

        // Admin total.
        Gate::define('es-admin', fn (User $u) => $u->role === UserRole::ADMIN);

        // Gestión administrativa: catálogos, finanzas, reportes, marketing → Admin + Administrativo.
        $admins = [UserRole::ADMIN, UserRole::ADMINISTRATIVO];
        Gate::define('gestionar-catalogos', fn (User $u) => $isAny($u, $admins));
        Gate::define('ver-finanzas', fn (User $u) => $isAny($u, $admins));
        Gate::define('ver-reportes', fn (User $u) => $isAny($u, $admins));
        Gate::define('gestionar-marketing', fn (User $u) => $isAny($u, $admins));
        Gate::define('gestionar-legales', fn (User $u) => $isAny($u, $admins));

        // Inventario: admin/administrativo + técnico (consume insumos).
        Gate::define('gestionar-inventario', fn (User $u) => $isAny($u, [...$admins, UserRole::TECNICO]));

        // Captura de resultados de laboratorio: el técnico procesa la
        // muestra y captura el valor del analito; admin/administrativo apoyan.
        // PROVISIONAL (reversible): mismo conjunto que `gestionar-inventario`, a la espera
        // de la confirmación del responsable del producto sobre qué rol captura (¿TECNICO? ¿CAPTURISTA?).
        // Cambiar el rol es editar esta única lista — no toca esquema ni flujo.
        Gate::define('capturar-resultado', fn (User $u) => $isAny($u, [...$admins, UserRole::TECNICO]));

        // Cobro / POS: recepción y captura además de admin/administrativo.
        Gate::define('cobrar', fn (User $u) => $isAny($u, [...$admins, UserRole::RECEPCION, UserRole::CAPTURISTA]));

        // Interpretaciones: escribir y aprobar → solo médicos (radiólogo / externo).
        $medicos = [UserRole::MEDICO, UserRole::DOCTOR_EXTERNO];
        Gate::define('escribir-interpretacion', fn (User $u) => $isAny($u, $medicos));
        Gate::define('aprobar-interpretacion', fn (User $u) => $isAny($u, $medicos));
        // Notas clínicas del expediente (NOM-004): médicos + admin.
        Gate::define('escribir-nota-clinica', fn (User $u) => $isAny($u, [UserRole::ADMIN, ...$medicos]));

        // Acceso por PANTALLA (matriz de permisos por rol).
        Gate::define('ver-agenda', fn (User $u) => $isAny($u, [...$admins, UserRole::RECEPCION, UserRole::MEDICO, UserRole::CAPTURISTA]));
        Gate::define('ver-worklist', fn (User $u) => $isAny($u, [...$admins, UserRole::RECEPCION, UserRole::CAPTURISTA]));
        Gate::define('ver-pacientes', fn (User $u) => $isAny($u, [...$admins, UserRole::RECEPCION, UserRole::CAPTURISTA]));
        Gate::define('ver-interpretaciones', fn (User $u) => $isAny($u, [...$admins, ...$medicos, UserRole::DEPENDENCIA]));

        // Ver datos de otra sucursal (consolidado): solo Admin. Los demás quedan a su branch_id.
        Gate::define('ver-todas-sucursales', fn (User $u) => $u->role === UserRole::ADMIN);

        // Revisión general 2026-11-23 (IDOR y rutas sin `can:`).
        // Alcance por sucursal de UN registro (estudio, pago): la misma regla con la que filtran los
        // listados (Worklist, Interpretaciones, Tablero, Finanzas). Admin alcanza todo; un usuario sin
        // sucursal asignada no queda acotado; los demás solo registros de su sucursal. Se usa como
        // `Gate::allows('ver-sucursal', $registro->branch_id)` después del Gate de rol.
        Gate::define('ver-sucursal', fn (User $u, $branchId = null) => $u->role === UserRole::ADMIN
            || $u->branch_id === null
            || (int) $u->branch_id === (int) $branchId);
        // Enlace del paciente al portal (token de un solo uso): quien entrega desde Interpretaciones.
        Gate::define('emitir-enlace-paciente', fn (User $u) => Gate::forUser($u)->allows('ver-interpretaciones'));
        // Autocompletado de pacientes (Worklist y Agenda): solo quien tiene esas pantallas.
        Gate::define('buscar-pacientes', fn (User $u) => Gate::forUser($u)->any(['ver-worklist', 'ver-agenda']));
        // Alta de paciente con foto de identificación (IA, consume créditos): Worklist y Pacientes.
        Gate::define('registrar-paciente', fn (User $u) => Gate::forUser($u)->any(['ver-worklist', 'ver-pacientes']));
    }
}

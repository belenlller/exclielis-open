<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Arreglos de la revisión experta del 2026-11-23 (rama de la demo, commit 87dd87b) llevados a main:
 * gestión de usuarios, login sin freno, cuentas desactivadas y fechas del tablero.
 * Cada prueba repite la petición que disparaba el defecto en main. Datos ficticios.
 */
class RevisionExpertoMainAccesoTest extends TestCase
{
    use RefreshDatabase;

    private function user(UserRole $role, string $email, bool $active = true, string $password = 'x'): User
    {
        return User::create([
            'name' => 'Usuario '.$role->name, 'email' => $email, 'password' => bcrypt($password),
            'role' => $role, 'branch_id' => null, 'active' => $active,
        ]);
    }

    // --- Catálogo de usuarios: escalada de Administrativo a Admin --------------------------------

    public function test_administrativo_no_crea_ni_modifica_usuarios_ni_pin(): void
    {
        $admin = $this->user(UserRole::ADMIN, 'admin@lab.test');
        $admin->forceFill(['pin' => '1234'])->save();
        $administrativo = $this->user(UserRole::ADMINISTRATIVO, 'administrativo@lab.test');
        $nuevo = ['name' => 'Cuenta Ficticia', 'email' => 'nueva@lab.test', 'password' => 'secreto-ficticio',
            'role' => UserRole::ADMIN->value, 'show_kpis' => true, 'active' => true];

        // Crear un Admin, tomar la cuenta del Admin y cambiarle el PIN: los tres pasaban con un POST.
        $this->actingAs($administrativo)->post('/catalogs/users', $nuevo)->assertForbidden();
        $this->actingAs($administrativo)
            ->post('/catalogs/users', ['id' => $admin->id, 'email' => 'tomada@lab.test'] + $nuevo)
            ->assertForbidden();
        $this->actingAs($administrativo)->post("/catalogs/users/{$admin->id}/pin", ['pin' => '0000'])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'nueva@lab.test']);
        $this->assertSame('admin@lab.test', $admin->fresh()->email);
        $this->assertSame('1234', $admin->fresh()->pin);
    }

    public function test_admin_gestiona_usuarios_solo_con_un_rol_que_existe(): void
    {
        $admin = $this->user(UserRole::ADMIN, 'admin@lab.test');
        $nuevo = ['name' => 'Cuenta Ficticia', 'email' => 'nueva@lab.test', 'password' => 'secreto-ficticio',
            'show_kpis' => true, 'active' => true];

        // Un entero que no es rol dejaba una cuenta que no se puede cargar (el cast al enum truena).
        $this->actingAs($admin)->post('/catalogs/users', ['role' => 99] + $nuevo)->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'nueva@lab.test']);

        // El formulario manda el rol como texto (multipart cuando lleva firma): «5» es Técnico.
        $this->actingAs($admin)->post('/catalogs/users', ['role' => '5'] + $nuevo)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'nueva@lab.test', 'role' => UserRole::TECNICO->value]);

        $otro = User::where('email', 'nueva@lab.test')->sole();
        $this->actingAs($admin)->post("/catalogs/users/{$otro->id}/pin", ['pin' => '4321'])->assertSessionHasNoErrors();
        $this->assertSame('4321', $otro->fresh()->pin);
    }

    // --- Login: sin límite de intentos ------------------------------------------------------------

    public function test_login_se_frena_tras_cinco_fallos_por_correo_e_ip(): void
    {
        $this->user(UserRole::RECEPCION, 'frenado@lab.test', password: 'clave-buena-ficticia');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'frenado@lab.test', 'password' => 'mala'])->assertSessionHasErrors('email');
        }
        $this->assertDatabaseMissing('audit_log', ['action' => 'LOGIN_THROTTLED']);

        // El sexto intento ya no llega a comprobar la contraseña, aunque sea la buena.
        $this->post('/login', ['email' => 'frenado@lab.test', 'password' => 'clave-buena-ficticia'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_log', ['action' => 'LOGIN_THROTTLED']);

        // Cambiar mayúsculas del correo no reinicia la cuenta de intentos.
        $this->post('/login', ['email' => 'Frenado@Lab.test', 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->assertSame(2, \App\Models\AuditLog::where('action', 'LOGIN_THROTTLED')->count());

        // Otra cuenta desde la misma IP no queda frenada.
        $this->user(UserRole::RECEPCION, 'libre@lab.test', password: 'clave-buena-ficticia');
        $this->post('/login', ['email' => 'libre@lab.test', 'password' => 'clave-buena-ficticia'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_un_acierto_borra_los_fallos_anteriores(): void
    {
        $this->user(UserRole::RECEPCION, 'olvidadizo@lab.test', password: 'clave-buena-ficticia');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => 'olvidadizo@lab.test', 'password' => 'mala']);
        }
        $this->post('/login', ['email' => 'olvidadizo@lab.test', 'password' => 'clave-buena-ficticia'])
            ->assertSessionHasNoErrors();
        $this->post('/logout');

        // Tras entrar bien, cuatro fallos más no lo frenan: el contador empezó de nuevo.
        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => 'olvidadizo@lab.test', 'password' => 'mala']);
        }
        $this->post('/login', ['email' => 'olvidadizo@lab.test', 'password' => 'clave-buena-ficticia'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $this->assertDatabaseMissing('audit_log', ['action' => 'LOGIN_THROTTLED']);
    }

    // --- Cuentas desactivadas -----------------------------------------------------------------------

    public function test_cuenta_desactivada_no_entra(): void
    {
        $this->user(UserRole::RECEPCION, 'baja@lab.test', active: false, password: 'clave-buena-ficticia');

        $this->post('/login', ['email' => 'baja@lab.test', 'password' => 'clave-buena-ficticia'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cuenta_desactivada_pierde_la_sesion_abierta_y_su_recordarme(): void
    {
        $baja = $this->user(UserRole::RECEPCION, 'baja@lab.test');
        $baja->forceFill(['remember_token' => 'token-recordarme-ficticio'])->save();
        $baja->forceFill(['active' => false])->save();

        // Sesión que ya estaba abierta (o cookie «Recordarme») cuando la desactivaron.
        $this->actingAs($baja->fresh())->get('/main')->assertRedirect('/')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertGuest();
        $this->assertNotSame('token-recordarme-ficticio', $baja->fresh()->remember_token);

        // Por JSON responde 401 en lugar de los datos.
        $this->actingAs($baja->fresh())->getJson('/patients/autocomplete?q=Paciente')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_cuenta_activa_sigue_operando(): void
    {
        $this->actingAs($this->user(UserRole::RECEPCION, 'activa@lab.test'))->get('/main')->assertOk();
        $this->assertAuthenticated();
    }

    // --- Tablero: rango de fechas sin validar -------------------------------------------------------

    public function test_tablero_valida_fechas_y_acota_la_serie(): void
    {
        $admin = $this->user(UserRole::ADMIN, 'admin@lab.test');
        $mes = ['start_date' => now()->startOfMonth()->toDateString(), 'end_date' => now()->endOfMonth()->toDateString()];

        // Texto o arreglo en lugar de fecha: antes 500.
        $this->actingAs($admin)->get('/dashboard?start_date=ayer&end_date[]=x')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.start_date', $mes['start_date'])->where('filters.end_date', $mes['end_date'])->etc());

        // Rango válido de varios años: la serie de la gráfica se queda en un año (366 puntos).
        $this->actingAs($admin)->get('/dashboard?start_date=2015-01-01&end_date=2026-11-23')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.start_date', '2015-01-01')
                ->where('filters.end_date', '2026-11-23')
                ->has('ingresosSerie', 366)
                ->where('ingresosSerie.0.date', '2025-11-23')
                ->where('ingresosSerie.365.date', '2026-11-23')
                ->etc());

        // Fin antes del inicio: se toma un solo día.
        $this->actingAs($admin)->get('/dashboard?start_date=2026-03-10&end_date=2026-03-01')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.end_date', '2026-03-10')->has('ingresosSerie', 1)->etc());

        // Antes: millones de iteraciones de CarbonPeriod hasta agotar la memoria. Ahora cae al mes en curso.
        $this->actingAs($admin)->get('/dashboard?start_date=0001-01-01&end_date=9999-12-31')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.start_date', $mes['start_date'])->where('filters.end_date', $mes['end_date'])->etc());

        // 30 de febrero no es fecha: cae al valor por defecto.
        $this->actingAs($admin)->get('/dashboard?start_date=2026-02-30')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.start_date', $mes['start_date'])->etc());
    }

    public function test_tablero_sin_kpis_acepta_rangos_largos_sin_serie(): void
    {
        // Sin permiso de KPIs la serie no viaja; tampoco se calcula (cualquier sesión llega al tablero).
        $this->actingAs($this->user(UserRole::TECNICO, 'tec@lab.test'))
            ->get('/dashboard?start_date=1900-01-01&end_date=2200-12-31')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('ingresosSerie', [])->etc());
    }
}

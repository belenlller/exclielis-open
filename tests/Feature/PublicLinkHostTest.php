<?php

namespace Tests\Feature;

use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Mail\InterpretationResultMail;
use App\Mail\PortalAccessLinkMail;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Los enlaces que salen por correo, QR o portapapeles NO pueden
 * tomar el host de la petición.
 *
 * Con `trustProxies('*')`, un `POST /resultados/solicitar-enlace` con
 * `X-Forwarded-Host: evil.example` (o con `Host: evil.example`) hacía que el paciente
 * recibiera un enlace legítimo del laboratorio hacia el dominio del atacante, con un token
 * válido 7 días. Estos tests repiten esa sonda: el enlace debe salir con el
 * host de APP_URL. Si se vuelve a usar `route()` absoluto, los tests se ponen en rojo.
 */
class PublicLinkHostTest extends TestCase
{
    use RefreshDatabase;

    /** Host de APP_URL distinto del `localhost` de las peticiones de prueba. */
    private const APP_HOST = 'lab.exclie.test';

    private const EVIL_HOST = 'evil.example';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://'.self::APP_HOST]);
    }

    protected function tearDown(): void
    {
        // `setTrustedHosts` es estático en Symfony: no debe filtrarse a otros tests.
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    private function makePatientWithStudy(string $email): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $patient = Patient::create([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'birth_date' => '1990-01-01', 'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000', 'email' => $email,
        ]);

        return Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);
    }

    private function assertAppHost(string $url): void
    {
        $this->assertSame(self::APP_HOST, parse_url($url, PHP_URL_HOST), "El enlace salió con otro host: {$url}");
        $this->assertStringNotContainsString(self::EVIL_HOST, $url);
    }

    public function test_magic_link_con_x_forwarded_host_ajeno_sale_con_el_host_de_app_url(): void
    {
        Mail::fake();
        $this->makePatientWithStudy('ana@example.com');

        $this->withHeader('X-Forwarded-Host', self::EVIL_HOST)
            ->post('/resultados/solicitar-enlace', ['email' => 'ana@example.com'])
            ->assertRedirect();

        Mail::assertSent(PortalAccessLinkMail::class, function (PortalAccessLinkMail $mail) {
            $this->assertAppHost($mail->portalUrl);
            $this->assertStringStartsWith('https://'.self::APP_HOST.'/resultados/ver/', $mail->portalUrl);

            return true;
        });
    }

    public function test_magic_link_con_host_ajeno_sale_con_el_host_de_app_url(): void
    {
        Mail::fake();
        $this->makePatientWithStudy('ana@example.com');

        $this->post('http://'.self::EVIL_HOST.'/resultados/solicitar-enlace', ['email' => 'ana@example.com'])
            ->assertRedirect();

        Mail::assertSent(PortalAccessLinkMail::class, function (PortalAccessLinkMail $mail) {
            $this->assertAppHost($mail->portalUrl);

            return true;
        });
    }

    public function test_correo_de_resultados_del_staff_sale_con_el_host_de_app_url(): void
    {
        Mail::fake();
        $study = $this->makePatientWithStudy('ana@example.com');
        $area = LabArea::create(['name' => 'Patología Clínica', 'code' => 'PAT']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Estudio interpretable',
            'is_interpretable' => true, 'active' => true,
        ]);
        $interpretation = Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id,
            'text' => 'Resultado aprobado', 'is_current' => true, 'version' => 1,
            'status' => StudyStatus::APROBADO->value,
        ]);
        $staff = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com',
            'password' => bcrypt('x'), 'role' => UserRole::ADMIN, 'active' => true,
        ]);

        $this->actingAs($staff)
            ->withHeader('X-Forwarded-Host', self::EVIL_HOST)
            ->post(route('interpretations.email', ['id' => $interpretation->id], false))
            ->assertRedirect();

        Mail::assertSent(InterpretationResultMail::class, function (InterpretationResultMail $mail) {
            $this->assertAppHost($mail->portalUrl);

            return true;
        });
    }

    public function test_enlace_que_copia_el_staff_sale_con_el_host_de_app_url(): void
    {
        $study = $this->makePatientWithStudy('ana@example.com');
        $staff = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com',
            'password' => bcrypt('x'), 'role' => UserRole::ADMIN, 'active' => true,
        ]);

        $response = $this->actingAs($staff)
            ->withHeader('X-Forwarded-Host', self::EVIL_HOST)
            ->postJson(route('studies.token', ['id' => $study->id], false))
            ->assertOk();

        $this->assertAppHost($response->json('url'));
    }

    public function test_restablecer_contrasena_con_host_ajeno_sale_con_el_host_de_app_url(): void
    {
        // Sin fake: la notificación se renderiza DENTRO de la petición (mailer `array`), que es
        // donde `url()` tomaba el host ajeno.
        User::create([
            'name' => 'Admin', 'email' => 'admin@example.com',
            'password' => bcrypt('x'), 'role' => UserRole::ADMIN, 'active' => true,
        ]);

        $this->withHeader('X-Forwarded-Host', self::EVIL_HOST)
            ->post('/forgot-password', ['email' => 'admin@example.com']);

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages, 'Debió enviarse un correo de restablecimiento.');

        $body = $messages[0]->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('https://'.self::APP_HOST.'/reset-password/', $body);
        $this->assertStringNotContainsString(self::EVIL_HOST, $body);
    }

    public function test_fuera_de_local_un_host_ajeno_se_rechaza(): void
    {
        // TrustHosts se apaga en `local` y en tests; aquí se simula producción para
        // comprobar que está registrado y que acota el host a APP_URL y sus subdominios.
        $this->app['env'] = 'production';
        $this->withoutVite();

        $this->get('http://'.self::EVIL_HOST.'/resultados')->assertStatus(400);
        // Desde 2026-11-25 no se confía en ningún proxy por omisión: un `X-Forwarded-Host` ajeno ni
        // siquiera llega a TrustHosts, se ignora y la petición se atiende con su Host real.
        $this->withHeader('X-Forwarded-Host', self::EVIL_HOST)->get('https://'.self::APP_HOST.'/resultados')->assertOk();
        $this->flushHeaders();

        $this->get('https://'.self::APP_HOST.'/resultados')->assertOk();
        $this->get('https://sucursal.'.self::APP_HOST.'/resultados')->assertOk();
    }
}

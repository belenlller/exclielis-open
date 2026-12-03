<?php

namespace Tests\Feature;

use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\ResultToken;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use App\Services\AnalyteResultSheetPdfService;
use App\Services\InterpretationPdfService;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * El QR y el pie de los dos PDF impresos no pueden tomar el host de la
 * petición.
 *
 * Un cambio anterior movió `InterpretationPdfService` y `AnalyteResultSheetPdfService` a
 * `PublicUrl`, pero nada lo fijaba: si volvían a `route()` absoluto, la suite seguía en verde. Estos
 * tests descargan cada PDF con `X-Forwarded-Host: evil.example` y miran lo
 * que recibe dompdf DENTRO de la petición: la URL que codifica el QR (contexto de la vista), el
 * QR que queda en el HTML y la URL del portal impresa en el pie. Las tres deben llevar el host de
 * APP_URL.
 */
class PdfQrHostTest extends TestCase
{
    use RefreshDatabase;

    /** Host de APP_URL distinto del `localhost` de las peticiones de prueba. */
    private const APP_HOST = 'lab.exclie.test';

    private const EVIL_HOST = 'evil.example';

    /** @var array<int, array{view: string, data: array<string, mixed>, html: string}> */
    private array $renders = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://'.self::APP_HOST]);

        // La fachada `Pdf` resuelve `dompdf.wrapper` en cada llamada. Esta envoltura registra la
        // vista, sus datos y el HTML exacto que recibe el motor, sin cambiar lo que se genera.
        $recorder = function (string $view, array $data, string $html): void {
            $this->renders[] = ['view' => $view, 'data' => $data, 'html' => $html];
        };

        $this->app->bind('dompdf.wrapper', fn ($app) => new class($recorder, $app['dompdf'], $app['config'], $app['files'], $app['view']) extends DomPdfWrapper
        {
            /** @var array{view: string, data: array<string, mixed>}|null */
            private ?array $pending = null;

            public function __construct(private Closure $recorder, ...$wrapperArgs)
            {
                parent::__construct(...$wrapperArgs);
            }

            public function loadView(string $view, array $data = [], array $mergeData = [], ?string $encoding = null): DomPdfWrapper
            {
                $this->pending = ['view' => $view, 'data' => array_merge($data, $mergeData)];

                return parent::loadView($view, $data, $mergeData, $encoding);
            }

            public function loadHTML(string $string, ?string $encoding = null): DomPdfWrapper
            {
                if ($this->pending !== null) {
                    ($this->recorder)($this->pending['view'], $this->pending['data'], $string);
                    $this->pending = null;
                }

                return parent::loadHTML($string, $encoding);
            }
        });
    }

    private function user(UserRole $role, string $email): User
    {
        return User::create([
            'name' => 'U '.$email, 'email' => $email,
            'password' => bcrypt('x'), 'role' => $role, 'active' => true,
        ]);
    }

    private function studyWithType(): array
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $patient = Patient::create([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'gender' => 'Masculino', 'birth_date' => '1990-01-01',
            'municipality' => 'CHIHUAHUA', 'phone_primary' => '6140000000',
        ]);
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true, 'active' => true,
        ]);
        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);
        $study->studyTypes()->attach($studyType->id);

        return [$study, $studyType];
    }

    /**
     * Comprueba lo que recibió dompdf al armar `$view` para `$study`: la URL del QR, el QR
     * impreso y el pie deben llevar el host de APP_URL y ninguna huella del host ajeno.
     *
     * @param  class-string  $service  Servicio que arma el PDF; su `qrDataUri()` privado genera
     *                                 el QR esperado con los mismos parámetros, sin duplicarlos aquí.
     */
    private function assertPdfUsesAppHost(string $view, Study $study, string $service): void
    {
        $render = collect($this->renders)->firstWhere('view', $view);
        $this->assertNotNull($render, "dompdf no recibió la vista {$view}.");

        $token = ResultToken::where('study_id', $study->id)->sole()->token;
        $expectedUrl = 'https://'.self::APP_HOST.'/resultados/ver/'.$token;

        // 1. La URL que codifica el QR, tal como queda en el contexto de la vista.
        $this->assertSame($expectedUrl, $render['data']['portalUrl'], 'La URL del QR salió con otro host.');

        // 2. El QR impreso es exactamente el de esa URL, y es el que llega al HTML.
        $expectedQr = (new ReflectionMethod($service, 'qrDataUri'))->invoke(app($service), $expectedUrl);
        $this->assertSame($expectedQr, $render['data']['qrDataUri'], 'El QR no codifica la URL con el host de APP_URL.');
        $this->assertStringContainsString('src="'.$expectedQr.'"', $render['html']);

        // 3. El pie imprime la URL del portal con el host de APP_URL.
        $this->assertStringContainsString('>https://'.self::APP_HOST.'/resultados</div>', $render['html'], 'El pie no lleva la URL del portal de APP_URL.');

        // 4. Ninguna parte del documento menciona el host ajeno.
        $this->assertStringNotContainsString(self::EVIL_HOST, $render['html']);
    }

    public function test_pdf_de_interpretacion_con_host_ajeno_lleva_qr_y_pie_con_el_host_de_app_url(): void
    {
        [$study, $studyType] = $this->studyWithType();
        $staff = $this->user(UserRole::ADMIN, 'admin@lis.test');
        $interpretation = Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id, 'user_id' => $staff->id,
            'text' => 'Resultado aprobado', 'is_current' => true, 'version' => 1,
            'status' => StudyStatus::APROBADO->value,
        ]);

        $this->actingAs($staff)
            ->withHeader('X-Forwarded-Host', self::EVIL_HOST)
            ->get(route('interpretations.pdf', ['id' => $interpretation->id], false))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertPdfUsesAppHost('interpretation-pdf', $study, InterpretationPdfService::class);
    }

    public function test_hoja_de_analitos_con_host_ajeno_lleva_qr_y_pie_con_el_host_de_app_url(): void
    {
        [$study, $studyType] = $this->studyWithType();
        $analyte = Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Hemoglobina',
            'loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true,
        ]);
        Result::recordForStudy($study, $analyte->id, ['value_num' => 14.2, 'unit_ucum' => 'g/dL']);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)
            ->withHeader('X-Forwarded-Host', self::EVIL_HOST)
            ->get(route('results.analyte-pdf', ['study' => $study->id], false))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertPdfUsesAppHost('analyte-results-pdf', $study, AnalyteResultSheetPdfService::class);
    }
}

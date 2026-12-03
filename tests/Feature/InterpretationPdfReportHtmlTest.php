<?php

namespace Tests\Feature;

use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use App\Services\InterpretationPdfService;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * EL PDF DEL PACIENTE NO LLEVA EL HTML QUE ALGUIEN ESCRIBA EN LA INTERPRETACIÓN.
 *
 * Antes, si el texto «parecía HTML», la vista lo imprimía tal cual (`{!! $interpretation->text !!}`)
 * y la captura solo pide `required|string`: quien podía escribir una interpretación metía en el PDF
 * scripts (dompdf, por omisión, los copia como JavaScript que ejecuta el visor), estilos, imágenes de
 * rutas locales y enlaces `javascript:`. Esta prueba mira el HTML exacto que recibe dompdf: el
 * formato permitido se conserva sin atributos, lo demás no llega, y el texto plano sigue escapado
 * con sus saltos de línea.
 */
class InterpretationPdfReportHtmlTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> HTML que recibió dompdf en cada `loadHTML`. */
    private array $html = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Igual que en PdfQrHostTest: envoltura de `dompdf.wrapper` que guarda el HTML que recibe el
        // motor sin cambiar lo que se genera.
        $registrar = function (string $html): void {
            $this->html[] = $html;
        };
        $this->app->bind('dompdf.wrapper', fn ($app) => new class($registrar, $app['dompdf'], $app['config'], $app['files'], $app['view']) extends DomPdfWrapper
        {
            public function __construct(private Closure $registrar, ...$argumentos)
            {
                parent::__construct(...$argumentos);
            }

            public function loadHTML(string $string, ?string $encoding = null): DomPdfWrapper
            {
                ($this->registrar)($string);

                return parent::loadHTML($string, $encoding);
            }
        });
    }

    public function test_el_pdf_no_lleva_script_imagen_manejador_enlace_ni_estilo_y_conserva_el_formato(): void
    {
        $texto = '<p onclick="alert(1)">Hallazgos: <strong>glucosa elevada</strong> y <em>leve</em></p>'
            .'<script type="text/javascript">app.alert("xss-script")</script>'
            .'<img src="http://atacante.example/rastreo.png">'
            .'<a href="javascript:alert(\'xss-enlace\')">ver detalle</a>'
            .'<style>.report-content { color: #ff0000 }</style>'
            .'<ul><li>uno</li><li>dos</li></ul>';

        $html = $this->htmlDelPdf($texto);
        $reporte = $this->cuerpoDelReporte($html);

        $this->assertSame(
            '<p>Hallazgos: <strong>glucosa elevada</strong> y <em>leve</em></p>ver detalle<ul><li>uno</li><li>dos</li></ul>',
            $reporte,
        );
        foreach (['<script', 'xss-script', '<img', 'atacante.example', 'onclick', 'javascript:', '<style', '#ff0000', '<a ', 'href'] as $prohibido) {
            $this->assertStringNotContainsStringIgnoringCase($prohibido, $reporte, "El reporte del PDF lleva «{$prohibido}».");
        }
        // Tampoco en el resto del documento (la plantilla tiene su propio <style> e <img> del QR).
        foreach (['xss-script', 'xss-enlace', 'atacante.example', '#ff0000'] as $marca) {
            $this->assertStringNotContainsString($marca, $html, "El PDF lleva «{$marca}».");
        }
    }

    public function test_el_texto_plano_sigue_escapado_con_sus_saltos_de_linea(): void
    {
        $reporte = $this->cuerpoDelReporte($this->htmlDelPdf("Línea 1\nValor <5 & \"normal\"\nLínea 3"));

        $this->assertSame("Línea 1<br />\nValor &lt;5 &amp; &quot;normal&quot;<br />\nLínea 3", $reporte);
    }

    /** Genera el PDF de una interpretación con `$texto` y devuelve el HTML que recibió dompdf. */
    private function htmlDelPdf(string $texto): string
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);
        $patient = Patient::create([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'gender' => 'Femenino', 'birth_date' => '1990-01-01',
            'municipality' => 'MUNICIPIO DE PRUEBA', 'phone_primary' => '5550000000',
        ]);
        $area = LabArea::create(['name' => 'Química Clínica', 'code' => 'QC']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Química sanguínea',
            'is_interpretable' => true, 'active' => true,
        ]);
        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);
        $study->studyTypes()->attach($studyType->id);
        $medico = User::create([
            'name' => 'Médico Prueba', 'email' => 'medico@lis.test',
            'password' => bcrypt('x'), 'role' => UserRole::MEDICO, 'active' => true,
        ]);
        $interpretation = Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id, 'user_id' => $medico->id,
            'text' => $texto, 'is_current' => true, 'version' => 1,
            'status' => StudyStatus::APROBADO->value,
        ]);

        app(InterpretationPdfService::class)->build($interpretation);

        $this->assertCount(1, $this->html, 'dompdf debía recibir un solo documento.');

        return $this->html[0];
    }

    /** Lo que quedó dentro de `<div class="report-content">`. */
    private function cuerpoDelReporte(string $html): string
    {
        $apertura = '<div class="report-content">';
        $inicio = strpos($html, $apertura);
        $this->assertNotFalse($inicio, 'El PDF no trae el bloque del reporte.');
        $inicio += strlen($apertura);
        $fin = strpos($html, '</div>', $inicio);
        $this->assertNotFalse($fin);

        return trim(substr($html, $inicio, $fin - $inicio));
    }
}

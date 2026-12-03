<?php

namespace App\Services;

use App\Models\Analyte;
use App\Models\Result;
use App\Models\ResultToken;
use App\Models\Study;
use App\Support\PublicUrl;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;

/**
 * Genera la HOJA DE RESULTADOS DE ANALITO de un estudio: el entregable
 * central de un laboratorio clínico. Espeja el patrón ya verificado de
 * {@see InterpretationPdfService} —membrete, datos del paciente, QR de acceso al portal
 * (mecanismo `result_tokens`, magic-link opaco) y folio— pero renderiza la
 * TABLA de analitos: valor + unidad UCUM + rango de referencia + bandera fuera-de-rango.
 *
 * Verdades de dominio respetadas:
 *  - Bandera NO cacheada: se DERIVA en lectura vía `Result::flagDescriptor()`
 *    (que a su vez llama `Analyte::flagFor()`), nunca se persiste ni se recalcula aquí.
 *  - NOM-004 inmutabilidad: solo se listan las versiones VIGENTES (`is_current`) de cada
 *    resultado; el histórico versionado no se edita para imprimir.
 *  - White-label: el nombre del laboratorio se lee de `config('app.name')` con
 *    fallback neutro — NUNCA un cliente hardcodeado (la misma regla que siguen los blades
 *    heredados de imagen `interpretation-pdf`/`payment-receipt`).
 */
class AnalyteResultSheetPdfService
{
    /**
     * Construye el documento PDF de la hoja de resultados de analito del estudio.
     */
    public function build(Study $study): PdfDocument
    {
        return Pdf::loadView('analyte-results-pdf', $this->sheetData($study))->setPaper('letter');
    }

    /**
     * Nombre de archivo con el mismo formato que el PDF de interpretación:
     * "YYYY-MM-DD Apellidos Nombre - Resultados.pdf".
     */
    public function filename(Study $study): string
    {
        $patient = $study->patient;
        $name = $patient === null
            ? 'Paciente'
            : trim("{$patient->paternal_last_name} {$patient->maternal_last_name} {$patient->first_name}");
        $date = $study->study_date?->format('Y-m-d') ?? now()->format('Y-m-d');

        return "{$date} {$name} - Resultados.pdf";
    }

    /**
     * Datos de la vista, separados de `build()` para poder verificarlos en test sin
     * rasterizar el PDF: el test comprueba que el folio y la bandera derivada coinciden
     * con `flagDescriptor()`/`flagFor()` sin depender del binario de dompdf.
     *
     * @return array{
     *   study: Study, patient: ?\App\Models\Patient, brand: string,
     *   rows: array<int, array<string, mixed>>,
     *   qrDataUri: string, portalUrl: string, tokenExpiresAt: \Illuminate\Support\Carbon,
     * }
     */
    public function sheetData(Study $study): array
    {
        $study->loadMissing('patient', 'branch');

        // Resultados VIGENTES del estudio, indexados por analito (O(1) en el arme).
        $current = $study->results()
            ->where('is_current', true)
            ->with('enteredBy:id,name')
            ->get()
            ->keyBy('analyte_id');

        // Analitos ordenados = los de los tipos de estudio realmente pedidos en la orden.
        $analytes = Analyte::query()
            ->whereIn('study_type_id', $study->studyTypes()->pluck('study_types.id'))
            ->orderBy('name')
            ->get();

        $rows = $analytes->map(function (Analyte $analyte) use ($current) {
            /** @var Result|null $result */
            $result = $current->get($analyte->id);

            return [
                'name' => $analyte->name,
                'loinc_code' => $analyte->loinc_code,
                'result' => $result,
                // Bandera derivada en lectura y pintada server-side; no cacheada.
                'flag' => $result?->flagDescriptor(),
                // Rango de referencia legible resuelto con el MISMO sexo/edad de la medición
                // que usó la bandera, para que el intervalo mostrado sea el que la generó.
                'range_label' => $result === null ? null : $this->rangeLabel($analyte, $result),
            ];
        })->all();

        // QR → URL pública tokenizada del portal (magic-link opaco, 72 h). Mismo
        // mecanismo que el PDF de interpretación: un solo token vigente por estudio.
        $token = ResultToken::issueFor($study);
        $portalUrl = PublicUrl::route('results.token', ['token' => $token->token]);

        return [
            'study' => $study,
            'patient' => $study->patient,
            'brand' => (string) config('app.name', 'Laboratorio Clínico'),
            'rows' => $rows,
            'qrDataUri' => $this->qrDataUri($portalUrl),
            'portalUrl' => $portalUrl,
            'tokenExpiresAt' => $token->expires_at,
        ];
    }

    /**
     * Etiqueta legible del rango de referencia aplicable al resultado, resuelta con el
     * sexo/edad congelados AL MEDIR (los mismos que derivan la bandera). Devuelve null si
     * no hay rango aplicable o falta la edad — coherente con la bandera "Sin referencia".
     */
    private function rangeLabel(Analyte $analyte, Result $result): ?string
    {
        if ($result->age_days === null) {
            return null;
        }

        $range = $analyte->resolveRangeFor($result->sex, $result->age_days, $result->measured_at);

        if ($range === null) {
            return null;
        }

        $unit = $range->unit_ucum ?? $analyte->unit_ucum;

        if ($range->low !== null && $range->high !== null) {
            return trim(rtrim(rtrim((string) $range->low, '0'), '.') . ' – ' . rtrim(rtrim((string) $range->high, '0'), '.') . ' ' . ($unit ?? ''));
        }
        if ($range->low !== null) {
            return trim('≥ ' . rtrim(rtrim((string) $range->low, '0'), '.') . ' ' . ($unit ?? ''));
        }
        if ($range->high !== null) {
            return trim('≤ ' . rtrim(rtrim((string) $range->high, '0'), '.') . ' ' . ($unit ?? ''));
        }

        return null;
    }

    /**
     * QR en SVG (bacon-qr-code, PHP puro — sin Imagick/Chromium) embebido como data URI
     * para que dompdf lo rasterice dentro del documento. Idéntico a InterpretationPdfService.
     */
    private function qrDataUri(string $content): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(220, 1),
            new SvgImageBackEnd()
        );
        $svg = (new Writer($renderer))->writeString($content);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}

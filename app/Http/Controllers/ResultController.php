<?php

namespace App\Http\Controllers;

use App\Enums\StudyStatus;
use App\Models\Analyte;
use App\Models\AuditLog;
use App\Models\Result;
use App\Models\Study;
use App\Services\AnalyteResultSheetPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Captura de resultados de analito. Fina capa HTTP sobre la capa de
 * dominio ya verificada: TODA la traducción paciente→(sexo, edad) y el versionado
 * inmutable viven en `Result::recordForStudy()`/`record()`; aquí solo se valida la
 * entrada, se comprueba la integridad (el analito pertenece a un estudio ordenado) y
 * se sella la escritura de PHI en `audit_log`.
 *
 * Verdades respetadas:
 *  - #3 versionado inmutable: reescribir un valor crea versión nueva y sella la previa
 *    (lo hace `record()`); nada se edita en sitio (NOM-004 append-only).
 *  - flag NO cacheado: la bandera se deriva en lectura (`Result::flag()`), no se persiste.
 *  - sexo/edad NO vienen del cliente: los fija el expediente al momento de medir.
 *  - unidad NO viene del cliente: se toma del catálogo del analito (fuente de verdad).
 *
 * Autorización por rol vía gate `capturar-resultado` (ruta `can:`); ver AppServiceProvider.
 */
class ResultController extends Controller
{
    /**
     * Cota del valor numérico capturable, atada a la columna `results.value_num`
     * DECIMAL(18,6) (parte entera de hasta 12 dígitos). Un valor por encima de esta
     * cota DESBORDA la columna: en MariaDB (strict mode) lanza un error SQL "Out of
     * range value" a mitad de la transacción → 500 sin bitácora, en vez de un 422
     * limpio. Se rechaza en validación ANTES de tocar la BD. Cota conservadora en
     * enteros (12 nueves): deja los 6 decimales de la columna como holgura y es exacta
     * en punto flotante (< 2^53), así que la comparación de `between` no redondea.
     */
    private const VALUE_NUM_BOUND = 999999999999;

    /**
     * Vista de captura de un estudio: JSON ligero que alimenta la UI de
     * captura, espejando el patrón del endpoint de pines (color/etiqueta resueltos en el
     * backend, sin duplicar mapas en Vue). Lista los analitos realmente ordenados en
     * el estudio con su resultado VIGENTE (si existe) y la bandera fuera-de-rango YA
     * DERIVADA y pintada server-side. El flag nunca se cachea: se recalcula aquí en lectura.
     *
     * Autorización por rol vía gate `capturar-resultado` (ruta `can:`).
     */
    public function index(Study $study)
    {
        return response()->json($this->captureData($study));
    }

    /**
     * Página de captura: misma verdad server-side que `index()` pero
     * entregada como render de Inertia para la UI Vue de captura. Reutiliza el builder
     * `captureData()` (una sola fuente de verdad del payload; la bandera se sigue
     * derivando y pintando en el backend). Autorización por rol vía gate
     * `capturar-resultado` (ruta `can:`). Sin cachear el flag: se recalcula en lectura.
     */
    public function capture(Study $study)
    {
        return Inertia::render('Results/Capture', [
            ...$this->captureData($study),
            'successMessage' => session('success'),
        ]);
    }

    /**
     * Fuente única del payload de captura: analitos ordenados del estudio con su
     * resultado VIGENTE y la bandera fuera-de-rango YA DERIVADA y pintada server-side.
     * El flag nunca se cachea: se recalcula aquí en lectura. Lo consumen tanto el JSON
     * de `index()` como el render de Inertia de `capture()`.
     *
     * @return array{study: array, analytes: \Illuminate\Support\Collection}
     */
    private function captureData(Study $study): array
    {
        $study->load('patient');

        // Resultados vigentes del estudio, indexados por analito para O(1) en el arme.
        $current = $study->results()
            ->where('is_current', true)
            ->with('enteredBy:id,name')
            ->get()
            ->keyBy('analyte_id');

        // Analitos ordenados = los de los tipos de estudio realmente pedidos en la orden.
        $analytes = Analyte::query()
            ->whereIn('study_type_id', $study->studyTypes()->pluck('study_types.id'))
            ->orderBy('name')
            ->get()
            ->map(function (Analyte $analyte) use ($current) {
                /** @var Result|null $result */
                $result = $current->get($analyte->id);

                return [
                    'analyte_id' => $analyte->id,
                    'name' => $analyte->name,
                    'loinc_code' => $analyte->loinc_code,
                    'unit_ucum' => $analyte->unit_ucum,
                    'result' => $result === null ? null : [
                        'id' => $result->id,
                        'value_num' => $result->value_num,
                        'value_text' => $result->value_text,
                        'unit_ucum' => $result->unit_ucum,
                        'version' => $result->version,
                        'measured_at' => $result->measured_at?->toIso8601String(),
                        'entered_by' => $result->enteredBy?->name,
                        // Bandera derivada en lectura y pintada en el backend.
                        'flag' => $result->flagDescriptor(),
                    ],
                ];
            });

        return [
            'study' => [
                'id' => $study->id,
                'patient' => $study->patient === null ? null : [
                    'id' => $study->patient->id,
                    'name' => $study->patient->full_name,
                ],
            ],
            'analytes' => $analytes,
        ];
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'study_id' => 'required|integer|exists:studies,id',
            'analyte_id' => 'required|integer|exists:analytes,id',
            // Al menos uno de los dos: numérico (para bandera) o textual (cualitativo).
            // Se acota a la columna DECIMAL(18,6) (ver self::VALUE_NUM_BOUND): un valor
            // fuera de rango desbordaría la columna y en MariaDB reventaría la
            // transacción con un 500 sin bitácora; aquí se rechaza con un 422 limpio.
            'value_num' => 'nullable|numeric|between:-'.self::VALUE_NUM_BOUND.','.self::VALUE_NUM_BOUND.'|required_without:value_text',
            'value_text' => 'nullable|string|max:255|required_without:value_num',
            'notes' => 'nullable|string|max:1000',
            // La fecha de medición no puede ser futura: `age_days` se congela AL MEDIR
            // (Result::recordForStudy) y de ahí se DERIVA la banda de edad de la bandera.
            // Un `measured_at` futuro daría una edad inflada → banda equivocada → bandera
            // histórica NO reproducible (rompería el versionado del resultado). Se acota a hoy.
            'measured_at' => 'nullable|date|before_or_equal:now',
        ]);

        $study = Study::with('patient')->findOrFail($validated['study_id']);
        $analyte = Analyte::findOrFail($validated['analyte_id']);

        // Integridad de la máquina de estados: un estudio CANCELADO
        // está anulado. Capturar un resultado sobre él desincronizaría el estado de la orden
        // con el del resultado y añadiría PHI a una orden sin efecto. Se rechaza antes de
        // escribir nada. (Las correcciones sobre estudios ya entregados son legítimas por
        // NOM-004 —corregir = nueva versión— y por eso NO se bloquean aquí.)
        if ($study->status === StudyStatus::CANCELADO) {
            throw ValidationException::withMessages([
                'study_id' => 'El estudio está cancelado; no admite captura de resultados.',
            ]);
        }

        // Integridad clínica: el analito debe pertenecer a un tipo de estudio realmente
        // ordenado en este estudio. Evita capturar un analito ajeno a la orden.
        $belongsToStudy = $study->studyTypes()
            ->whereKey($analyte->study_type_id)
            ->exists();

        if (! $belongsToStudy) {
            throw ValidationException::withMessages([
                'analyte_id' => 'El analito no corresponde a ningún estudio ordenado en esta orden.',
            ]);
        }

        $result = DB::transaction(function () use ($study, $analyte, $validated, $request) {
            // La unidad la fija el catálogo del analito (server-side), no el cliente.
            // El sexo/edad y `entered_by` los deriva `recordForStudy()` del expediente.
            $result = Result::recordForStudy(
                $study,
                $analyte->id,
                [
                    'value_num' => $validated['value_num'] ?? null,
                    'value_text' => $validated['value_text'] ?? null,
                    'unit_ucum' => $analyte->unit_ucum,
                    'notes' => $validated['notes'] ?? null,
                ],
                Auth::user(),
                $validated['measured_at'] ?? null,
            );

            // Escritura de PHI → bitácora append-only (audit_log sobrevive al paciente).
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'RESULT_CAPTURE',
                'patient_id' => $study->patient_id,
                'study_id' => $study->id,
                'model_type' => Result::class,
                'model_id' => $result->id,
                'description' => "Resultado de '{$analyte->name}' capturado (v{$result->version}) en estudio #{$study->id}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $result;
        });

        return redirect()->back()->with('success', "Resultado capturado (versión {$result->version}).");
    }

    /**
     * HOJA DE RESULTADOS DE ANALITO en PDF: el entregable central del
     * laboratorio (valores + unidad UCUM + rango de referencia + bandera derivada), con
     * FOLIO y QR trazable al portal. Reutiliza el patrón del PDF de interpretación
     * (`ResultToken::issueFor`, bacon-qr-code) — sin duplicar el pintado de la bandera,
     * que sale server-side de `Result::flagDescriptor()` (nunca cacheada).
     *
     * Gate `can:capturar-resultado` (ruta): por ahora es un impreso de STAFF. La entrega
     * al paciente por el portal espera la decisión pendiente del
     * flujo de validación (solo resultados VALIDADOS son visibles al paciente); mientras
     * esa decisión no exista, no se expone el resultado sin validar en el portal público.
     *
     * Todo acceso a PHI queda sellado en `audit_log` (append-only, sobrevive al paciente).
     */
    public function resultSheetPdf(Request $request, Study $study, AnalyteResultSheetPdfService $pdfService)
    {
        $pdf = $pdfService->build($study);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'ANALYTE_RESULT_SHEET_PDF',
            'patient_id' => $study->patient_id,
            'study_id' => $study->id,
            'model_type' => Study::class,
            'model_id' => $study->id,
            'description' => "Hoja de resultados de analito impresa para el estudio #{$study->id}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $pdf->stream($pdfService->filename($study));
    }
}

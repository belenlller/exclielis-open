<?php

namespace App\Services;

use App\Models\Interpretation;
use App\Models\ResultToken;
use App\Support\PublicUrl;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
use Illuminate\Support\Facades\Storage;

/**
 * Genera el PDF de resultados de una interpretación:
 * membrete del centro, datos del paciente/estudio, texto del hallazgo, firma del médico
 * con cédula profesional y QR de acceso al portal de resultados.
 *
 * NOM-004: el PDF SIEMPRE se construye desde la versión vigente (is_current) de la
 * interpretación; nunca se edita una interpretación para generarlo.
 */
class InterpretationPdfService
{
    /**
     * Construye el documento PDF de la interpretación.
     */
    public function build(Interpretation $interpretation): PdfDocument
    {
        // NOM-004: si piden una versión histórica, se resuelve a la versión vigente
        // del mismo (estudio, tipo de estudio). El PDF refleja el reporte oficial actual.
        if (! $interpretation->is_current) {
            $current = Interpretation::where('study_id', $interpretation->study_id)
                ->where('study_type_id', $interpretation->study_type_id)
                ->where('is_current', true)
                ->first();
            $interpretation = $current ?? $interpretation;
        }

        $interpretation->load(['study.patient', 'study.doctor', 'study.branch', 'user', 'studyType']);

        $study = $interpretation->study;

        // QR → URL pública tokenizada del portal (mecanismo result_tokens, 72h).
        // Sin "usuario = ID / contraseña = fecha de nacimiento" (credencial adivinable).
        $token = ResultToken::issueFor($study);
        $portalUrl = PublicUrl::route('results.token', ['token' => $token->token]);

        // Firma/cédula: del APROBADOR cuando existe (separación autor/validador);
        // fallback al autor (comportamiento previo) si approved_by es null.
        $signer = $interpretation->approver ?? $interpretation->user;
        $signaturePath = null;
        if ($signer?->signature_path && Storage::disk('public')->exists($signer->signature_path)) {
            $signaturePath = Storage::disk('public')->path($signer->signature_path);
        }

        return Pdf::loadView('interpretation-pdf', [
            'interpretation' => $interpretation,
            'study' => $study,
            'patient' => $study->patient,
            'doctor' => $study->doctor,           // Médico tratante (que envía)
            'radiologist' => $signer, // Médico responsable que firma (aprobador o autor)
            'qrDataUri' => $this->qrDataUri($portalUrl),
            'portalUrl' => $portalUrl,
            'tokenExpiresAt' => $token->expires_at,
            'signaturePath' => $signaturePath,
            // Folio de integridad: hash del sello criptográfico (si el documento fue sellado).
            'sealHash' => \App\Models\DocumentSeal::where('sealable_type', \App\Models\Interpretation::class)
                ->where('sealable_id', $interpretation->id)->latest('id')->value('seal_hash'),
        ])->setPaper('letter');
    }

    /**
     * Nombre de archivo: "YYYY-MM-DD Apellidos Nombre.pdf".
     */
    public function filename(Interpretation $interpretation): string
    {
        $patient = $interpretation->study->patient;
        $name = trim("{$patient->paternal_last_name} {$patient->maternal_last_name} {$patient->first_name}");
        $date = $interpretation->study->study_date?->format('Y-m-d') ?? now()->format('Y-m-d');

        return "{$date} {$name}.pdf";
    }

    /**
     * QR en SVG (bacon-qr-code, PHP puro — sin Imagick/Chromium) embebido como data URI
     * para que dompdf lo rasterice dentro del documento.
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

<?php

namespace App\Mail;

use App\Models\Interpretation;
use App\Services\InterpretationPdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo de entrega de resultados al paciente:
 * mensaje en español con el PDF del reporte adjunto y el enlace tokenizado al portal.
 */
class InterpretationResultMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Interpretation $interpretation,
        public string $portalUrl,
    ) {}

    public function envelope(): Envelope
    {
        $studyType = $this->interpretation->studyType->name ?? 'estudio';

        return new Envelope(
            subject: "Resultados de su {$studyType} — " . config('branding.name'),
        );
    }

    public function content(): Content
    {
        $patient = $this->interpretation->study->patient;

        return new Content(
            view: 'emails.interpretation-result',
            with: [
                'patientName' => trim("{$patient->first_name} {$patient->paternal_last_name}"),
                'studyTypeName' => $this->interpretation->studyType->name ?? 'Estudio clínico',
                'studyDate' => $this->interpretation->study->study_date,
                'portalUrl' => $this->portalUrl,
            ],
        );
    }

    /**
     * Adjunta el PDF del reporte.
     */
    public function attachments(): array
    {
        $service = app(InterpretationPdfService::class);
        $pdf = $service->build($this->interpretation);

        return [
            Attachment::fromData(fn () => $pdf->output(), $service->filename($this->interpretation))
                ->withMime('application/pdf'),
        ];
    }
}

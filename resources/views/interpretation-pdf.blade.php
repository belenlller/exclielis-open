<!DOCTYPE html>
{{--
    PDF de resultados de interpretación (renderizado con dompdf, no en navegador).
    Contenido: membrete, médico tratante, datos del
    paciente, texto del hallazgo, firma + cédula del médico que interpreta, y QR de acceso
    al portal de resultados (URL pública tokenizada de result_tokens, vence a las 72 h).
--}}
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Interpretación - {{ config('branding.name') }}</title>
    <style>
        @page {
            margin: 150px 55px 110px 55px;
        }
        body {
            font-family: 'Helvetica', Arial, sans-serif;
            color: #0f172a;
            font-size: 12px;
            line-height: 1.55;
            margin: 0;
        }
        /* Membrete fijo en cada página */
        #membrete {
            position: fixed;
            top: -110px;
            left: 0;
            right: 0;
            height: 95px;
            border-bottom: 2px solid #0d9488;
            padding-bottom: 8px;
        }
        .brand-title {
            font-size: 20px;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
            letter-spacing: 0.5px;
        }
        .brand-subtitle {
            font-size: 9px;
            color: #0d9488;
            margin: 2px 0 0 0;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .brand-meta {
            font-size: 9px;
            color: #475569;
            margin-top: 4px;
        }
        /* Pie fijo con QR de acceso al portal */
        #pie {
            position: fixed;
            bottom: -100px;
            left: 0;
            right: 0;
            height: 92px;
            border-top: 1px solid #e2e8f0;
            padding-top: 8px;
            font-size: 8.5px;
            color: #475569;
        }
        .label {
            font-weight: bold;
            color: #475569;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .patient-card {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .patient-card td {
            padding: 6px 10px;
            border: 1px solid #e2e8f0;
            background-color: #f8fafc;
        }
        .report-title {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
            text-align: center;
            margin: 0 0 14px 0;
        }
        .report-content {
            text-align: justify;
            font-size: 12.5px;
            color: #1e293b;
        }
        .signature-section {
            margin-top: 40px;
            text-align: center;
            page-break-inside: avoid;
        }
        .signature-line {
            width: 260px;
            border-bottom: 1px solid #475569;
            margin: 0 auto 8px auto;
        }
        .doctor-name {
            font-weight: bold;
            color: #0f172a;
            margin: 0;
            font-size: 12.5px;
        }
        .doctor-title {
            font-size: 10px;
            color: #475569;
            margin: 1px 0 0 0;
        }
    </style>
</head>
<body>

    <!-- Membrete del centro (fijo en cada página) -->
    <div id="membrete">
        <table width="100%" style="border-collapse: collapse;">
            <tr>
                <td style="vertical-align: top;">
                    {{-- White-label: marca desde config/branding.php, nunca cliente fijo. --}}
                    <p class="brand-title">{{ config('branding.name') }}</p>
                    <p class="brand-subtitle">{{ config('branding.tagline') }}</p>
                    <p class="brand-meta">
                        {{ $study->branch->name ?? 'Matriz' }}@if(config('branding.address')) &bull; {{ config('branding.address') }}@endif @if(config('branding.website'))&bull; {{ config('branding.website') }}@endif
                    </p>
                </td>
                <td style="vertical-align: top; text-align: right;">
                    <div style="font-size: 12px; font-weight: bold; color: #0f172a;">REPORTE DE RESULTADOS</div>
                    <div style="font-size: 10px; color: #0d9488; font-weight: bold;">Folio interno: #{{ $study->id }}</div>
                    <div style="font-size: 9px; color: #475569; margin-top: 3px;">
                        Fecha del estudio: {{ \Carbon\Carbon::parse($study->study_date)->format('d/m/Y') }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Pie con QR de acceso al portal de resultados (fijo en cada página) -->
    <div id="pie">
        <table width="100%" style="border-collapse: collapse;">
            <tr>
                <td style="vertical-align: middle; padding-right: 12px;">
                    <div style="font-weight: bold; color: #0f172a; font-size: 9.5px; margin-bottom: 2px;">
                        PORTAL DE RESULTADOS PARA PACIENTES
                    </div>
                    <div>
                        Escanee el código QR para consultar y descargar este resultado en línea de forma segura.
                        El enlace es personal y vence el {{ $tokenExpiresAt->format('d/m/Y H:i') }} (72 horas).
                    </div>
                    <div style="margin-top: 3px; color: #0d9488; font-weight: bold;">{{ \App\Support\PublicUrl::route('results.portal') }}</div>
                    <div style="margin-top: 4px; color: #94a3b8;">
                        Documento generado electrónicamente.
                        Folio #{{ $study->id }} &bull; Versión {{ $interpretation->version }} del reporte.
                    </div>
                </td>
                <td style="width: 84px; text-align: right; vertical-align: middle;">
                    <img src="{{ $qrDataUri }}" width="80" height="80" alt="QR de acceso a resultados">
                </td>
            </tr>
        </table>
    </div>

    <!-- Datos del paciente y del estudio -->
    <table class="patient-card">
        <tr>
            <td width="16%"><span class="label">Paciente</span></td>
            <td width="40%"><strong>{{ $patient->paternal_last_name }} {{ $patient->maternal_last_name }} {{ $patient->first_name }}</strong></td>
            <td width="16%"><span class="label">Edad / Sexo</span></td>
            <td width="28%">{{ $patient->age !== null ? $patient->age . ' años' : 'N/D' }} / {{ $patient->sex === 'M' ? 'Masculino' : 'Femenino' }}</td>
        </tr>
        <tr>
            <td><span class="label">Médico tratante</span></td>
            <td>{{ $doctor?->name ?? 'A QUIEN CORRESPONDA' }}</td>
            <td><span class="label">Fecha de nacimiento</span></td>
            <td>{{ $patient->birth_date ? \Carbon\Carbon::parse($patient->birth_date)->format('d/m/Y') : 'N/D' }}</td>
        </tr>
    </table>

    {{-- Texto del reporte (versión VIGENTE de la interpretación, inmutable, NOM-004).
         Las capturas de la aplicación son texto plano: se escapa. Un texto importado puede venir
         en HTML: App\Support\ReportHtml lo rearma con etiquetas de formato y sin atributos, nunca
         se imprime tal cual. --}}
    <h2 class="report-title">{{ $interpretation->studyType->name }}</h2>
    <div class="report-content">
        {!! \App\Support\ReportHtml::paraPdf($interpretation->text) !!}
    </div>

    <!-- Firma del médico que interpreta -->
    <div class="signature-section">
        @if ($signaturePath)
            <img src="{{ $signaturePath }}" style="height: 90px; margin-bottom: 4px;" alt="Firma del médico">
        @else
            <div style="height: 50px;"></div>
        @endif
        <div class="signature-line"></div>
        <p class="doctor-name">{{ $radiologist?->name ?? 'Médico interpretante' }}</p>
        <p class="doctor-title">{{ config('branding.signature_title') }}</p>
        @if ($radiologist?->professional_id)
            <p class="doctor-title">Cédula profesional: {{ $radiologist->professional_id }}</p>
        @endif
        @if (!empty($sealHash))
            {{-- Folio de integridad: sello criptográfico SHA-256 del documento aprobado --}}
            <p class="doctor-title" style="font-size:7px; color:#94a3b8;">Folio de integridad: {{ strtoupper(substr($sealHash, 0, 16)) }}</p>
        @endif
        @if ($interpretation->approved_at)
            <p class="doctor-title">Aprobado el {{ $interpretation->approved_at->format('d/m/Y H:i') }}</p>
        @endif
    </div>

</body>
</html>

<!DOCTYPE html>
{{--
    HOJA DE RESULTADOS DE ANALITO, renderizada con dompdf (no en navegador).
    El entregable central del laboratorio: tabla de analitos con valor + unidad UCUM + rango de
    referencia + bandera fuera-de-rango DERIVADA server-side (Result::flagDescriptor(), nunca
    cacheada), con folio y QR de acceso al portal de resultados (result_tokens, 72 h).

    White-label: el nombre del laboratorio se lee de config('app.name'); NUNCA se
    hardcodea un cliente (a diferencia de interpretation-pdf/payment-receipt, deuda heredada).
--}}
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Hoja de Resultados — {{ $brand }}</title>
    <style>
        @page { margin: 150px 55px 110px 55px; }
        body { font-family: 'Helvetica', Arial, sans-serif; color: #0f172a; font-size: 12px; line-height: 1.5; margin: 0; }
        #membrete { position: fixed; top: -110px; left: 0; right: 0; height: 95px; border-bottom: 2px solid #0d9488; padding-bottom: 8px; }
        .brand-title { font-size: 20px; font-weight: bold; color: #0f172a; margin: 0; letter-spacing: 0.5px; }
        .brand-subtitle { font-size: 9px; color: #0d9488; margin: 2px 0 0 0; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .brand-meta { font-size: 9px; color: #475569; margin-top: 4px; }
        #pie { position: fixed; bottom: -100px; left: 0; right: 0; height: 92px; border-top: 1px solid #e2e8f0; padding-top: 8px; font-size: 8.5px; color: #475569; }
        .patient-card { width: 100%; border-collapse: collapse; margin: 4px 0 14px 0; }
        .patient-card td { padding: 3px 4px; font-size: 11px; }
        .label { font-size: 8.5px; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; }
        h2.report-title { font-size: 13px; color: #0f172a; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; margin: 8px 0 6px 0; }
        table.results { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.results th { background: #f1f5f9; color: #334155; font-size: 9px; text-transform: uppercase; letter-spacing: 0.4px; text-align: left; padding: 5px 6px; border-bottom: 1px solid #cbd5e1; }
        table.results td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; font-size: 11px; vertical-align: top; }
        .val { font-weight: bold; }
        .flag { font-size: 9px; font-weight: bold; }
        .flag-rose { color: #be123c; }
        .flag-amber { color: #b45309; }
        .flag-emerald { color: #047857; }
        .flag-slate { color: #64748b; }
        .pending { color: #94a3b8; font-style: italic; }
    </style>
</head>
<body>

    <div id="membrete">
        <table width="100%" style="border-collapse: collapse;">
            <tr>
                <td style="vertical-align: top;">
                    <p class="brand-title">{{ $brand }}</p>
                    <p class="brand-subtitle">Laboratorio Clínico</p>
                    <p class="brand-meta">{{ $study->branch->name ?? 'Matriz' }}</p>
                </td>
                <td style="vertical-align: top; text-align: right;">
                    <div style="font-size: 12px; font-weight: bold; color: #0f172a;">HOJA DE RESULTADOS</div>
                    <div style="font-size: 10px; color: #0d9488; font-weight: bold;">Folio: #{{ $study->id }}</div>
                    <div style="font-size: 9px; color: #475569; margin-top: 3px;">
                        Fecha del estudio: {{ \Carbon\Carbon::parse($study->study_date)->format('d/m/Y') }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div id="pie">
        <table width="100%" style="border-collapse: collapse;">
            <tr>
                <td style="vertical-align: middle; padding-right: 12px;">
                    <div style="font-weight: bold; color: #0f172a; font-size: 9.5px; margin-bottom: 2px;">PORTAL DE RESULTADOS PARA PACIENTES</div>
                    <div>Escanee el código QR para consultar este resultado en línea de forma segura.
                        El enlace es personal y vence el {{ $tokenExpiresAt->format('d/m/Y H:i') }} (72 horas).</div>
                    <div style="margin-top: 3px; color: #0d9488; font-weight: bold;">{{ \App\Support\PublicUrl::route('results.portal') }}</div>
                    <div style="margin-top: 4px; color: #94a3b8;">
                        Documento clínico oficial generado electrónicamente. Los valores de referencia dependen de la edad y el sexo del paciente al momento de la medición.
                        Folio #{{ $study->id }}.
                    </div>
                </td>
                <td style="width: 84px; text-align: right; vertical-align: middle;">
                    <img src="{{ $qrDataUri }}" width="80" height="80" alt="QR de acceso a resultados">
                </td>
            </tr>
        </table>
    </div>

    <table class="patient-card">
        <tr>
            <td width="16%"><span class="label">Paciente</span></td>
            <td width="40%"><strong>@if($patient){{ $patient->paternal_last_name }} {{ $patient->maternal_last_name }} {{ $patient->first_name }}@else N/D @endif</strong></td>
            <td width="16%"><span class="label">Edad / Sexo</span></td>
            <td width="28%">
                @if($patient){{ $patient->age !== null ? $patient->age . ' años' : 'N/D' }} / {{ $patient->sex ?? 'N/D' }}@else N/D @endif
            </td>
        </tr>
        <tr>
            <td><span class="label">Fecha de nacimiento</span></td>
            <td>@if($patient && $patient->birth_date){{ \Carbon\Carbon::parse($patient->birth_date)->format('d/m/Y') }}@else N/D @endif</td>
            <td><span class="label">Emitida</span></td>
            <td>{{ now()->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    <h2 class="report-title">Resultados de laboratorio</h2>

    <table class="results">
        <thead>
            <tr>
                <th width="34%">Analito</th>
                <th width="20%">Resultado</th>
                <th width="14%">Unidad</th>
                <th width="20%">Referencia</th>
                <th width="12%">Bandera</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>
                        {{ $row['name'] }}
                        @if($row['loinc_code'])<div style="font-size:8px;color:#94a3b8;">LOINC {{ $row['loinc_code'] }}</div>@endif
                    </td>
                    @if($row['result'] === null)
                        <td colspan="4" class="pending">Pendiente de captura</td>
                    @else
                        <td class="val">
                            @if($row['result']->value_num !== null){{ rtrim(rtrim((string) $row['result']->value_num, '0'), '.') }}@endif
                            @if($row['result']->value_text){{ $row['result']->value_text }}@endif
                        </td>
                        <td>{{ $row['result']->unit_ucum ?? '—' }}</td>
                        <td>{{ $row['range_label'] ?? '—' }}</td>
                        <td class="flag flag-{{ $row['flag']['color'] ?? 'slate' }}">
                            {{ $row['flag']['symbol'] ?? '' }} {{ $row['flag']['label'] ?? '' }}
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5" class="pending">Este estudio no tiene analitos ordenados.</td></tr>
            @endforelse
        </tbody>
    </table>

</body>
</html>

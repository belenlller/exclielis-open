@php
    use Carbon\Carbon;

    // Formateador de moneda (es-MX). Todas las cifras vienen ya calculadas server-side.
    $money = fn ($v) => '$' . number_format((float) $v, 2, '.', ',');

    $methodLabels = [
        'efectivo' => 'EFECTIVO',
        'debito'   => 'TARJETA DE DÉBITO',
        'credito'  => 'TARJETA DE CRÉDITO',
        'cheque'   => 'CHEQUE',
    ];
    $methodLabel = $methodLabels[$payment->payment_method] ?? strtoupper($payment->payment_method);

    $patientName = $patient
        ? trim("{$patient->paternal_last_name} {$patient->maternal_last_name}, {$patient->first_name}")
        : 'PÚBLICO EN GENERAL';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Nota de Venta #{{ $payment->receipt_folio }} - {{ config('branding.name') }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Helvetica Neue', 'Helvetica', Arial, sans-serif;
            color: #1f2933;
            margin: 0;
            padding: 40px;
            font-size: 13px;
            line-height: 1.5;
            background: #ffffff;
        }
        .sheet {
            max-width: 720px;
            margin: 0 auto;
        }
        .num { font-variant-numeric: tabular-nums; }

        /* Encabezado / membrete */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #1f2933;
            padding-bottom: 14px;
            margin-bottom: 20px;
        }
        .brand-title {
            font-size: 20px;
            font-weight: 700;
            margin: 0;
            letter-spacing: 0.5px;
        }
        .brand-sub {
            font-size: 10px;
            color: #52606d;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 2px;
        }
        .brand-addr {
            font-size: 10px;
            color: #52606d;
            margin-top: 6px;
        }
        .doc-meta { text-align: right; }
        .doc-type {
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .doc-folio {
            font-size: 16px;
            font-weight: 700;
            margin-top: 2px;
        }
        .doc-date {
            font-size: 11px;
            color: #52606d;
            margin-top: 4px;
        }

        /* Datos del paciente */
        .info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .info td {
            padding: 6px 10px;
            border: 1px solid #d9dde3;
            vertical-align: top;
        }
        .label {
            font-size: 10px;
            font-weight: 700;
            color: #52606d;
            text-transform: uppercase;
            width: 18%;
            white-space: nowrap;
        }

        /* Tabla de servicios */
        .items {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .items thead th {
            background: #f0f2f5;
            border-bottom: 2px solid #1f2933;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #3e4c59;
            padding: 8px 10px;
            text-align: left;
        }
        .items thead th.r { text-align: right; }
        .items thead th.c { text-align: center; }
        .items tbody td {
            padding: 7px 10px;
            border-bottom: 1px solid #e4e7eb;
        }
        .items tbody td.r { text-align: right; }
        .items tbody td.c { text-align: center; }

        /* Totales */
        .totals { width: 100%; }
        .totals-box {
            width: 280px;
            margin-left: auto;
        }
        .totals-box .row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
            font-size: 13px;
        }
        .totals-box .row.muted { color: #52606d; }
        .totals-box .row.grand {
            border-top: 2px solid #1f2933;
            margin-top: 6px;
            padding-top: 8px;
            font-size: 16px;
            font-weight: 700;
        }

        .pay-method {
            margin-top: 18px;
            padding: 10px 12px;
            border: 1px solid #d9dde3;
            background: #f7f8fa;
            font-size: 12px;
        }
        .pay-method .label { display: inline; width: auto; }

        .notes {
            margin-top: 14px;
            font-size: 11px;
            color: #52606d;
        }

        .footer {
            margin-top: 28px;
            border-top: 1px solid #e4e7eb;
            padding-top: 12px;
            font-size: 10px;
            color: #7b8794;
            text-align: center;
        }

        .toolbar { text-align: right; margin-bottom: 18px; }
        .btn-print {
            padding: 8px 18px;
            background: #0d9488;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 12px;
        }

        @media print {
            body { padding: 0; }
            .no-print { display: none; }
            .sheet { max-width: none; }
        }
    </style>
</head>
<body>
    <div class="sheet">

        <div class="toolbar no-print">
            <button class="btn-print" onclick="window.print()">Imprimir nota</button>
        </div>

        <!-- Membrete -->
        <div class="header">
            <div>
                {{-- White-label: marca desde config/branding.php, nunca cliente fijo. --}}
                <h1 class="brand-title">{{ config('branding.name') }}</h1>
                <div class="brand-sub">{{ config('branding.tagline') }}</div>
                @if($payment->branch?->address)
                    <div class="brand-addr">{{ $payment->branch->address }}</div>
                @endif
            </div>
            <div class="doc-meta">
                <div class="doc-type">Nota de Venta</div>
                {{-- Folio consecutivo global de la nota (ReceiptFolioService) --}}
                <div class="doc-folio num">No. {{ $payment->receipt_folio }}</div>
                <div class="doc-date num">Pago #{{ $payment->id }} &bull; {{ Carbon::parse($payment->created_at)->format('d/m/Y H:i') }}</div>
                @if($payment->billing_folio)
                    <div class="doc-date">Folio fiscal: {{ $payment->billing_folio }}</div>
                @endif
            </div>
        </div>

        <!-- Datos del paciente / cobro -->
        <table class="info">
            <tr>
                <td class="label">Paciente</td>
                <td><strong>{{ $patientName }}</strong></td>
                <td class="label">Tel.</td>
                <td class="num">{{ trim(($patient?->phone_primary ?? '') . ' ' . ($patient?->phone_secondary ?? '')) ?: '—' }}</td>
            </tr>
            <tr>
                <td class="label">Médico tratante</td>
                <td>{{ $referringDoctor?->name ?? '—' }}</td>
                <td class="label">Sucursal</td>
                <td>{{ $payment->branch?->name ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Atendió</td>
                <td>{{ $payment->collectedBy?->name ?? '—' }}</td>
                <td class="label">Fecha</td>
                <td class="num">{{ Carbon::parse($payment->created_at)->format('d/m/Y') }}</td>
            </tr>
        </table>

        <!-- Desglose de servicios -->
        <table class="items">
            <thead>
                <tr>
                    <th>Concepto</th>
                    <th class="c">Cant.</th>
                    <th class="r">P. Unit.</th>
                    <th class="r">Importe</th>
                </tr>
            </thead>
            <tbody>
                @forelse($lines as $line)
                    <tr>
                        <td>{{ $line['concept'] }}</td>
                        <td class="c num">{{ $line['quantity'] }}</td>
                        <td class="r num">{{ $money($line['unit_price']) }}</td>
                        <td class="r num">{{ $money($line['amount']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="text-align:center; color:#7b8794;">Sin servicios registrados.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <!-- Totales (todos derivados de montos guardados) -->
        <div class="totals">
            <div class="totals-box">
                <div class="row muted">
                    <span>Subtotal</span>
                    <span class="num">{{ $money($grossSubtotal) }}</span>
                </div>
                @if($discount > 0)
                    <div class="row muted">
                        <span>Descuento</span>
                        <span class="num">-{{ $money($discount) }}</span>
                    </div>
                @endif
                <div class="row muted">
                    <span>IVA (16%)</span>
                    <span class="num">{{ $money($tax) }}</span>
                </div>
                <div class="row grand">
                    <span>TOTAL</span>
                    <span class="num">{{ $money($total) }}</span>
                </div>
            </div>
        </div>

        <!-- Forma de pago -->
        <div class="pay-method">
            <span class="label">Forma de pago:</span> {{ $methodLabel }}
        </div>

        @if($payment->notes)
            <div class="notes"><strong>Observaciones:</strong> {{ $payment->notes }}</div>
        @endif

        <div class="footer">
            Documento informativo de cobro. No es un comprobante fiscal (CFDI).<br>
            {{ config('branding.name') }} &bull; Gracias por su preferencia.
        </div>

    </div>
</body>
</html>

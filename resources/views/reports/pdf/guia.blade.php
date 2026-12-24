<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Guía {{ $guide->num_guia }}</title>
    <style>
        body { color: #17243b; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { margin-bottom: 3px; } table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { border: 1px solid #d9e0ea; padding: 7px; text-align: left; } th { background: #edf4ff; }
        .right { text-align: right; } .muted { color: #536176; }
    </style>
</head>
<body>
    <h1>GUÍA DE REMISIÓN N.º {{ $guide->num_guia }}</h1>
    <p class="muted">SIGRExpress · {{ $guide->fecha_emision?->format('d/m/Y H:i') }}</p>
    <table>
        <tr><th>Origen</th><td>{{ $guide->origen_completo }}</td></tr>
        <tr><th>Destino</th><td>{{ $guide->destino_completo }}</td></tr>
        <tr><th>Remitente</th><td>{{ $guide->nom_remitente }} · {{ $guide->dni_remitente }}</td></tr>
        <tr><th>Destinatario</th><td>{{ $guide->nom_destinatario }} {{ $guide->dni_destinatario ? '· '.$guide->dni_destinatario : '' }}</td></tr>
        <tr><th>Forma de pago</th><td>{{ $guide->formaPago?->descripcion ?? '—' }}</td></tr>
        <tr><th>Estado de cobro</th><td>{{ $guide->estatus_cobro ?? '—' }}</td></tr>
    </table>
    <table>
        <thead><tr><th>Descripción</th><th>Cantidad</th><th class="right">Valor unitario</th><th class="right">Subtotal</th></tr></thead>
        <tbody>
            @foreach ($guide->detalles as $detail)
                <tr><td>{{ $detail->descripcion }}</td><td>{{ $detail->cantidad }}</td><td class="right">${{ number_format((float) $detail->v_unitario, 2) }}</td><td class="right">${{ number_format((float) $detail->v_parcial, 2) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr><th colspan="3" class="right">Valor de la guía</th><th class="right">${{ number_format((float) $guide->valor_guia, 2) }}</th></tr></tfoot>
    </table>
</body>
</html>

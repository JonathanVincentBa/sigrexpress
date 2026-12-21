@extends('components.layouts.app')

@section('title', 'Reportes Gerenciales')

@section('contenido')
    @php
        $reportMeta = [
            'cliente_xfacturar' => ['label' => 'Guías por facturar (por cliente)', 'bloque' => 'cliente'],
            'cliente_xfacturar_canceladas' => [
                'label' => 'Guías por facturar canceladas (por cliente)',
                'bloque' => 'cliente',
            ],
            'cliente_xfacturar_xpagar' => [
                'label' => 'Guías por facturar pendientes de pago (por cliente)',
                'bloque' => 'cliente',
            ],
            'cliente_xfacturar_xpagar_todos' => [
                'label' => 'Guías por facturar pendientes (Todos los clientes)',
                'bloque' => 'ninguno',
            ],
            'cliente_todas_formas_pago' => [
                'label' => 'Historial completo (Todas las formas de pago)',
                'bloque' => 'cliente',
            ],
            'manifiesto_destino' => ['label' => 'Manifiesto por ciudades de destino', 'bloque' => 'destino'],
            'manifiesto_origen' => ['label' => 'Manifiesto por ciudad de origen', 'bloque' => 'origen'],
            'cobro_pendiente' => ['label' => 'Guías pendientes de pago (Al cobro)', 'bloque' => 'destino'],
            'cobro_pagado' => ['label' => 'Guías pagadas (Al cobro)', 'bloque' => 'destino'],
            'cierres_diarios' => ['label' => 'Cierre de caja diario por usuario', 'bloque' => 'usuario'],
            'sucursal_xfacturar_canceladas' => [
                'label' => 'Guías por facturar canceladas (por ciudad origen)',
                'bloque' => 'origen',
            ],
            'sucursal_xfacturar_xpagar' => [
                'label' => 'Guías por facturar pendientes (por ciudad origen)',
                'bloque' => 'origen',
            ],
            'anuladas' => ['label' => 'Reporte de guías anuladas', 'bloque' => 'ninguno'],
        ];
        $tipoActual = old('tipo_reporte', '');
    @endphp

    <style>
        .rep-stack {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .rep-hero {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 20px 24px;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #185abc;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 2px 8px rgb(23 36 59 / 4%);
        }

        .rep-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .rep-chip {
            padding: 8px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
            font-size: 12px;
        }

        .rep-chip span {
            display: block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #77849a;
        }

        .rep-chip strong {
            color: #17243b;
            font-weight: 650;
        }

        .rep-section {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #fff;
            overflow: visible;
            box-shadow: 0 2px 8px rgb(23 36 59 / 4%);
        }

        .rep-sec-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 16px 22px;
            border-bottom: 1px solid #e8edf4;
            background: #f8fafc;
            border-radius: 12px 12px 0 0;
        }

        .rep-sec-head p {
            margin: 3px 0 0;
            font-size: 12px;
            color: #77849a;
        }

        .rep-blocks {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            padding: 20px 22px;
        }

        .rep-card {
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 18px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #fff;
            transition: opacity .12s ease, background .12s ease, border-color .12s ease;
        }

        .rep-card.is-disabled {
            background: #f8fafc;
            opacity: .68;
        }

        .rep-card-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f1f5f9;
        }

        .rep-tag {
            display: block;
            font-size: 10.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #185abc;
        }

        .rep-card h3 {
            margin: 2px 0 0;
            font-size: 14px;
            font-weight: 700;
            color: #17243b;
        }

        .rep-card-desc {
            margin: 4px 0 0;
            font-size: 12px;
            color: #77849a;
        }

        .rep-pill {
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            color: #475569;
            white-space: nowrap;
        }

        .rep-pill.on {
            border-color: #bfdbfe;
            background: #eff6ff;
            color: #1d4ed8;
        }

        .rep-locked {
            padding: 10px 12px;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            background: rgb(255 255 255 / 75%);
            font-size: 12px;
            color: #64748b;
        }

        .rep-alert {
            padding: 12px 16px;
            border: 1px solid #fecaca;
            border-radius: 10px;
            background: #fef2f2;
            color: #991b1b;
            font-size: 12.5px;
            margin-bottom: 16px;
        }

        .rep-alert ul {
            margin: 6px 0 0 18px;
            padding: 0;
        }

        @media (max-width: 900px) {
            .rep-blocks {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="rep-stack">
        {{-- Encabezado --}}
        <div class="rep-hero">
            <div>
                <div class="eyebrow" style="margin-bottom: 4px;">
                    Analítica y Control Gerencial
                    <span style="color:#cbd5e1">•</span>
                    <span id="rep-active-label" style="color:#536176; text-transform:none; letter-spacing:0;">
                        {{ $reportMeta[$tipoActual]['label'] ?? 'Selecciona tu reporte' }}
                    </span>
                </div>
                <h1>Centro de Reportes Gerenciales</h1>
                <p class="welcome-copy" style="margin-top: 4px;">
                    Selecciona el tipo de informe y utiliza los bloques habilitados para exportar a PDF o Excel.
                </p>
            </div>

            <div class="rep-chips">
                <div class="rep-chip">
                    <span>Período activo</span>
                    <strong id="rep-period-text">{{ old('fecha_inicio', date('Y-m-01')) }} —
                        {{ old('fecha_final', date('Y-m-d')) }}</strong>
                </div>
                <a href="{{ \Illuminate\Support\Facades\Route::has('reports.cierre.usuario') ? route('reports.cierre.usuario') : '#' }}"
                    class="button secondary">
                    Mi Cierre de Caja Hoy
                </a>
            </div>
        </div>

        {{-- Panel de parámetros --}}
        <section class="rep-section">
            <form action="{{ route('reports.generar') }}" method="POST" autocomplete="off" id="form-reportes">
                @csrf

                <div class="rep-sec-head">
                    <div>
                        <h2>Parámetros y criterios de consulta</h2>
                        <p id="rep-helper-text">
                            Selecciona tu reporte para habilitar únicamente los filtros requeridos por la consulta.
                        </p>
                    </div>

                    <div class="heading-actions">
                        <button type="submit" name="formato" value="pdf" class="button danger" id="btn-pdf" disabled>
                            Generar Reporte PDF
                        </button>
                        <button type="submit" name="formato" value="excel" class="button primary" id="btn-excel" disabled>
                            Exportar a Excel
                        </button>
                    </div>
                </div>

                <div style="padding: 20px 22px 0;">
                    @if ($errors->any())
                        <div class="rep-alert">
                            <strong>Revisa los campos obligatorios:</strong>
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                <div class="rep-blocks">
                    {{-- BLOQUE 01: Tipo de reporte y rango de fechas --}}
                    <div class="rep-card" id="card-bloque-01">
                        <div class="rep-card-top">
                            <div>
                                <span class="rep-tag">Bloque 01</span>
                                <h3>Tipo de Reporte y Rango de Fechas</h3>
                                <p class="rep-card-desc">Requerido en todas las consultas de guías, manifiestos, cobros y
                                    cierres.</p>
                            </div>
                            <span class="rep-pill on">Principal</span>
                        </div>

                        <div class="form-grid">
                            <div class="field field-wide">
                                <label for="tipo_reporte">Tipo de reporte <span style="color:#b42318">*</span></label>
                                <select name="tipo_reporte" id="tipo_reporte"
                                    data-placeholder="-- Selecciona tu reporte --" required>
                                    <option value="">-- Selecciona tu reporte --</option>
                                    <optgroup label="Reportes por Cliente">
                                        <option value="cliente_xfacturar" data-filtro="cliente"
                                            {{ $tipoActual === 'cliente_xfacturar' ? 'selected' : '' }}>Guías por facturar
                                            (por cliente)</option>
                                        <option value="cliente_xfacturar_canceladas" data-filtro="cliente"
                                            {{ $tipoActual === 'cliente_xfacturar_canceladas' ? 'selected' : '' }}>Guías por
                                            facturar canceladas (por cliente)</option>
                                        <option value="cliente_xfacturar_xpagar" data-filtro="cliente"
                                            {{ $tipoActual === 'cliente_xfacturar_xpagar' ? 'selected' : '' }}>Guías por
                                            facturar pendientes de pago (por cliente)</option>
                                        <option value="cliente_xfacturar_xpagar_todos" data-filtro="ninguno"
                                            {{ $tipoActual === 'cliente_xfacturar_xpagar_todos' ? 'selected' : '' }}>Guías
                                            por facturar pendientes (Todos los clientes)</option>
                                        <option value="cliente_todas_formas_pago" data-filtro="cliente"
                                            {{ $tipoActual === 'cliente_todas_formas_pago' ? 'selected' : '' }}>Historial
                                            completo (Todas las formas de pago)</option>
                                    </optgroup>
                                    <optgroup label="Manifiestos y Control Al Cobro">
                                        <option value="manifiesto_destino" data-filtro="destino"
                                            {{ $tipoActual === 'manifiesto_destino' ? 'selected' : '' }}>Manifiesto por
                                            ciudades de destino</option>
                                        <option value="manifiesto_origen" data-filtro="origen"
                                            {{ $tipoActual === 'manifiesto_origen' ? 'selected' : '' }}>Manifiesto por
                                            ciudad de origen</option>
                                        <option value="cobro_pendiente" data-filtro="destino"
                                            {{ $tipoActual === 'cobro_pendiente' ? 'selected' : '' }}>Guías pendientes de
                                            pago (Al cobro)</option>
                                        <option value="cobro_pagado" data-filtro="destino"
                                            {{ $tipoActual === 'cobro_pagado' ? 'selected' : '' }}>Guías pagadas (Al cobro)
                                        </option>
                                    </optgroup>
                                    <optgroup label="Control de Sucursales, Caja y Auditoría">
                                        <option value="cierres_diarios" data-filtro="usuario"
                                            {{ $tipoActual === 'cierres_diarios' ? 'selected' : '' }}>Cierre de caja diario
                                            por usuario</option>
                                        <option value="sucursal_xfacturar_canceladas" data-filtro="origen"
                                            {{ $tipoActual === 'sucursal_xfacturar_canceladas' ? 'selected' : '' }}>Guías
                                            por facturar canceladas (por ciudad origen)</option>
                                        <option value="sucursal_xfacturar_xpagar" data-filtro="origen"
                                            {{ $tipoActual === 'sucursal_xfacturar_xpagar' ? 'selected' : '' }}>Guías por
                                            facturar pendientes (por ciudad origen)</option>
                                        <option value="anuladas" data-filtro="ninguno"
                                            {{ $tipoActual === 'anuladas' ? 'selected' : '' }}>Reporte de guías anuladas
                                        </option>
                                    </optgroup>
                                </select>
                            </div>

                            <div class="field">
                                <label for="fecha_inicio">Fecha inicial <span style="color:#b42318">*</span></label>
                                <input type="date" name="fecha_inicio" id="fecha_inicio" class="control"
                                    value="{{ old('fecha_inicio', date('Y-m-01')) }}" max="{{ date('Y-m-d') }}" required>
                            </div>

                            <div class="field">
                                <label for="fecha_final">Fecha final <span style="color:#b42318">*</span></label>
                                <input type="date" name="fecha_final" id="fecha_final" class="control"
                                    value="{{ old('fecha_final', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" required>
                            </div>
                        </div>
                    </div>

                    {{-- BLOQUE 02: Cliente / Remitente --}}
                    <div class="rep-card is-disabled" id="card-bloque-02">
                        <div class="rep-card-top">
                            <div>
                                <span class="rep-tag">Bloque 02</span>
                                <h3>Cliente / Remitente</h3>
                                <p class="rep-card-desc">Requerido en reportes por cliente (`nom_remitente`).</p>
                            </div>
                            <span class="rep-pill" id="pill-bloque-02">Inhabilitado</span>
                        </div>

                        <div class="rep-locked" id="lock-bloque-02">
                            Selecciona un reporte por cliente en el Bloque 01 para habilitar este filtro.
                        </div>

                        <div class="field" id="wrap-cliente" style="display: none;">
                            <label for="nom_remitente">Seleccione un cliente <span style="color:#b42318">*</span></label>
                            <x-searchable-select name="nom_remitente" id="nom_remitente" class="control"
                                data-placeholder="Cliente" data-ajax-url="{{ route('reports.clientes.buscar') }}"
                                aria-label="Cliente" required>
                                <option value="">Cliente</option>
                                @foreach ($personas as $per)
                                    <option value="{{ $per->nom_remitente }}"
                                        {{ old('nom_remitente') === $per->nom_remitente ? 'selected' : '' }}>
                                        {{ $per->nom_remitente }}
                                    </option>
                                @endforeach
                            </x-searchable-select>
                        </div>
                    </div>

                    {{-- BLOQUE 03: Origen y Destinos --}}
                    <div class="rep-card is-disabled" id="card-bloque-03">
                        <div class="rep-card-top">
                            <div>
                                <span class="rep-tag">Bloque 03</span>
                                <h3>Origen y Ciudades de Destino</h3>
                                <p class="rep-card-desc">Requerido según el reporte: ciudad/sucursal de origen o ciudades
                                    de destino.</p>
                            </div>
                            <span class="rep-pill" id="pill-bloque-03">Inhabilitado</span>
                        </div>

                        <div class="rep-locked" id="lock-bloque-03">
                            Selecciona un manifiesto, reporte al cobro o por sucursal en el Bloque 01.
                        </div>

                        @foreach (['origen', 'destino'] as $direccion)
                            <div class="field" id="wrap-ubicaciones-{{ $direccion }}" style="display: none;">
                                <label for="ubicaciones_{{ $direccion }}">Ciudad y agencia de {{ $direccion }} (múltiple)</label>
                                <select name="ubicaciones_{{ $direccion }}[]" id="ubicaciones_{{ $direccion }}" data-placeholder="Busca ciudad o agencia de {{ $direccion }}" multiple size="8" disabled>
                                    @foreach ($opcionesUbicaciones as $valor => $opcion)
                                        <option value="{{ $valor }}" {{ in_array($valor, (array) old('ubicaciones_'.$direccion, []), true) ? 'selected' : '' }}>{{ $opcion['etiqueta'] }}</option>
                                    @endforeach
                                </select>
                                <small>Mantén Ctrl (o Cmd) para seleccionar varias opciones.</small>
                                <button type="button" class="button secondary" data-limpiar-ubicaciones="{{ $direccion }}">
                                    Limpiar {{ $direccion }}
                                </button>
                            </div>
                        @endforeach
                    </div>

                    {{-- BLOQUE 04: Usuario de Caja --}}
                    <div class="rep-card is-disabled" id="card-bloque-04">
                        <div class="rep-card-top">
                            <div>
                                <span class="rep-tag">Bloque 04</span>
                                <h3>Usuario de Caja</h3>
                                <p class="rep-card-desc">Requerido para cierre de caja diario por usuario (`id_users`).</p>
                            </div>
                            <span class="rep-pill" id="pill-bloque-04">Inhabilitado</span>
                        </div>

                        <div class="rep-locked" id="lock-bloque-04">
                            Selecciona "Cierre de caja diario por usuario" en el Bloque 01 para habilitar este filtro.
                        </div>

                        <div class="field" id="wrap-usuario" style="display: none;">
                            <label for="id_users">Seleccione un usuario <span style="color:#b42318">*</span></label>
                            <select name="id_users" id="id_users" data-placeholder="-- Busca un usuario --">
                                <option value="">-- Busca un usuario --</option>
                                @foreach ($usuarios as $use)
                                    <option value="{{ $use->id }}"
                                        {{ (string) old('id_users') === (string) $use->id ? 'selected' : '' }}>
                                        {{ $use->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        (function() {
            function setupReportsView() {
                const container = document.querySelector('.rep-stack');
                if (!container || container.dataset.repInit === '1') return;
                container.dataset.repInit = '1';

                const tipo = document.getElementById('tipo_reporte');
                const btnPdf = document.getElementById('btn-pdf');
                const btnExcel = document.getElementById('btn-excel');
                const activeLabel = document.getElementById('rep-active-label');
                const fechaIni = document.getElementById('fecha_inicio');
                const fechaFin = document.getElementById('fecha_final');
                const periodText = document.getElementById('rep-period-text');

                if (!tipo || !btnPdf || !btnExcel) return;

                const cards = {
                    b2: document.getElementById('card-bloque-02'),
                    b3: document.getElementById('card-bloque-03'),
                    b4: document.getElementById('card-bloque-04'),
                };
                const pills = {
                    b2: document.getElementById('pill-bloque-02'),
                    b3: document.getElementById('pill-bloque-03'),
                    b4: document.getElementById('pill-bloque-04'),
                };
                const locks = {
                    b2: document.getElementById('lock-bloque-02'),
                    b3: document.getElementById('lock-bloque-03'),
                    b4: document.getElementById('lock-bloque-04'),
                };
                const wraps = {
                    cliente: document.getElementById('wrap-cliente'),
                    usuario: document.getElementById('wrap-usuario'),
                };
                const inputs = {
                    cliente: document.getElementById('nom_remitente'),
                    usuario: document.getElementById('id_users'),
                };
                const ubicaciones = {
                    origen: document.getElementById('ubicaciones_origen'),
                    destino: document.getElementById('ubicaciones_destino'),
                };
                document.querySelectorAll('[data-limpiar-ubicaciones]').forEach(button => {
                    button.addEventListener('click', () => {
                        const select = ubicaciones[button.dataset.limpiarUbicaciones];
                        Array.from(select.options).forEach(option => { option.selected = false; });
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                });

                function setCardState(key, enabled, lockMessage) {
                    if (!cards[key] || !pills[key] || !locks[key]) return;
                    cards[key].classList.toggle('is-disabled', !enabled);
                    pills[key].classList.toggle('on', enabled);
                    pills[key].textContent = enabled ? 'Habilitado' : 'Inhabilitado';
                    locks[key].style.display = enabled ? 'none' : 'block';
                    if (!enabled && lockMessage) {
                        locks[key].textContent = lockMessage;
                    }
                }

                function clearFilterValue(key, keepIfActive) {
                    if (keepIfActive) return;
                    const el = inputs[key];
                    if (!el) return;
                    if (el.multiple) {
                        Array.from(el.options).forEach(opt => { opt.selected = false; });
                    } else {
                        el.value = '';
                    }
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                }

                function sync(resetUnused = true) {
                    const opt = tipo.options[tipo.selectedIndex];
                    const filtro = opt ? opt.getAttribute('data-filtro') : '';
                    const hasType = Boolean(tipo.value);

                    if (activeLabel) {
                        activeLabel.textContent = hasType && opt ? opt.text.trim() : 'Selecciona tu reporte';
                    }

                    btnPdf.disabled = !hasType;
                    btnExcel.disabled = !hasType;

                    Object.values(wraps).forEach(el => { if (el) el.style.display = 'none'; });
                    Object.values(inputs).forEach(el => { if (el) el.required = false; });

                    if (resetUnused) {
                        clearFilterValue('cliente', hasType && filtro === 'cliente');
                        clearFilterValue('usuario', hasType && filtro === 'usuario');
                        ['origen', 'destino'].forEach(direccion => {
                            if (filtro !== direccion) {
                                const select = ubicaciones[direccion];
                                Array.from(select.options).forEach(option => { option.selected = false; });
                                select.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                        });
                    }

                    setCardState('b2', false, 'Selecciona un reporte por cliente en el Bloque 01 para habilitar este filtro.');
                    setCardState('b3', false, 'Selecciona un manifiesto, reporte al cobro o por sucursal en el Bloque 01.');
                    setCardState('b4', false, 'Selecciona "Cierre de caja diario por usuario" en el Bloque 01 para habilitar este filtro.');

                    if (!hasType) {
                        ['origen', 'destino'].forEach(direccion => {
                            document.getElementById('wrap-ubicaciones-' + direccion).style.display = 'none';
                            ubicaciones[direccion].disabled = true;
                            ubicaciones[direccion].required = false;
                        });
                        return;
                    }

                    if (filtro === 'cliente') {
                        setCardState('b2', true);
                        if (wraps.cliente) wraps.cliente.style.display = 'block';
                        if (inputs.cliente) inputs.cliente.required = true;
                    } else if (filtro === 'origen') {
                        setCardState('b3', true);
                    } else if (filtro === 'destino') {
                        setCardState('b3', true);
                    } else if (filtro === 'usuario') {
                        setCardState('b4', true);
                        if (wraps.usuario) wraps.usuario.style.display = 'block';
                        if (inputs.usuario) inputs.usuario.required = true;
                    }
                    ['origen', 'destino'].forEach(direccion => {
                        const habilitada = filtro === direccion;
                        document.getElementById('wrap-ubicaciones-' + direccion).style.display = habilitada ? 'block' : 'none';
                        ubicaciones[direccion].disabled = !habilitada;
                        ubicaciones[direccion].required = habilitada && filtro === direccion;
                    });
                }

                function syncDates() {
                    if (fechaIni && fechaFin && fechaIni.value) {
                        fechaFin.min = fechaIni.value;
                        if (fechaFin.value && fechaFin.value < fechaIni.value) {
                            fechaFin.value = fechaIni.value;
                        }
                    }
                    if (periodText && fechaIni && fechaFin) {
                        periodText.textContent = `${fechaIni.value || '—'} — ${fechaFin.value || '—'}`;
                    }
                }

                sync(false);
                syncDates();

                jQuery(tipo).on('change', () => sync(true));
                fechaIni?.addEventListener('change', syncDates);
                fechaFin?.addEventListener('change', syncDates);

                const form = document.getElementById('form-reportes');
                let clickedFormat = '';
                let isSubmitting = false;

                btnPdf.addEventListener('click', function() {
                    clickedFormat = 'pdf';
                });

                btnExcel.addEventListener('click', function() {
                    clickedFormat = 'excel';
                });

                if (form) {
                    form.addEventListener('submit', function(ev) {
                        if (isSubmitting) {
                            ev.preventDefault();
                            return;
                        }

                        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                            return;
                        }

                        const formatoValue = clickedFormat || (document.activeElement && document.activeElement.value) || 'pdf';

                        let hiddenFormato = form.querySelector('input[name="formato"][type="hidden"]');
                        if (!hiddenFormato) {
                            hiddenFormato = document.createElement('input');
                            hiddenFormato.type = 'hidden';
                            hiddenFormato.name = 'formato';
                            form.appendChild(hiddenFormato);
                        }
                        hiddenFormato.value = formatoValue;

                        isSubmitting = true;

                        if (formatoValue === 'excel') {
                            btnExcel.textContent = 'Exportando a Excel...';
                            btnPdf.textContent = 'Generar Reporte PDF';
                        } else {
                            btnPdf.textContent = 'Generando reporte...';
                            btnExcel.textContent = 'Exportar a Excel';
                        }

                        btnPdf.disabled = true;
                        btnExcel.disabled = true;
                        btnPdf.style.opacity = '0.75';
                        btnExcel.style.opacity = '0.75';
                        btnPdf.style.cursor = 'not-allowed';
                        btnExcel.style.cursor = 'not-allowed';
                    });
                }

                window.addEventListener('pageshow', function() {
                    isSubmitting = false;
                    clickedFormat = '';
                    const hasType = Boolean(tipo && tipo.value);
                    btnPdf.textContent = 'Generar Reporte PDF';
                    btnExcel.textContent = 'Exportar a Excel';
                    btnPdf.disabled = !hasType;
                    btnExcel.disabled = !hasType;
                    btnPdf.style.opacity = '';
                    btnExcel.style.opacity = '';
                    btnPdf.style.cursor = '';
                    btnExcel.style.cursor = '';
                });
            }

            document.addEventListener('DOMContentLoaded', setupReportsView);
            document.addEventListener('livewire:navigated', () => {
                const c = document.querySelector('.rep-stack');
                if (c) c.dataset.repInit = '0';
                setupReportsView();
            });
        })();
    </script>
@endpush
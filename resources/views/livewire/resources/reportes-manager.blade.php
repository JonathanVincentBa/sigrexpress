<div wire:key="reportes-manager-root" class="rm-wrap">
    <style>
        .rm-wrap {
            display: flex;
            flex-direction: column;
            gap: 24px;
            width: 100%;
        }

        .rm-hero {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 20px 24px;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #1d4ed8;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }

        .rm-hero-sub {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #1d4ed8;
            margin-bottom: 6px;
        }

        .rm-hero-sub .rm-meta-type {
            color: #475569;
            text-transform: none;
            letter-spacing: normal;
            font-weight: 600;
        }

        .rm-hero h1 {
            margin: 0;
            font-size: 22px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.25;
        }

        .rm-hero p {
            margin: 6px 0 0;
            font-size: 13px;
            color: #64748b;
            line-height: 1.45;
        }

        .rm-hero-right {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }

        .rm-period-box {
            padding: 8px 14px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
        }

        .rm-period-box span {
            display: block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94a3b8;
        }

        .rm-period-box strong {
            display: block;
            margin-top: 2px;
            font-size: 12px;
            font-weight: 600;
            color: #1e293b;
        }

        .rm-panel {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }

        .rm-panel-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 24px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
        }

        .rm-panel-head h2 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
        }

        .rm-panel-head p {
            margin: 4px 0 0;
            font-size: 12px;
            color: #64748b;
        }

        .rm-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .rm-actions button:disabled {
            opacity: 0.55;
            cursor: not-allowed !important;
            pointer-events: none;
        }

        .rm-error-box {
            margin: 18px 24px 0;
            padding: 14px 16px;
            border: 1px solid #fecdd3;
            border-radius: 10px;
            background: #fff1f2;
            color: #9f1239;
            font-size: 12.5px;
        }

        .rm-error-box ul {
            margin: 8px 0 0 18px;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .rm-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            padding: 24px;
        }

        .rm-card {
            display: flex;
            flex-direction: column;
            gap: 14px;
            padding: 20px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
        }

        .rm-card.is-disabled {
            background: #f8fafc;
            opacity: 0.72;
        }

        .rm-card-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
        }

        .rm-card-code {
            display: block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #1d4ed8;
        }

        .rm-card-header h3 {
            margin: 3px 0 0;
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
        }

        .rm-card-header p {
            margin: 4px 0 0;
            font-size: 12px;
            color: #64748b;
            line-height: 1.4;
        }

        .rm-badge {
            flex-shrink: 0;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            border: 1px solid #e2e8f0;
            background: #f1f5f9;
            color: #475569;
        }

        .rm-badge.is-active {
            border-color: #bfdbfe;
            background: #eff6ff;
            color: #1d4ed8;
        }

        .rm-locked-msg {
            padding: 12px 14px;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.8);
            font-size: 12px;
            color: #64748b;
        }

        .rm-fields-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .rm-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .rm-field-full {
            grid-column: 1 / -1;
        }

        .rm-field label {
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
        }

        .rm-field-error {
            font-size: 11.5px;
            color: #dc2626;
            margin-top: 2px;
        }

        .rm-cat-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .rm-cat-btn {
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #334155;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .rm-cat-btn.is-active {
            border-color: #1d4ed8;
            background: #eff6ff;
            color: #1d4ed8;
        }

        .rm-cat-section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #475569;
            padding: 6px 8px 2px;
        }

        .rm-selected-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 14px;
            border: 1px solid #bae6fd;
            border-radius: 10px;
            background: #f0f9ff;
        }

        .rm-selected-card span {
            display: block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #0369a1;
        }

        .rm-selected-card strong {
            display: block;
            margin-top: 2px;
            font-size: 13px;
            color: #0f172a;
        }

        .rm-chips-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            padding: 10px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
        }

        .rm-chip-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            border: 1px solid #bfdbfe;
            background: #eff6ff;
            color: #1e40af;
            font-size: 12px;
            font-weight: 600;
        }

        .rm-chip-tag button {
            border: 0;
            background: transparent;
            color: #1d4ed8;
            font-weight: 700;
            cursor: pointer;
            padding: 0 2px;
        }

        .rm-ms {
            position: relative;
            width: 100%;
        }

        .rm-ms-trigger {
            width: 100%;
            min-height: 42px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 8px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #ffffff;
            color: #0f172a;
            font-size: 13px;
            text-align: left;
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .rm-ms-trigger:hover {
            border-color: #94a3b8;
        }

        .rm-ms.is-open .rm-ms-trigger {
            border-color: #1d4ed8;
            box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.12);
        }

        .rm-ms-placeholder {
            color: #64748b;
        }

        .rm-ms-summary {
            font-weight: 600;
            color: #1e3a8a;
        }

        .rm-ms-dropdown {
            margin-top: 6px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #ffffff;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12);
            overflow: hidden;
        }

        .rm-ms-search-wrap {
            padding: 8px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
        }

        .rm-ms-search {
            width: 100%;
            padding: 7px 10px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 12.5px;
            color: #0f172a;
            background: #ffffff;
            outline: none;
        }

        .rm-ms-search:focus {
            border-color: #1d4ed8;
        }

        .rm-ms-options {
            max-height: 220px;
            overflow-y: auto;
            padding: 6px;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .rm-ms-option {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 8px 10px;
            border: 1px solid transparent;
            border-radius: 7px;
            background: transparent;
            color: #334155;
            font-size: 12.5px;
            text-align: left;
            cursor: pointer;
        }

        .rm-ms-option:hover {
            background: #f1f5f9;
        }

        .rm-ms-option.is-selected {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1e40af;
            font-weight: 600;
        }

        .rm-ms-check {
            flex-shrink: 0;
            font-size: 12px;
            font-weight: 700;
            color: #1d4ed8;
        }

        .rm-ms-empty {
            padding: 12px;
            text-align: center;
            font-size: 12px;
            color: #64748b;
        }

        .rm-city-list {
            display: flex;
            flex-direction: column;
            gap: 4px;
            max-height: 175px;
            overflow-y: auto;
            padding: 6px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #ffffff;
        }

        .rm-city-btn {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 7px 10px;
            border: 1px solid transparent;
            border-radius: 6px;
            background: transparent;
            color: #334155;
            font-size: 12px;
            cursor: pointer;
            text-align: left;
        }

        .rm-city-btn:hover {
            background: #f8fafc;
        }

        .rm-city-btn.is-selected {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1e40af;
            font-weight: 600;
        }

        .rm-row-between {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .rm-link-clear {
            border: 0;
            background: transparent;
            color: #dc2626;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            padding: 0;
        }

        .rm-link-clear:hover {
            text-decoration: underline;
        }

        @media (max-width: 960px) {
            .rm-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 640px) {
            .rm-fields-row {
                grid-template-columns: 1fr;
            }
        }
    </style>

    @php
        $catalogoReportes = [
            // CLIENTES
            ['value' => 'cliente_xfacturar', 'label' => 'Guías por facturar (por cliente)', 'categoria' => 'clientes'],
            [
                'value' => 'cliente_xfacturar_canceladas',
                'label' => 'Guías por facturar canceladas (por cliente)',
                'categoria' => 'clientes',
            ],
            [
                'value' => 'cliente_xfacturar_xpagar',
                'label' => 'Guías por facturar pendientes de pago (por cliente)',
                'categoria' => 'clientes',
            ],
            [
                'value' => 'cliente_xfacturar_xpagar_todos',
                'label' => 'Guías por facturar pendientes (Todos los clientes)',
                'categoria' => 'clientes',
            ],
            [
                'value' => 'cliente_todas_formas_pago',
                'label' => 'Historial completo (Todas las formas de pago)',
                'categoria' => 'clientes',
            ],

            // MENSUALIZADOS
            [
                'value' => 'sucursal_xfacturar_canceladas',
                'label' => 'Guías por facturar canceladas (por sucursal origen)',
                'categoria' => 'mensualizados',
            ],
            [
                'value' => 'sucursal_xfacturar_xpagar',
                'label' => 'Guías por facturar pendientes (por sucursal origen)',
                'categoria' => 'mensualizados',
            ],

            // VARIOS
            ['value' => 'manifiesto_destino', 'label' => 'Manifiesto por ciudades de destino', 'categoria' => 'varios'],
            ['value' => 'manifiesto_origen', 'label' => 'Manifiesto por sucursal de origen', 'categoria' => 'varios'],
            ['value' => 'cobro_pendiente', 'label' => 'Guías pendientes de pago (Al cobro)', 'categoria' => 'varios'],
            ['value' => 'cobro_pagado', 'label' => 'Guías pagadas (Al cobro)', 'categoria' => 'varios'],
            ['value' => 'cierres_diarios', 'label' => 'Cierre de caja diario por usuario', 'categoria' => 'varios'],
            ['value' => 'anuladas', 'label' => 'Reporte de guías anuladas', 'categoria' => 'varios'],
        ];

        $categoriaActiva = $reportCategoryTab ?? 'todos';
        $reporteSeleccionado = collect($catalogoReportes)->firstWhere('value', (string) ($tipo_reporte ?? ''));

        $reportesMostrados = collect($catalogoReportes);
        if ($categoriaActiva !== 'todos') {
            $reportesMostrados = $reportesMostrados->where('categoria', $categoriaActiva);
        }
        $reportesAgrupados = $reportesMostrados->groupBy('categoria');

        $etiquetasCategoria = [
            'clientes' => 'Clientes',
            'mensualizados' => 'Mensualizados',
            'varios' => 'Varios',
        ];

        $listaUsuarios = collect($usuarios ?? [])
            ->map(function ($u) {
                $id = is_array($u) ? $u['id'] ?? '' : (is_object($u) ? $u->id ?? '' : $u);
                $name = is_array($u) ? $u['name'] ?? $id : (is_object($u) ? $u->name ?? $id : $u);
                $estado = is_array($u) ? $u['estado'] ?? '1' : (is_object($u) ? $u->estado ?? '1' : '1');
                return ['id' => (string) $id, 'name' => (string) $name, 'estado' => (string) $estado];
            })
            ->filter(fn($item) => $item['id'] !== '')
            ->values();

        $usuarioSeleccionado = $listaUsuarios->firstWhere('id', (string) ($id_users ?? ''));

        $opcionesUbicacionesArray = collect($opcionesUbicaciones ?? [])
            ->map(
                fn($op, $val) => [
                    'value' => (string) $val,
                    'label' => (string) (is_array($op) ? $op['etiqueta'] ?? $val : $val),
                ],
            )
            ->values()
            ->all();
    @endphp

    <div class="rm-hero">
        <div>
            <div class="rm-hero-sub">
                <span>Analítica y Control Gerencial</span>
                <span>•</span>
                <span class="rm-meta-type">
                    {{ $reporteSeleccionado['label'] ?? 'Selecciona tu reporte' }}
                </span>
            </div>
            <h1>Centro de Reportes Gerenciales</h1>
            <p>
                Selecciona el tipo de informe por categoría (Clientes, Mensualizados y Varios) y el rango de fechas.
            </p>
        </div>

        <div class="rm-hero-right">
            <div class="rm-period-box">
                <span>Período activo</span>
                <strong>{{ $fecha_inicio ?: '—' }} — {{ $fecha_final ?: '—' }}</strong>
            </div>

            @if (\Illuminate\Support\Facades\Route::has('reports.cierre.usuario'))
                <a href="{{ route('reports.cierre.usuario') }}" class="button secondary">
                    Mi Cierre de Caja Hoy
                </a>
            @endif
        </div>
    </div>

    <section class="rm-panel">
        <div class="rm-panel-head">
            <div>
                <h2>Parámetros y criterios de consulta</h2>
                <p>
                    @if ($tipo_reporte === '')
                        Elige una categoría y selecciona tu reporte en el Bloque 01 para habilitar los filtros
                        necesarios.
                    @else
                        Los bloques 02, 03 y 04 se habilitan automáticamente según el tipo de reporte elegido.
                    @endif
                </p>
            </div>

            <div class="rm-actions" x-data="{ enviando: false }" x-on:livewire:navigated.window="enviando = false">
                <button type="button" wire:click="generar('pdf')"
                    x-on:click="if (enviando || $wire.generandoReporte) return; enviando = true; setTimeout(() => enviando = false, 15000)"
                    wire:loading.attr="disabled" wire:target="generar"
                    x-bind:disabled="enviando || $wire.generandoReporte || $wire.tipo_reporte === ''"
                    @disabled($tipo_reporte === '' || ($generandoReporte ?? false)) class="button danger" style="cursor: pointer;">
                    <span wire:loading.remove wire:target="generar">Generar Reporte PDF</span>
                    <span wire:loading wire:target="generar">Generando PDF...</span>
                </button>

                <button type="button" wire:click="generar('excel')"
                    x-on:click="if (enviando || $wire.generandoReporte) return; enviando = true; setTimeout(() => enviando = false, 15000)"
                    wire:loading.attr="disabled" wire:target="generar"
                    x-bind:disabled="enviando || $wire.generandoReporte || $wire.tipo_reporte === ''"
                    @disabled($tipo_reporte === '' || ($generandoReporte ?? false)) class="button primary" style="cursor: pointer;">
                    <span wire:loading.remove wire:target="generar">Exportar a Excel</span>
                    <span wire:loading wire:target="generar">Exportando Excel...</span>
                </button>
            </div>
        </div>

        @if (isset($errors) && $errors->any())
            <div class="rm-error-box">
                <strong>Revisa los campos obligatorios:</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="rm-grid">
            {{-- BLOQUE 01 --}}
            <div class="rm-card">
                <div class="rm-card-header">
                    <div>
                        <span class="rm-card-code">Bloque 01</span>
                        <h3>Tipo de Reporte y Rango de Fechas</h3>
                        <p>Requerido en todas las consultas de clientes, mensualizados y varios.</p>
                    </div>
                    <span class="rm-badge is-active">Principal</span>
                </div>

                <div class="rm-fields-row">
                    <div class="rm-field rm-field-full">
                        <div class="rm-row-between">
                            <label>Tipo de reporte *</label>
                            @if (($tipo_reporte ?? '') !== '')
                                <button type="button" wire:click="$set('tipo_reporte', '')" class="rm-link-clear">
                                    Quitar selección
                                </button>
                            @endif
                        </div>

                        @if ($reporteSeleccionado)
                            <div class="rm-selected-card">
                                <div>
                                    <span>
                                        Reporte seleccionado
                                        ({{ $etiquetasCategoria[$reporteSeleccionado['categoria']] ?? 'General' }})
                                    </span>
                                    <strong>{{ $reporteSeleccionado['label'] }}</strong>
                                </div>
                                <button type="button" wire:click="$set('tipo_reporte', '')" class="button secondary">
                                    Cambiar
                                </button>
                            </div>
                        @else
                            <div class="rm-cat-tabs">
                                <button type="button" wire:click="$set('reportCategoryTab', 'todos')"
                                    class="rm-cat-btn {{ $categoriaActiva === 'todos' ? 'is-active' : '' }}">
                                    Todos
                                </button>
                                <button type="button" wire:click="$set('reportCategoryTab', 'clientes')"
                                    class="rm-cat-btn {{ $categoriaActiva === 'clientes' ? 'is-active' : '' }}">
                                    Clientes
                                </button>
                                <button type="button" wire:click="$set('reportCategoryTab', 'mensualizados')"
                                    class="rm-cat-btn {{ $categoriaActiva === 'mensualizados' ? 'is-active' : '' }}">
                                    Mensualizados
                                </button>
                                <button type="button" wire:click="$set('reportCategoryTab', 'varios')"
                                    class="rm-cat-btn {{ $categoriaActiva === 'varios' ? 'is-active' : '' }}">
                                    Varios
                                </button>
                            </div>

                            <div class="rm-city-list">
                                @foreach ($reportesAgrupados as $catKey => $itemsCat)
                                    <div class="rm-cat-section-title">
                                        {{ $etiquetasCategoria[$catKey] ?? ucfirst($catKey) }}
                                    </div>
                                    @foreach ($itemsCat as $rep)
                                        @php $isRepSel = ($tipo_reporte ?? '') === $rep['value']; @endphp
                                        <button type="button" wire:key="rep-{{ $rep['value'] }}"
                                            wire:click="$set('tipo_reporte', @js($rep['value']))"
                                            class="rm-city-btn {{ $isRepSel ? 'is-selected' : '' }}">
                                            <span>{{ $rep['label'] }}</span>
                                            <span style="font-size: 11px; color: #1d4ed8;">Seleccionar</span>
                                        </button>
                                    @endforeach
                                @endforeach
                            </div>
                        @endif

                        @error('tipo_reporte')
                            <span class="rm-field-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="rm-field">
                        <label for="fecha_inicio">Fecha inicial *</label>
                        <input wire:model.live="fecha_inicio" id="fecha_inicio" type="date"
                            max="{{ date('Y-m-d') }}" class="control">
                        @error('fecha_inicio')
                            <span class="rm-field-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="rm-field">
                        <label for="fecha_final">Fecha final *</label>
                        <input wire:model.live="fecha_final" id="fecha_final" type="date" min="{{ $fecha_inicio }}"
                            max="{{ date('Y-m-d') }}" class="control">
                        @error('fecha_final')
                            <span class="rm-field-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- BLOQUE 02: CLIENTE / REMITENTE --}}
            @php $b2Enabled = ($activeFilter ?? '') === 'cliente'; @endphp
            <div class="rm-card {{ $b2Enabled ? '' : 'is-disabled' }}">
                <div class="rm-card-header">
                    <div>
                        <span class="rm-card-code">Bloque 02</span>
                        <h3>Cliente / Remitente</h3>
                        <p>
                            {{ $b2Enabled ? 'Busca y selecciona el cliente o remitente (nom_remitente).' : 'Se habilita al elegir un reporte de Clientes.' }}
                        </p>
                    </div>
                    <span class="rm-badge {{ $b2Enabled ? 'is-active' : '' }}">
                        {{ $b2Enabled ? 'Habilitado' : 'Inhabilitado' }}
                    </span>
                </div>

                @if (!$b2Enabled)
                    <div class="rm-locked-msg">
                        Selecciona un reporte de Clientes en el Bloque 01 para habilitar este bloque.
                    </div>
                @else
                    <div class="rm-field" wire:key="cliente-wrap-{{ $tipo_reporte }}">
                        <div class="rm-row-between">
                            <label for="nom_remitente">Cliente *</label>
                            @if (($nom_remitente ?? '') !== '')
                                <button type="button" class="rm-link-clear" wire:click="clearCliente"
                                    x-on:click="$nextTick(() => window.dispatchEvent(new CustomEvent('cliente-sincronizado', { detail: { value: '' } })))">
                                    Quitar selección
                                </button>
                            @endif
                        </div>

                        <div wire:ignore wire:key="rm-ms-cliente-{{ $tipo_reporte }}"
                            x-data="rmClienteSelect({
                                ajaxUrl: @js(route('reports.clientes.buscar')),
                                selected: @js((string) ($nom_remitente ?? '')),
                            })"
                            x-on:click.outside="open = false" :class="{ 'rm-ms is-open': open, 'rm-ms': !open }">
                            <button type="button" id="nom_remitente" class="rm-ms-trigger"
                                x-on:click="open = !open; if (open) $nextTick(() => $refs.clienteSearch?.focus())">
                                <span :class="selected ? 'rm-ms-summary' : 'rm-ms-placeholder'"
                                    x-text="summaryText()"></span>
                                <span style="font-size: 11px; color: #64748b;" x-text="open ? '▲' : '▼'"></span>
                            </button>

                            <div class="rm-ms-dropdown" x-show="open" x-transition.opacity style="display: none;">
                                <div class="rm-ms-search-wrap">
                                    <input type="text" x-ref="clienteSearch" x-model="search"
                                        x-on:input="onSearchInput()" class="rm-ms-search"
                                        placeholder="Filtrar por nombre de cliente o remitente...">
                                </div>
                                <div class="rm-ms-options">
                                    <div class="rm-ms-empty" x-show="loading">Buscando clientes...</div>
                                    <template x-for="opt in options" :key="opt.value">
                                        <button type="button" class="rm-ms-option"
                                            :class="{ 'is-selected': selected === opt.value }"
                                            x-on:click="selectOption(opt)">
                                            <span x-text="opt.label"></span>
                                            <span class="rm-ms-check" x-show="selected === opt.value">✓</span>
                                        </button>
                                    </template>
                                    <div class="rm-ms-empty" x-show="!loading && errorMsg" x-text="errorMsg"></div>
                                    <div class="rm-ms-empty" x-show="!loading && !errorMsg && options.length === 0">
                                        Sin coincidencias para la búsqueda.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <small>Puedes buscar y seleccionar el cliente sin perder el estilo del selector.</small>

                        @if (($nom_remitente ?? '') !== '')
                            <div class="rm-chips-bar" aria-label="Cliente seleccionado">
                                <span class="rm-chip-tag" wire:key="seleccion-cliente">
                                    <span>{{ $nom_remitente }}</span>
                                    <button type="button" wire:click="clearCliente"
                                        x-on:click="$nextTick(() => window.dispatchEvent(new CustomEvent('cliente-sincronizado', { detail: { value: '' } })))"
                                        aria-label="Quitar cliente {{ $nom_remitente }}">&times;</button>
                                </span>
                            </div>
                        @endif

                        @error('nom_remitente')
                            <span class="rm-field-error">{{ $message }}</span>
                        @enderror
                    </div>
                @endif
            </div>

            {{-- BLOQUE 03: CIUDADES Y AGENCIAS --}}
            @php $b3Enabled = in_array(($activeFilter ?? ''), ['origen', 'destino'], true); @endphp
            <div class="rm-card {{ $b3Enabled ? '' : 'is-disabled' }}">
                <div class="rm-card-header">
                    <div>
                        <span class="rm-card-code">Bloque 03</span>
                        <h3>{{ $tipo_reporte === 'manifiesto_destino' ? 'Ciudades de Destino' : ($tipo_reporte === 'manifiesto_origen' ? 'Ciudades de Origen' : 'Ciudades de Origen y Destino') }}
                        </h3>
                        <p>
                            @if ($b3Enabled)
                                {{ in_array($tipo_reporte, ['manifiesto_origen', 'manifiesto_destino'], true) ? 'Busca y selecciona una o varias ciudades de ' . $activeFilter . '.' : 'Busca y selecciona una o varias ciudades de origen o destino.' }}
                            @else
                                Se habilita al elegir reportes de Mensualizados o Varios con origen/destino.
                            @endif
                        </p>
                    </div>
                    <span class="rm-badge {{ $b3Enabled ? 'is-active' : '' }}">
                        {{ $b3Enabled ? 'Habilitado' : 'Inhabilitado' }}
                    </span>
                </div>

                @if (!$b3Enabled)
                    <div class="rm-locked-msg">
                        Selecciona un reporte con ciudades de origen o destino en el Bloque 01.
                    </div>
                @else
                    @foreach ([$activeFilter] as $direccion)
                        @php
                            $campoUbicaciones = 'ubicaciones_' . $direccion;
                            $seleccionadas = array_values(
                                (array) ($direccion === 'origen' ? $ubicaciones_origen : $ubicaciones_destino),
                            );
                            $quitarUbicacion =
                                $direccion === 'origen' ? 'removeUbicacionOrigen' : 'removeUbicacionDestino';
                            $limpiarUbicaciones =
                                $direccion === 'origen' ? 'clearUbicacionesOrigen' : 'clearUbicacionesDestino';
                        @endphp
                        <div class="rm-field" wire:key="ubicaciones-wrap-{{ $tipo_reporte }}-{{ $direccion }}">
                            <div class="rm-row-between">
                                <label for="{{ $campoUbicaciones }}">
                                    Ciudad y agencia de {{ $direccion }}
                                    {{ $direccion === $activeFilter ? '*' : '(opcional)' }}
                                </label>
                                @if ($seleccionadas !== [])
                                    <button type="button" class="rm-link-clear"
                                        wire:click="{{ $limpiarUbicaciones }}"
                                        x-on:click="$nextTick(() => window.dispatchEvent(new CustomEvent('ubicaciones-sincronizadas', { detail: { prop: @js($campoUbicaciones) } })))">
                                        Limpiar {{ $direccion }} ({{ count($seleccionadas) }})
                                    </button>
                                @endif
                            </div>

                            <div wire:ignore wire:key="rm-ms-{{ $tipo_reporte }}-{{ $direccion }}"
                                x-data="{
                                    open: false,
                                    search: '',
                                    propName: @js($campoUbicaciones),
                                    options: @js($opcionesUbicacionesArray),
                                    selected: @js(array_map('strval', $seleccionadas)),
                                    init() {
                                        this.$watch('selected', (val) => {
                                            const normalized = Array.from(new Set((val || []).map(String)));
                                            $wire.set(this.propName, normalized, true);
                                        });
                                        window.addEventListener('ubicaciones-sincronizadas', (ev) => {
                                            if (!ev.detail || ev.detail.prop === this.propName) {
                                                const next = ($wire.get(this.propName) || []).map(String);
                                                this.selected = Array.from(new Set(next));
                                            }
                                        });
                                    },
                                    get filteredOptions() {
                                        const q = this.search.trim().toLowerCase();
                                        if (!q) return this.options;
                                        return this.options.filter(o => o.label.toLowerCase().includes(q));
                                    },
                                    isSelected(val) {
                                        return this.selected.includes(String(val));
                                    },
                                    toggle(val) {
                                        const key = String(val);
                                        if (this.isSelected(key)) {
                                            this.selected = this.selected.filter(v => v !== key);
                                        } else {
                                            this.selected = [...this.selected, key];
                                        }
                                    },
                                    summaryText() {
                                        if (!this.selected.length) return 'Busca o selecciona ciudad - agencia...';
                                        if (this.selected.length === 1) {
                                            const found = this.options.find(o => o.value === this.selected[0]);
                                            return found ? found.label : '1 opción seleccionada';
                                        }
                                        return `${this.selected.length} opciones seleccionadas`;
                                    }
                                }" x-on:click.outside="open = false"
                                :class="{ 'rm-ms is-open': open, 'rm-ms': !open }">
                                <button type="button" id="{{ $campoUbicaciones }}" class="rm-ms-trigger"
                                    x-on:click="open = !open; if (open) $nextTick(() => $refs.searchInput?.focus())">
                                    <span :class="selected.length ? 'rm-ms-summary' : 'rm-ms-placeholder'"
                                        x-text="summaryText()"></span>
                                    <span style="font-size: 11px; color: #64748b;" x-text="open ? '▲' : '▼'"></span>
                                </button>

                                <div class="rm-ms-dropdown" x-show="open" x-transition.opacity
                                    style="display: none;">
                                    <div class="rm-ms-search-wrap">
                                        <input type="text" x-ref="searchInput" x-model="search"
                                            class="rm-ms-search" placeholder="Filtrar por ciudad o agencia...">
                                    </div>
                                    <div class="rm-ms-options">
                                        <template x-for="opt in filteredOptions" :key="opt.value">
                                            <button type="button" class="rm-ms-option"
                                                :class="{ 'is-selected': isSelected(opt.value) }"
                                                x-on:click="toggle(opt.value)">
                                                <span x-text="opt.label"></span>
                                                <span class="rm-ms-check" x-show="isSelected(opt.value)">✓</span>
                                            </button>
                                        </template>
                                        <div class="rm-ms-empty" x-show="filteredOptions.length === 0">
                                            Sin coincidencias para la búsqueda.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <small>Puedes elegir varias combinaciones de ciudad y agencia sin perder el estilo.</small>

                            @if ($seleccionadas !== [])
                                <div class="rm-chips-bar" aria-label="Selecciones de {{ $direccion }}">
                                    @foreach ($seleccionadas as $valor)
                                        @php $opcion = collect($opcionesUbicaciones ?? [])->get($valor); @endphp
                                        @if ($opcion)
                                            <span class="rm-chip-tag"
                                                wire:key="seleccion-{{ $direccion }}-{{ $valor }}">
                                                <span>{{ $opcion['etiqueta'] }}</span>
                                                <button type="button"
                                                    wire:click="{{ $quitarUbicacion }}(@js($valor))"
                                                    x-on:click="$nextTick(() => window.dispatchEvent(new CustomEvent('ubicaciones-sincronizadas', { detail: { prop: @js($campoUbicaciones) } })))"
                                                    aria-label="Quitar {{ $opcion['etiqueta'] }} de {{ $direccion }}">&times;</button>
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            @error($campoUbicaciones)
                                <span class="rm-field-error">{{ $message }}</span>
                            @enderror
                        </div>
                    @endforeach
                @endif
            </div>

            {{-- BLOQUE 04: USUARIO DE CAJA --}}
            @php $b4Enabled = ($activeFilter ?? '') === 'usuario'; @endphp
            <div class="rm-card {{ $b4Enabled ? '' : 'is-disabled' }}">
                <div class="rm-card-header">
                    <div>
                        <span class="rm-card-code">Bloque 04</span>
                        <h3>Usuario de Caja</h3>
                        <p>
                            {{ $b4Enabled ? 'Busca y selecciona el usuario para el cierre de caja diario (id_users).' : 'Se habilita al elegir Cierre de caja diario por usuario.' }}
                        </p>
                    </div>
                    <span class="rm-badge {{ $b4Enabled ? 'is-active' : '' }}">
                        {{ $b4Enabled ? 'Habilitado' : 'Inhabilitado' }}
                    </span>
                </div>

                @if (!$b4Enabled)
                    <div class="rm-locked-msg">
                        Selecciona "Cierre de caja diario por usuario" en el Bloque 01 para habilitar este bloque.
                    </div>
                @else
                    <div class="rm-field" wire:key="usuario-wrap-{{ $tipo_reporte }}">
                        <div class="rm-row-between">
                            <label for="id_users_select">Usuario de caja *</label>
                            @if (($id_users ?? '') !== '')
                                <button type="button" class="rm-link-clear" wire:click="$set('id_users', '')"
                                    x-on:click="$nextTick(() => window.dispatchEvent(new CustomEvent('usuario-sincronizado', { detail: { value: '' } })))">
                                    Quitar selección
                                </button>
                            @endif
                        </div>

                        <div wire:ignore wire:key="rm-ms-usuario-{{ $tipo_reporte }}" x-data="{
                            open: false,
                            search: '',
                            users: @js($listaUsuarios->values()->all()),
                            selected: @js((string) ($id_users ?? '')),
                            init() {
                                window.addEventListener('usuario-sincronizado', (ev) => {
                                    this.selected = String((ev.detail && ev.detail.value) || '');
                                });
                            },
                            get filteredUsers() {
                                const q = this.search.trim().toLowerCase();
                                if (!q) return this.users;
                                return this.users.filter(u => String(u.name).toLowerCase().includes(q));
                            },
                            get selectedLabel() {
                                const found = this.users.find(u => String(u.id) === String(this.selected));
                                return found ? found.name : '';
                            },
                            selectUser(u) {
                                this.selected = String(u.id);
                                this.open = false;
                                $wire.set('id_users', String(u.id), true);
                            },
                            summaryText() {
                                return this.selectedLabel || 'Busca o selecciona un usuario de caja...';
                            }
                        }"
                            x-on:click.outside="open = false" :class="{ 'rm-ms is-open': open, 'rm-ms': !open }">
                            <button type="button" id="id_users_select" class="rm-ms-trigger"
                                x-on:click="open = !open; if (open) $nextTick(() => $refs.userSearchInput?.focus())">
                                <span :class="selected ? 'rm-ms-summary' : 'rm-ms-placeholder'"
                                    x-text="summaryText()"></span>
                                <span style="font-size: 11px; color: #64748b;" x-text="open ? '▲' : '▼'"></span>
                            </button>

                            <div class="rm-ms-dropdown" x-show="open" x-transition.opacity style="display: none;">
                                <div class="rm-ms-search-wrap">
                                    <input type="text" x-ref="userSearchInput" x-model="search"
                                        class="rm-ms-search" placeholder="Filtrar por nombre de usuario...">
                                </div>
                                <div class="rm-ms-options">
                                    <template x-for="u in filteredUsers" :key="u.id">
                                        <button type="button" class="rm-ms-option"
                                            :class="{ 'is-selected': String(selected) === String(u.id) }"
                                            x-on:click="selectUser(u)">
                                            <span x-text="u.name"></span>
                                            <span style="display: inline-flex; align-items: center; gap: 6px;">
                                                <span class="rm-badge"
                                                    :class="String(u.estado) === '1' ? 'is-active' : ''"
                                                    x-text="String(u.estado) === '1' ? 'Activo' : 'Inactivo'"></span>
                                                <span class="rm-ms-check"
                                                    x-show="String(selected) === String(u.id)">✓</span>
                                            </span>
                                        </button>
                                    </template>
                                    <div class="rm-ms-empty" x-show="filteredUsers.length === 0">
                                        Sin coincidencias para la búsqueda.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <small>Puedes buscar y seleccionar el usuario sin perder el estilo del selector.</small>

                        @if ($usuarioSeleccionado)
                            <div class="rm-chips-bar" aria-label="Usuario seleccionado">
                                <span class="rm-chip-tag"
                                    wire:key="seleccion-usuario-{{ $usuarioSeleccionado['id'] }}">
                                    <span>{{ $usuarioSeleccionado['name'] }}</span>
                                    <button type="button" wire:click="$set('id_users', '')"
                                        x-on:click="$nextTick(() => window.dispatchEvent(new CustomEvent('usuario-sincronizado', { detail: { value: '' } })))"
                                        aria-label="Quitar usuario {{ $usuarioSeleccionado['name'] }}">&times;</button>
                                </span>
                            </div>
                        @endif

                        @error('id_users')
                            <span class="rm-field-error">{{ $message }}</span>
                        @enderror
                    </div>
                @endif
            </div>
        </div>
    </section>

    @once
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('rmClienteSelect', ({ ajaxUrl, selected = '' }) => ({
                    open: false,
                    search: '',
                    loading: false,
                    errorMsg: '',
                    ajaxUrl,
                    selected: String(selected || ''),
                    options: [],
                    timer: null,
                    init() {
                        this.fetchClientes('');
                        window.addEventListener('cliente-sincronizado', (ev) => {
                            this.selected = String((ev.detail && ev.detail.value) || '');
                        });
                    },
                    onSearchInput() {
                        clearTimeout(this.timer);
                        this.timer = setTimeout(() => this.fetchClientes(this.search), 220);
                    },
                    async fetchClientes(q) {
                        this.loading = true;
                        this.errorMsg = '';
                        try {
                            const url = new URL(this.ajaxUrl, window.location.origin);
                            const term = (q || '').trim();
                            if (term !== '') {
                                url.searchParams.set('q', term);
                                url.searchParams.set('term', term);
                            }
                            const res = await fetch(url.toString(), {
                                credentials: 'same-origin',
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json',
                                },
                            });
                            if (!res.ok) {
                                this.options = [];
                                this.errorMsg = `Error HTTP ${res.status} al consultar clientes.`;
                                return;
                            }
                            const contentType = res.headers.get('content-type') || '';
                            if (!contentType.includes('application/json')) {
                                this.options = [];
                                this.errorMsg = 'La ruta no devolvió JSON (revisa sesión/middleware).';
                                return;
                            }
                            const data = await res.json();
                            const rows = Array.isArray(data)
                                ? data
                                : (data.results || data.data || data.clientes || data.items || []);
                            this.options = rows.map((r) => {
                                if (typeof r === 'string') return { value: r, label: r };
                                const label = String(r.text ?? r.label ?? r.nom_remitente ?? r.name ?? r.id ?? '').trim();
                                const value = String(r.nom_remitente ?? r.value ?? r.text ?? r.id ?? '').trim();
                                return { value, label };
                            }).filter((o) => o.value !== '' && o.label !== '');
                        } catch (e) {
                            console.error('fetchClientes error:', e);
                            this.options = [];
                            this.errorMsg = 'No se pudo cargar el listado de clientes.';
                        } finally {
                            this.loading = false;
                        }
                    },
                    selectOption(opt) {
                        this.selected = opt.value;
                        this.open = false;
                        const wireEl = this.$root.closest('[wire\\:id]');
                        const wireId = wireEl?.getAttribute('wire:id');
                        const wire = window.Livewire?.find(wireId);
                        if (wire) {
                            wire.set('nom_remitente', opt.value, true);
                            if (typeof wire.selectCliente === 'function') {
                                wire.selectCliente(opt.value);
                            }
                        }
                    },
                    summaryText() {
                        return this.selected || 'Busca o selecciona un cliente...';
                    },
                }));
            });
        </script>
    @endonce
</div>

<div>
    @if ($showGuideList ?? true)
    <div class="page-heading">
        <div>
            <p class="eyebrow">Operación y envíos</p>
            <h1>Guías de remisión</h1>
            <p class="muted">Emite y administra guías con sus datos de transporte, cliente y líneas de detalle.</p>
        </div>
        <button wire:click="create" class="button primary" type="button">+ Nueva guía</button>
    </div>

    <div class="panel">
        <div class="panel-toolbar">
            <div class="search-box">
                <input wire:model.live.debounce.300ms="search" type="search" class="control" placeholder="Buscar por número, cliente o remitente..." aria-label="Buscar guías">
            </div>
            <span>Total: <strong>{{ $guides->total() }}</strong></span>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>N.º guía</th>
                        <th>Cliente / remitente</th>
                        <th>Destinatario</th>
                        <th>Origen</th>
                        <th>Destino</th>
                        <th>Emisión</th>
                        <th>Valor</th>
                        <th class="actions-heading">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($guides as $guide)
                        <tr wire:key="guide-{{ $guide->id_cabecera }}">
                            <td><strong>{{ $guide->num_guia }}</strong></td>
                            <td>{{ $guide->persona?->nombre ?? $guide->nom_remitente }}</td>
                            <td>{{ $guide->nom_destinatario }}</td>
                            <td>{{ $guide->origen_completo }}</td>
                            <td>{{ $guide->destino_completo }}</td>
                            <td>{{ $guide->fecha_emision?->format('d/m/Y H:i') }}</td>
                            <td>${{ number_format((float) $guide->valor_guia, 2) }}</td>
                            <td>
                                <div class="row-actions">
                                    <button wire:click="view({{ $guide->id_cabecera }})" class="text-button" type="button">Ver</button>
                                    <a href="{{ route('resources.guias.pdf', $guide->id_cabecera) }}" target="_blank" rel="noopener" class="text-button">Imprimir / PDF</a>
                                    @unless (auth()->user()?->isDigitador())
                                    <button wire:click="edit({{ $guide->id_cabecera }})" class="text-button" type="button">Editar</button>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state"><strong>No se encontraron guías</strong><span>Ajusta la búsqueda o crea una guía nueva.</span></div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($guides->hasPages())
            <div class="pagination-container">{{ $guides->links() }}</div>
        @endif
    </div>
    @endif

    @if ($showModal)
        @php
            $secretaryLocked = $isEditing && auth()->user()?->isSecretary();
            $locked = $isViewing || $secretaryLocked;
            $itemsAmount = round(collect($detalles)->sum(fn ($detail) => round((int) ($detail['cantidad'] ?? 0) * round((float) ($detail['v_unitario'] ?? 0), 2), 2)), 2);
            $guideAmount = round($itemsAmount + (float) ($formData['recargo'] ?? 0) + (float) ($formData['prima'] ?? 0), 2);
        @endphp
        <div class="resource-modal-backdrop guide-modal-backdrop" wire:key="guide-modal-{{ $selectedId ?? 'new' }}">
            <section class="resource-modal" role="dialog" aria-modal="true" aria-labelledby="guide-modal-title" style="width: min(96vw, 1350px); height: 92vh; max-height: 95vh; display: flex; flex-direction: column; border-radius: 16px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);">
                <header class="resource-modal-header" style="background: #f8fafc; padding: 20px 28px; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 42px; height: 42px; border-radius: 10px; background: #e0f2fe; color: #0284c7; display: grid; place-items: center; font-weight: 700; font-size: 18px;">📄</div>
                        <div>
                            <span class="eyebrow" style="color: #0284c7; font-weight: 700; letter-spacing: 0.05em; font-size: 11px; text-transform: uppercase;">{{ $isViewing ? 'Consulta de Operación' : ($isEditing ? 'Modificación de Registro' : 'Nueva Emisión') }}</span>
                            <h2 id="guide-modal-title" style="font-size: 20px; font-weight: 800; color: #0f172a; margin: 0;">{{ $isViewing ? 'Detalle de Guía de Remisión' : ($isEditing ? 'Editar Guía de Remisión' : 'Registrar Nueva Guía de Remisión') }}</h2>
                        </div>
                    </div>
                    <button wire:click="closeGuideForm" class="close-btn" type="button" aria-label="Cerrar" style="width: 36px; height: 36px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-size: 20px; cursor: pointer; display: grid; place-items: center; transition: all 0.2s;">×</button>
                </header>

                <form wire:submit="save" novalidate data-guide-save-form style="display: flex; flex-direction: column; flex: 1; overflow: hidden;">
                    <div class="resource-modal-body" style="flex: 1; overflow-y: auto; padding: 28px; background: #f1f5f9; display: grid; gap: 24px;">
                        @if ($errors->any())
                            <div role="alert" data-guide-save-errors x-init="$el.scrollIntoView({ block: 'nearest' })" class="sticky top-0 z-10 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-700 dark:bg-red-950 dark:text-red-100">
                                <strong>Revisa los siguientes campos antes de guardar:</strong>
                                <ul class="mt-2 list-inside list-disc">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <section style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 8px;">
                                <span style="font-size: 16px;">📌</span>
                                <h3 style="margin: 0; font-size: 14px; font-weight: 700; color: #1e293b; text-transform: uppercase; letter-spacing: 0.03em;">1. INFORMACIÓN GENERAL DE LA GUÍA</h3>
                            </div>
                            <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                                <div class="field">
                                    <label for="guide-number">N.º de guía *</label>
                                    <input wire:model="formData.num_guia" id="guide-number" type="number" class="control" min="1" placeholder="Ingrese el número de guía" @disabled($locked)>
                                    @error('formData.num_guia') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    <label for="guide-transport-number">N.º guía de transporte</label>
                                    <input wire:model="formData.num_guia_trans" id="guide-transport-number" type="number" class="control" min="0" placeholder="Ingrese el número de transporte (opcional)" @disabled($locked)>
                                    <small class="muted">Campo opcional; ingresa solo el número si corresponde.</small>
                                    @error('formData.num_guia_trans') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    <label for="guide-date">Fecha de emisión *</label>
                                    <input wire:model="formData.fecha_emision" id="guide-date" type="datetime-local" class="control" @disabled($locked)>
                                    @error('formData.fecha_emision') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    <label for="guide-branch">Sucursal / Agencia *</label>
                                    @if (auth()->user()?->isBranchRestricted() || (auth()->user()?->hasRole('Secretaria') && ! auth()->user()?->isAdministrator()))
                                        <input type="text" class="control" value="{{ \App\Models\Cabecera::formatearUbicacion($formData['ciudad_origen'] ?? '', $sucursales->firstWhere('id_sucursal', $formData['id_sucursal'] ?? null)?->nombre ?? auth()->user()->sucursal?->nombre) ?: 'Sucursal asignada' }}" disabled readonly style="background: #f8fafc;">
                                    @else
                                        <x-searchable-select wire:model.live="formData.id_sucursal" id="guide-branch" class="control" :disabled="$locked">
                                            <option value="">Selecciona una sucursal</option>
                                            @foreach ($sucursales as $sucursal)
                                                <option value="{{ $sucursal->id_sucursal }}">{{ \App\Models\Cabecera::formatearUbicacion($sucursal->ciudad?->descripcion, $sucursal->nombre) }}{{ $sucursal->estado === '1' ? '' : ' · Inactiva' }}</option>
                                            @endforeach
                                        </x-searchable-select>
                                    @endif
                                    @error('formData.id_sucursal') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    <label for="guide-reason">Motivo de traslado *</label>
                                    <x-searchable-select wire:model="formData.id_motivo_traslado" id="guide-reason" class="control" :disabled="$locked">
                                        <option value="">Selecciona un motivo</option>
                                        @foreach ($motivos as $motivo)
                                            <option value="{{ $motivo->id_motivo_traslado }}">{{ $motivo->descripcion }}{{ $motivo->estado === '1' ? '' : ' · Inactivo' }}</option>
                                        @endforeach
                                    </x-searchable-select>
                                    @error('formData.id_motivo_traslado') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    <label for="guide-payment">Forma de pago *</label>
                                    <x-searchable-select wire:model.live="formData.id_forma_pago" id="guide-payment" class="control" :disabled="$locked">
                                        <option value="">Selecciona una forma de pago</option>
                                        @foreach ($formasPago as $formaPago)
                                            <option value="{{ $formaPago->id_formas_pago }}">{{ $formaPago->descripcion }}{{ $formaPago->estado === '1' ? '' : ' · Inactiva' }}</option>
                                        @endforeach
                                    </x-searchable-select>
                                    @error('formData.id_forma_pago') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    <label for="guide-origin">Ciudad de origen *</label>
                                    <input id="guide-origin" type="text" class="control" value="{{ \App\Models\Cabecera::formatearUbicacion($formData['ciudad_origen'] ?? '', $sucursales->firstWhere('id_sucursal', $formData['id_sucursal'] ?? null)?->nombre) }}" placeholder="Se asigna según la sucursal" readonly>
                                    @error('formData.ciudad_origen') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    <label for="guide-destination">Ciudad de destino *</label>
                                    <x-searchable-select wire:model.live="formData.ciudad_destino" id="guide-destination" class="control" :disabled="$isViewing">
                                        <option value="">Selecciona una ciudad</option>
                                        @foreach ($ciudades as $ciudad)
                                            <option value="{{ $ciudad->descripcion }}">{{ $ciudad->descripcion }}{{ $ciudad->estado === '1' ? '' : ' · Inactiva' }}</option>
                                        @endforeach
                                    </x-searchable-select>
                                    @error('formData.ciudad_destino') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field">
                                    @if ($sucursalesDestino->isNotEmpty())
                                        <label for="guide-destination-branch">Agencia de destino * <span class="muted">(obligatoria)</span></label>
                                        <x-searchable-select wire:model.live="formData.id_sucursal_destino" wire:key="destination-branch-{{ md5($formData['ciudad_destino']) }}" id="guide-destination-branch" class="control" :disabled="$isViewing" :autofocus="empty($formData['id_sucursal_destino'])" required aria-required="true">
                                            <option value="">Selecciona una agencia</option>
                                            @foreach ($sucursalesDestino as $sucursalDestino)
                                                <option value="{{ $sucursalDestino->id_sucursal }}">{{ \App\Models\Cabecera::formatearUbicacion($sucursalDestino->ciudad?->descripcion, $sucursalDestino->nombre) }}</option>
                                            @endforeach
                                        </x-searchable-select>
                                    @elseif (! empty($formData['ciudad_destino']))
                                        <small class="muted">No hay agencias disponibles para esta ciudad.</small>
                                    @else
                                        <small class="muted">Selecciona primero una ciudad de destino.</small>
                                    @endif
                                    @error('formData.id_sucursal_destino') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                @if ($requiresBankDetails)
                                    <div class="field">
                                        <label for="guide-bank">Banco *</label>
                                        <x-searchable-select wire:model="formData.banco" id="guide-bank" class="control" :disabled="$locked" required aria-required="true">
                                            <option value="">Selecciona un banco</option>
                                            @foreach (['Banco Pichincha', 'Banco Guayaquil', 'Produbanco', 'Banco del Pacífico', 'Banco Internacional', 'Banco Bolivariano', 'Cooperativa JEP', 'Cooperativa Jardín Azuayo', 'BanEcuador'] as $banco)
                                                <option value="{{ mb_strtoupper($banco) }}">{{ $banco }}</option>
                                            @endforeach
                                        </x-searchable-select>
                                        @error('formData.banco') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field">
                                        <label for="guide-voucher">Número de transacción / comprobante *</label>
                                        <input wire:model="formData.numero_comprobante" id="guide-voucher" type="text" class="control" maxlength="100" placeholder="Ingresa el número de comprobante" @disabled($locked) required aria-required="true">
                                        @error('formData.numero_comprobante') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                @endif
                                @if (auth()->user()?->isAdministrator())
                                    <div class="field">
                                        <label for="guide-state">Estado *</label>
                                        <x-searchable-select wire:model="formData.estado" id="guide-state" class="control" :disabled="$locked">
                                            <option value="1">Activa</option>
                                            <option value="0">Anulada</option>
                                        </x-searchable-select>
                                        @error('formData.estado') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                @endif
                            </div>
                        </section>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 20px;">
                            <section style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 8px;">
                                    <span style="font-size: 16px;">👤</span>
                                    <h3 style="margin: 0; font-size: 14px; font-weight: 700; color: #1e293b; text-transform: uppercase; letter-spacing: 0.03em;">2. CLIENTE / REMITENTE</h3>
                                </div>
                                <div class="field" style="margin-bottom: 14px;">
                                    <label for="guide-client-search">Buscar cliente por nombre o DNI *</label>
                                    <div class="relative">
                                        <input
                                            wire:model.live.debounce.300ms="clientSearch"
                                            id="guide-client-search"
                                            type="text"
                                            class="control"
                                            maxlength="150"
                                            placeholder="Escribe el nombre o la identificación"
                                            autocomplete="off"
                                            aria-autocomplete="list"
                                            aria-controls="guide-client-results"
                                            aria-expanded="{{ $clientResults->isNotEmpty() ? 'true' : 'false' }}"
                                            @disabled($locked)
                                        >
                                        @if ($clientResults->isNotEmpty())
                                            <div
                                                id="guide-client-results"
                                                data-guide-customer-results
                                                role="listbox"
                                                class="absolute inset-x-0 top-full z-40 mt-1 max-h-60 overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-900"
                                            >
                                                @foreach ($clientResults as $client)
                                                    <button
                                                        wire:key="guide-client-result-{{ $client->id_persona }}"
                                                        wire:click="selectClient({{ $client->id_persona }})"
                                                        type="button"
                                                        role="option"
                                                        aria-selected="false"
                                                        class="flex w-full flex-col gap-1 px-4 py-2 text-left transition hover:bg-sky-50 focus:bg-sky-50 focus:outline-none dark:hover:bg-slate-800 dark:focus:bg-slate-800"
                                                    >
                                                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ $client->nombre }}</span>
                                                        <span class="text-sm text-slate-500 dark:text-slate-400">{{ $client->num_dni }}</span>
                                                    </button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                    @error('formData.id_persona') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                @if ($showNoClientResults)
                                    <div
                                        data-guide-customer-empty-state
                                        role="status"
                                        aria-live="polite"
                                        class="mt-3 flex flex-col gap-3 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sky-950 shadow-sm dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div class="flex flex-col gap-1">
                                            <strong class="font-semibold">No encontramos coincidencias</strong>
                                            <span class="text-sm text-sky-800 dark:text-sky-200">Revisa el nombre o la identificación, o registra un cliente nuevo.</span>
                                        </div>
                                        <button wire:click="openQuickCustomerModal" type="button" class="button primary shrink-0">+ Crear cliente</button>
                                    </div>
                                @endif
                                <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 12px;">
                                    <div class="field">
                                        <label for="guide-remitter-name">Nombre del remitente *</label>
                                        <input wire:model="formData.nom_remitente" id="guide-remitter-name" type="text" class="control" maxlength="50" placeholder="Nombre completo o razón social" @disabled($locked)>
                                        @error('formData.nom_remitente') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field">
                                        <label for="guide-remitter-id">Identificación *</label>
                                        <input wire:model="formData.dni_remitente" id="guide-remitter-id" type="text" class="control" maxlength="20" placeholder="Cédula, RUC o pasaporte" @disabled($locked)>
                                        @error('formData.dni_remitente') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field field-wide" style="grid-column: 1 / -1;">
                                        <label for="guide-remitter-address">Dirección *</label>
                                        <input wire:model="formData.direccion_remitente" id="guide-remitter-address" type="text" class="control" maxlength="100" placeholder="Dirección completa del remitente" @disabled($locked)>
                                        @error('formData.direccion_remitente') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field">
                                        <label for="guide-remitter-phone">Teléfono *</label>
                                        <input wire:model="formData.fono_remitente" id="guide-remitter-phone" type="text" class="control" maxlength="20" placeholder="Teléfono de contacto" @disabled($locked)>
                                        @error('formData.fono_remitente') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            </section>

                            <section style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 8px;">
                                    <span style="font-size: 16px;">📦</span>
                                    <h3 style="margin: 0; font-size: 14px; font-weight: 700; color: #1e293b; text-transform: uppercase; letter-spacing: 0.03em;">3. DESTINATARIO</h3>
                                </div>
                                <div class="form-grid" style="grid-template-columns: 1fr 1fr; gap: 12px;">
                                    <div class="field">
                                        <label for="guide-recipient-name">Nombre del destinatario *</label>
                                        <input wire:model="formData.nom_destinatario" id="guide-recipient-name" type="text" class="control" maxlength="50" placeholder="Nombre completo o razón social" @disabled($locked || ($cajaContext ?? false)) @readonly($cajaContext ?? false)>
                                        @if ($cajaContext ?? false)
                                            <small class="muted">El nombre del destinatario no se puede editar desde Caja.</small>
                                        @endif
                                        @error('formData.nom_destinatario') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field">
                                        <label for="guide-recipient-id">Identificación</label>
                                        <input wire:model="formData.dni_destinatario" id="guide-recipient-id" type="text" class="control" maxlength="20" placeholder="Cédula, RUC o pasaporte (opcional)" @disabled($locked)>
                                        @error('formData.dni_destinatario') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field field-wide" style="grid-column: 1 / -1;">
                                        <label for="guide-recipient-address">Dirección</label>
                                        <input wire:model="formData.direccion_destinatario" id="guide-recipient-address" type="text" class="control" maxlength="100" placeholder="Dirección completa (opcional)" @disabled($locked)>
                                        @error('formData.direccion_destinatario') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field">
                                        <label for="guide-recipient-phone">Teléfono</label>
                                        <input wire:model="formData.fono_destinatario" id="guide-recipient-phone" type="text" class="control" maxlength="20" placeholder="Teléfono de contacto (opcional)" @disabled($locked)>
                                        @error('formData.fono_destinatario') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            </section>
                        </div>

                        <section style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span style="font-size: 16px;">📋</span>
                                    <h3 style="margin: 0; font-size: 14px; font-weight: 700; color: #1e293b; text-transform: uppercase; letter-spacing: 0.03em;">4. LÍNEAS DE DETALLE Y COSTOS</h3>
                                </div>
                                @unless ($isViewing || $secretaryLocked)
                                    <button wire:click="addDetail" type="button" class="button secondary" style="font-size: 12px; padding: 6px 12px;">+ Agregar línea</button>
                                @endunless
                            </div>

                            <div
                                wire:key="guide-calculations-{{ $selectedId ?? 'new' }}"
                                data-guide-calculations
                                x-data="{
                                    itemTotal: 0,
                                    guideTotal: 0,
                                    recalculate() {
                                        const lines = Array.from(this.$el.querySelectorAll('[data-guide-line]'));
                                        let itemTotal = 0;

                                        lines.forEach((line) => {
                                            const quantity = Number(line.querySelector('[data-guide-quantity]').value) || 0;
                                            const unitValue = Number(line.querySelector('[data-guide-unit-value]').value) || 0;
                                            const lineTotal = Math.round(quantity * unitValue * 100) / 100;
                                            line.querySelector('[data-guide-line-total]').textContent = this.formatAmount(lineTotal);
                                            itemTotal += lineTotal;
                                        });

                                        this.itemTotal = Math.round(itemTotal * 100) / 100;
                                        const recargo = Number(this.$el.querySelector('[data-guide-recargo]').value) || 0;
                                        const prima = Number(this.$el.querySelector('[data-guide-prima]').value) || 0;
                                        this.guideTotal = Math.round((this.itemTotal + recargo + prima) * 100) / 100;
                                    },
                                    formatAmount(amount) {
                                        return new Intl.NumberFormat('en-US', {
                                            minimumFractionDigits: 2,
                                            maximumFractionDigits: 2,
                                        }).format(amount);
                                    },
                                }"
                                x-init="recalculate()"
                                x-on:input="if ($event.target.matches('[data-guide-amount-input]')) recalculate()"
                                x-on:guide-calculations-refresh.window="recalculate()"
                            >
                                <div style="display: grid; gap: 10px;">
                                    @foreach ($detalles as $index => $detail)
                                        <div data-guide-line style="display: grid; grid-template-columns: 90px 1fr 130px 130px 40px; align-items: center; gap: 12px; background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0;" wire:key="guide-detail-{{ $detail['id_detalle'] ?? 'new-'.$index }}">
                                            <div class="field">
                                                <label for="guide-quantity-{{ $index }}">Cantidad *</label>
                                                <input wire:model="detalles.{{ $index }}.cantidad" id="guide-quantity-{{ $index }}" type="number" class="control" min="1" placeholder="Ej.: 1" data-guide-amount-input data-guide-quantity @disabled($isViewing)>
                                            </div>
                                            <div class="field">
                                                <label for="guide-description-{{ $index }}">Artículo / descripción *</label>
                                                <input wire:model="detalles.{{ $index }}.descripcion" id="guide-description-{{ $index }}" type="text" class="control" maxlength="100" placeholder="Nombre y descripción del artículo" @disabled($isViewing || $secretaryLocked)>
                                            </div>
                                            <div class="field">
                                                <label for="guide-unit-value-{{ $index }}">Valor unitario *</label>
                                                <input wire:model="detalles.{{ $index }}.v_unitario" id="guide-unit-value-{{ $index }}" type="number" class="control" min="0" step="0.01" placeholder="Ej.: 25.00" data-guide-amount-input data-guide-unit-value @disabled($isViewing)>
                                            </div>
                                            <div class="field">
                                                <label>Total de línea</label>
                                                <div class="control" style="background: #fff; font-weight: 700; display: flex; align-items: center;">$<span data-guide-line-total>{{ number_format(round((int) ($detail['cantidad'] ?? 0) * round((float) ($detail['v_unitario'] ?? 0), 2), 2), 2) }}</span></div>
                                            </div>
                                            @unless ($isViewing || $secretaryLocked)
                                                <button wire:click="prepareRemoveDetail({{ $index }})" type="button" class="text-button danger" title="Quitar línea" style="font-size: 20px; font-weight: 700; text-align: center;">×</button>
                                            @endunless
                                        </div>
                                        @error("detalles.{$index}.cantidad") <span class="field-error">{{ $message }}</span> @enderror
                                        @error("detalles.{$index}.descripcion") <span class="field-error">{{ $message }}</span> @enderror
                                        @error("detalles.{$index}.v_unitario") <span class="field-error">{{ $message }}</span> @enderror
                                    @endforeach
                                </div>

                                <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-top: 20px; background: #f8fafc; padding: 16px; border-radius: 8px; border: 1px solid #e2e8f0;">
                                    <div class="field" style="background: #f1f5f9; padding: 8px; border-radius: 6px;">
                                        <label style="font-weight: 700; color: #475569;">Flete</label>
                                        <div style="font-size: 16px; font-weight: 800; color: #334155; margin-top: 4px;">$<span x-text="formatAmount(itemTotal)">{{ number_format($itemsAmount, 2) }}</span></div>
                                        <small class="muted">Se calcula con el valor de los artículos.</small>
                                    </div>
                                    <div class="field">
                                        <label for="guide-surcharge">Recargo</label>
                                        <input wire:model="formData.recargo" id="guide-surcharge" type="number" class="control" min="0" step="0.01" placeholder="Recargo en USD (opcional)" data-guide-amount-input data-guide-recargo @disabled($locked)>
                                        @error('formData.recargo') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field">
                                        <label for="guide-insurance">Prima</label>
                                        <input wire:model="formData.prima" id="guide-insurance" type="number" class="control" min="0" step="0.01" placeholder="Prima en USD (opcional)" data-guide-amount-input data-guide-prima @disabled($locked)>
                                        @error('formData.prima') <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field" style="background: #e0f2fe; padding: 8px; border-radius: 6px;">
                                        <label style="font-weight: 700; color: #0369a1;">Valor total de la guía</label>
                                        <div style="font-size: 16px; font-weight: 800; color: #0369a1; margin-top: 4px;">$<span x-text="formatAmount(guideTotal)">{{ number_format($guideAmount, 2) }}</span></div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 8px;">
                                <span style="font-size: 16px;">📝</span>
                                <h3 style="margin: 0; font-size: 14px; font-weight: 700; color: #1e293b; text-transform: uppercase; letter-spacing: 0.03em;">5. REFERENCIAS Y NOTAS ADICIONALES</h3>
                            </div>
                            <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px;">
                                <div class="field">
                                    <label for="guide-client-reference">Guía del cliente</label>
                                    <input wire:model="formData.guia_rem_cliente" id="guide-client-reference" type="text" class="control" maxlength="45" placeholder="Número de guía del cliente (opcional)" @disabled($locked)>
                                </div>
                                <div class="field">
                                    <label for="guide-client-invoice">Factura del cliente</label>
                                    <input wire:model="formData.factura_cliente" id="guide-client-invoice" type="text" class="control" maxlength="45" placeholder="Número de factura (opcional)" @disabled($locked)>
                                </div>
                                <div class="field">
                                    <label for="guide-received-at">Fecha de recepción</label>
                                    <input wire:model="formData.fecha_recepcion" id="guide-received-at" type="datetime-local" class="control" @disabled($locked)>
                                </div>
                                <div class="field">
                                    <label for="guide-received-by">Nombre de quien recibe</label>
                                    <input wire:model="formData.nombre_recibe" id="guide-received-by" type="text" class="control" maxlength="45" placeholder="Nombre de la persona que recibe (opcional)" @disabled($locked)>
                                </div>
                                <div class="field field-wide" style="grid-column: 1 / -1;">
                                    <label for="guide-notes">Observaciones</label>
                                    <textarea wire:model="formData.nota" id="guide-notes" class="control" rows="2" placeholder="Agrega observaciones o notas (opcional)" @disabled($locked)></textarea>
                                </div>
                            </div>
                        </section>
                    </div>

                    <footer class="resource-modal-footer" style="background: #f8fafc; padding: 16px 28px; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 12px;">
                        <button wire:click="closeGuideForm" type="button" class="button secondary" style="padding: 10px 20px;">{{ $isViewing ? 'Cerrar' : 'Cancelar' }}</button>
                        @unless ($isViewing)
                            <button type="submit" class="button primary" wire:loading.attr="disabled" wire:target="save" style="padding: 10px 24px; font-size: 13.5px;">
                                <span wire:loading.remove wire:target="save">Guardar Guía</span>
                                <span wire:loading wire:target="save">Guardando...</span>
                            </button>
                        @endunless
                    </footer>
                </form>
            </section>
        </div>
    @endif

    @if ($showQuickCustomerModal)
        <div class="resource-modal-backdrop" wire:key="quick-customer-modal">
            <section class="resource-modal" role="dialog" aria-modal="true" aria-labelledby="quick-customer-title" style="max-width:640px;">
                <header class="resource-modal-header">
                    <div><p class="eyebrow">Registro rápido</p><h2 id="quick-customer-title">Crear nuevo cliente</h2></div>
                    <button wire:click="$set('showQuickCustomerModal', false)" class="close-btn" type="button" aria-label="Cerrar">×</button>
                </header>
                <form wire:submit="saveQuickCustomer">
                    <div class="resource-modal-body">
                        <div class="form-grid">
                            <div class="field">
                                <label for="quick-customer-company">Empresa *</label>
                                <x-searchable-select wire:model="quickCustomer.id_empresa" id="quick-customer-company" class="control">
                                    <option value="">Selecciona una empresa</option>
                                    @foreach ($empresas as $empresa)
                                        <option value="{{ $empresa->id_empresa }}">{{ $empresa->razon_social }}</option>
                                    @endforeach
                                </x-searchable-select>
                                @error('quickCustomer.id_empresa') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field">
                                <label for="quick-customer-position">Cargo *</label>
                                <x-searchable-select wire:model="quickCustomer.id_cargo" id="quick-customer-position" class="control">
                                    <option value="">Selecciona un cargo</option>
                                    @foreach ($cargos as $cargo)
                                        <option value="{{ $cargo->id_cargo }}">{{ $cargo->descripcion }}</option>
                                    @endforeach
                                </x-searchable-select>
                                @error('quickCustomer.id_cargo') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field field-wide">
                                <label for="quick-customer-name">Nombres y apellidos *</label>
                                <input wire:model="quickCustomer.nombre" id="quick-customer-name" type="text" class="control" maxlength="100" placeholder="Nombres y apellidos completos" autocomplete="name">
                                @error('quickCustomer.nombre') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field">
                                <label for="quick-customer-id-type">Tipo de identificación *</label>
                                <x-searchable-select wire:model="quickCustomer.tipo_dni" id="quick-customer-id-type" class="control">
                                    <option value="C">Cédula</option>
                                    <option value="R">RUC</option>
                                    <option value="P">Pasaporte</option>
                                </x-searchable-select>
                                @error('quickCustomer.tipo_dni') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field">
                                <label for="quick-customer-id">Número de identificación *</label>
                                <input wire:model="quickCustomer.num_dni" id="quick-customer-id" type="text" class="control" maxlength="20" placeholder="Número de cédula, RUC o pasaporte">
                                @error('quickCustomer.num_dni') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field field-wide">
                                <label for="quick-customer-address">Dirección *</label>
                                <input wire:model="quickCustomer.direccion" id="quick-customer-address" type="text" class="control" maxlength="500" placeholder="Calle, número, ciudad y referencias" autocomplete="street-address">
                                @error('quickCustomer.direccion') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field">
                                <label for="quick-customer-phone">Teléfono *</label>
                                <input wire:model="quickCustomer.telefono" id="quick-customer-phone" type="text" class="control" maxlength="20" placeholder="Número de teléfono de contacto" autocomplete="tel">
                                @error('quickCustomer.telefono') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    </div>
                    <footer class="resource-modal-footer">
                        <button wire:click="$set('showQuickCustomerModal', false)" type="button" class="button secondary">Cancelar</button>
                        <button type="submit" class="button primary" wire:loading.attr="disabled">Crear y seleccionar</button>
                    </footer>
                </form>
            </section>
        </div>
    @endif

    @if ($showDetailDeleteModal)
        <div class="resource-modal-backdrop">
            <section class="resource-modal" role="alertdialog" aria-modal="true" style="max-width:480px;">
                <header class="resource-modal-header">
                    <div><p class="eyebrow">Confirmar acción</p><h2>Quitar línea de detalle</h2></div>
                </header>
                <div class="resource-modal-body">
                    <p>¿Deseas quitar esta línea de la guía? El cambio se aplicará al guardar la guía.</p>
                </div>
                <footer class="resource-modal-footer">
                    <button wire:click="$set('showDetailDeleteModal', false)" type="button" class="button secondary">Cancelar</button>
                    <button wire:click="confirmRemoveDetail" type="button" class="button danger">Quitar línea</button>
                </footer>
            </section>
        </div>
    @endif

</div>

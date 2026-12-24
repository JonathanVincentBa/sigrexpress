<div class="space-y-6">
    <section class="panel">
        <div class="panel-toolbar">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="m-0">Listado de Guías</h2>
                @can('cajas.cerrar')
                    <button type="button" wire:click="cambiarVista('crear')" class="button primary">
                        Crear Caja
                    </button>
                @endcan
                @can('cajas.gestionar')
                    <button type="button" wire:click="cambiarVista('revision')" class="button secondary">
                        Revisión Cajas
                    </button>
                @endcan
            </div>

            <div class="search-box">
                <input
                    type="search"
                    wire:model.live.debounce.300ms="searchText"
                    placeholder="Buscar por número de guía, remitente o destinatario..."
                    class="control"
                >
                <button type="button" wire:click="$refresh" class="button primary">Buscar</button>
            </div>
            <span>Total: <strong>{{ $guias->total() }}</strong></span>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>N.º guía</th>
                        <th>Usuario creador</th>
                        <th>Origen</th>
                        <th>Destino</th>
                        <th>Remitente</th>
                        <th>Creación</th>
                        <th>Valor</th>
                        <th>Estado</th>
                        <th class="actions-heading">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($guias as $guia)
                        <tr wire:key="guia-row-{{ $guia->id_cabecera }}">
                            <td><strong>{{ $guia->num_guia }}</strong></td>
                            <td>{{ $guia->usuario?->name ?? '—' }}</td>
                            <td>{{ $guia->origen_completo }}</td>
                            <td>{{ $guia->destino_completo }}</td>
                            <td>{{ $guia->nom_remitente }}</td>
                            <td>{{ $guia->created_at?->format('d/m/Y H:i') }}</td>
                            <td>${{ number_format((float) $guia->valor_guia, 2) }}</td>
                            <td>
                                <span class="badge {{ ($guia->estatus_cobro ?? 'Pendiente') === 'Cancelado' ? 'active' : 'security' }}">
                                    {{ $guia->estatus_cobro ?? 'Pendiente' }}
                                </span>
                                @if ($guia->estado !== '1')
                                    <span class="badge">Anulada</span>
                                @endif
                            </td>
                            <td>
                                <div class="row-actions">
                                    @can('cajas.gestionar')
                                        <button type="button" wire:click="abrirEdicion({{ $guia->id_cabecera }})" class="text-button">
                                            Editar
                                        </button>
                                    @endcan
                                    @can('cajas.cerrar')
                                        @if ($guia->estado === '1' && ($guia->estatus_cobro ?? 'Pendiente') === 'Pendiente')
                                        <button type="button" wire:click="solicitarPago({{ $guia->id_cabecera }})" class="text-button danger">
                                            Pagar
                                        </button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <strong>Sin guías encontradas</strong>
                                    <span>Intenta con otro número de guía, remitente o destinatario.</span>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($guias->hasPages())
            <div class="pagination-container">{{ $guias->links() }}</div>
        @endif
    </section>

    @include('livewire.resources.partials.guide-form', ['showGuideList' => false])

    {{-- Modal: Confirmar Pago / Cancelar Guía --}}
    @if ($confirmingPayId !== null)
        <div class="resource-modal-backdrop" role="dialog" aria-modal="true">
            <div class="resource-modal" style="max-width: 480px;">
                <div class="resource-modal-header">
                    <h2>Cancelar Guía</h2>
                    <button type="button" wire:click="cancelarConfirmacionPago" class="close-btn" aria-label="Cerrar">×</button>
                </div>
                <div class="resource-modal-body">
                    <p class="m-0 text-sm text-slate-700">Confirme si se pagó la guía</p>
                </div>
                <div class="resource-modal-footer">
                    <button type="button" wire:click="cancelarConfirmacionPago" class="button secondary">Cerrar</button>
                    <button type="button" wire:click="confirmarPagoGuia" class="button primary">Confirmar</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Creación de Cajas (Usuario) --}}
    @if ($vistaActiva === 'crear')
        <div class="resource-modal-backdrop" role="dialog" aria-modal="true">
            <div class="resource-modal resource-modal-lg">
                <div class="resource-modal-header">
                    <div>
                        <span class="eyebrow">Cierre Diario de Caja</span>
                        <h2>Creación de Cajas</h2>
                    </div>
                    <button type="button" wire:click="cambiarVista('listado')" class="close-btn" aria-label="Cerrar">×</button>
                </div>

                <form action="{{ route('caja.reportes.usuario') }}" method="GET">
                    <div class="resource-modal-body space-y-5">
                        <div class="form-grid">
                            <div class="field">
                                <label for="caja_usuario_nombre">Usuario</label>
                                @if ($isPrivilegedCajaUser)
                                    <div class="flex items-center gap-2">
                                        <input
                                            id="caja_usuario_nombre"
                                            type="search"
                                            wire:model.live.debounce.150ms="usuarioAdminSearch"
                                            placeholder="Buscar y seleccionar usuario..."
                                            class="control"
                                            autocomplete="off"
                                        >
                                        @if ($usuarioAdmin !== '')
                                            <button type="button" wire:click="limpiarUsuarioAdmin" class="button secondary text-xs">Limpiar</button>
                                        @endif
                                    </div>
                                    <input type="hidden" name="usuario" value="{{ $usuarioAdmin !== '' ? $usuarioAdmin : auth()->id() }}">
                                    <div class="mt-1.5 max-h-36 overflow-y-auto rounded-lg border border-slate-200 bg-slate-50/70 divide-y divide-slate-100">
                                        @forelse ($filteredUsers as $usu)
                                            <button
                                                type="button"
                                                wire:key="caja-user-opt-{{ $usu->id }}"
                                                wire:click="seleccionarUsuarioAdmin({{ $usu->id }})"
                                                class="w-full text-left px-3 py-1.5 text-xs flex items-center justify-between hover:bg-blue-50 {{ (string) $usuarioAdmin === (string) $usu->id ? 'bg-blue-50 font-bold text-blue-800' : 'text-slate-700' }}"
                                            >
                                                <span>{{ $usu->name }}</span>
                                                @if ((string) $usuarioAdmin === (string) $usu->id)
                                                    <span class="badge active">Seleccionado</span>
                                                @endif
                                            </button>
                                        @empty
                                            <div class="px-3 py-2 text-xs text-slate-400">Escribe para buscar usuarios</div>
                                        @endforelse
                                    </div>
                                    @if ($usuarioAdmin === '')
                                        <p class="text-xs text-slate-500">Sin seleccionar otro usuario, se generará tu propio cierre.</p>
                                    @endif
                                @else
                                    <input id="caja_usuario_nombre" type="text" readonly value="{{ strtoupper(auth()->user()?->name ?? '') }}" class="control bg-slate-50">
                                @endif
                            </div>
                            <div class="field">
                                <label for="caja_fecha_dia">Fecha</label>
                                <input id="caja_fecha_dia" type="date" name="fecha" wire:model.live="fechaCaja" max="{{ now('America/Guayaquil')->toDateString() }}" class="control tabular-nums">
                            </div>
                        </div>

                        <div class="table-wrap rounded-xl border border-slate-200">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Num. Guía</th>
                                        <th>Origen</th>
                                        <th>Destino</th>
                                        <th>Remitente</th>
                                        <th>Fecha de Cancelación</th>
                                        <th class="text-right">Valor de la Guía</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($guiasCajaDia as $guia)
                                        <tr wire:key="caja-dia-{{ $guia->id_cabecera }}">
                                            <td class="font-semibold tabular-nums">{{ $guia->num_guia }}</td>
                                            <td>{{ $guia->origen_completo }}</td>
                                            <td>{{ $guia->destino_completo }}</td>
                                            <td>{{ $guia->nom_remitente }}</td>
                                            <td class="tabular-nums">{{ $guia->fecha_cancelacion }}</td>
                                            <td class="text-right font-semibold tabular-nums">${{ number_format((float) $guia->valor_guia, 2) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6">
                                                <div class="empty-state">
                                                    <strong>Sin guías canceladas en la fecha</strong>
                                                    <span>Las guías canceladas por el usuario seleccionado en esta fecha aparecerán aquí.</span>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="5" class="font-bold text-slate-800">Total de dinero de las Guías</td>
                                        <td class="text-right font-bold text-emerald-700 tabular-nums">${{ number_format((float) $totalCajaDia, 2) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="resource-modal-footer">
                        <button type="button" wire:click="cambiarVista('listado')" class="button secondary">Cerrar</button>
                        <button type="submit" class="button primary">Generar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: Búsqueda / Revisión de Cajas de Usuarios --}}
    @if ($vistaActiva === 'revision')
        <div class="resource-modal-backdrop" role="dialog" aria-modal="true">
            <div class="resource-modal">
                <div class="resource-modal-header">
                    <div>
                        <span class="eyebrow">Control de Cajas</span>
                        <h2>Búsqueda de Cajas de Usuarios</h2>
                    </div>
                    <button type="button" wire:click="cambiarVista('listado')" class="close-btn" aria-label="Cerrar">×</button>
                </div>

                <form action="{{ route('caja.reportes.admin') }}" method="GET">
                    <div class="resource-modal-body space-y-4">
                        <div class="form-grid">
                            <div class="field">
                                <label for="admin_usuario_search">Usuario</label>
                                @if ($isPrivilegedCajaUser)
                                    <div class="flex items-center gap-2">
                                        <input
                                            id="admin_usuario_search"
                                            type="search"
                                            wire:model.live.debounce.150ms="usuarioAdminSearch"
                                            placeholder="Escribe para buscar y seleccionar usuario..."
                                            class="control"
                                            autocomplete="off"
                                        >
                                        @if ($usuarioAdmin !== '')
                                            <button type="button" wire:click="limpiarUsuarioAdmin" class="button secondary text-xs">Limpiar</button>
                                        @endif
                                    </div>
                                    <input type="hidden" name="usuario" value="{{ $usuarioAdmin }}">
                                    <div class="mt-1.5 max-h-36 overflow-y-auto rounded-lg border border-slate-200 bg-slate-50/70 divide-y divide-slate-100">
                                        @forelse ($filteredUsers as $usu)
                                            <button
                                                type="button"
                                                wire:key="admin-user-opt-{{ $usu->id }}"
                                                wire:click="seleccionarUsuarioAdmin({{ $usu->id }})"
                                                class="w-full text-left px-3 py-1.5 text-xs flex items-center justify-between hover:bg-blue-50 {{ (string) $usuarioAdmin === (string) $usu->id ? 'bg-blue-50 font-bold text-blue-800' : 'text-slate-700' }}"
                                            >
                                                <span>{{ $usu->name }}</span>
                                                @if ((string) $usuarioAdmin === (string) $usu->id)
                                                    <span class="badge active">Seleccionado</span>
                                                @endif
                                            </button>
                                        @empty
                                            <div class="px-3 py-2 text-xs text-slate-400">Sin usuarios coincidentes</div>
                                        @endforelse
                                    </div>
                                @else
                                    <input
                                        id="admin_usuario_search"
                                        type="text"
                                        readonly
                                        value="{{ auth()->user()?->name ?? '' }}"
                                        class="control bg-slate-50 font-semibold text-slate-800"
                                    >
                                    <input type="hidden" name="usuario" value="{{ $usuarioAdmin }}">
                                @endif
                            </div>

                            <div class="field">
                                <label for="admin_fecha">Seleccione una fecha</label>
                                <input
                                    id="admin_fecha"
                                    type="date"
                                    name="fecha"
                                    wire:model.live="fechaAdmin"
                                    max="{{ now('America/Guayaquil')->toDateString() }}"
                                    class="control tabular-nums"
                                    required
                                >
                            </div>
                        </div>
                    </div>

                    <div class="resource-modal-footer">
                        <button type="button" wire:click="cambiarVista('listado')" class="button secondary">Cerrar</button>
                        <button type="submit" class="button primary">Generar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
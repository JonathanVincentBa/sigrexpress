<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="eyebrow">Seguridad</p>
            <h1 class="text-2xl font-bold text-slate-900">Auditoría</h1>
            <p class="muted">Historial de cambios en ciudades, sucursales, personas y usuarios. Solo Super Admin.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="button secondary" wire:click="openMaintenance('export')">Exportar</button>
            <button type="button" class="button danger" wire:click="openMaintenance('purge')">Purgar antiguos</button>
        </div>
    </div>

    @if ($notice)
        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $notice }}</div>
    @endif

    <section class="panel p-5">
        <h2 class="mb-4 text-base font-bold text-slate-900">Filtros</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div class="field">
                <label for="audit-entity">Modelo / tabla</label>
                <x-searchable-select id="audit-entity" class="control" wire:model.live="entity">
                    <option value="">Todas</option>
                    @foreach ($entities as $item)
                        <option value="{{ $item }}">{{ $item }}</option>
                    @endforeach
                </x-searchable-select>
            </div>
            <div class="field">
                <label for="audit-action">Acción</label>
                <x-searchable-select id="audit-action" class="control" wire:model.live="action">
                    <option value="">Todas</option>
                    @foreach ($actions as $item)
                        <option value="{{ $item }}">{{ $item }}</option>
                    @endforeach
                </x-searchable-select>
            </div>
            <div class="field">
                <label for="audit-actor">Usuario responsable</label>
                <x-searchable-select id="audit-actor" class="control" wire:model.live="actor">
                    <option value="">Todos</option>
                    <option value="system">Sistema / consola / importación</option>
                    @foreach ($actors as $item)
                        <option value="{{ $item->user_id }}">{{ $item->actor_name ?: 'Usuario #'.$item->user_id }} (#{{ $item->user_id }})</option>
                    @endforeach
                </x-searchable-select>
            </div>
            <div class="field">
                <label for="audit-record">ID del registro</label>
                <input id="audit-record" type="number" min="1" class="control" wire:model.live.debounce.300ms="recordId" placeholder="Ej. 31">
                @error('recordId') <span class="field-error">{{ $message }}</span> @enderror
            </div>
            <div class="field">
                <label for="audit-from">Desde</label>
                <input id="audit-from" type="date" class="control" wire:model.live="from">
                @error('from') <span class="field-error">{{ $message }}</span> @enderror
            </div>
            <div class="field">
                <label for="audit-to">Hasta</label>
                <input id="audit-to" type="date" class="control" wire:model.live="to">
                @error('to') <span class="field-error">{{ $message }}</span> @enderror
            </div>
        </div>
        <div class="mt-4">
            <button type="button" class="button secondary" wire:click="clearFilters">Limpiar filtros</button>
        </div>
    </section>

    <section class="panel" aria-label="Eventos de auditoría">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Fecha (UTC)</th><th>Tabla / ID</th><th>Acción</th><th>Responsable</th><th>Contexto</th><th>Detalle</th></tr>
                </thead>
                <tbody>
                    @forelse ($events as $event)
                        <tr wire:key="audit-event-{{ $event->id }}">
                            <td>{{ $event->created_at?->format('Y-m-d H:i:s') }}</td>
                            <td><strong>{{ $event->entity }}</strong> #{{ $event->entity_id }}</td>
                            <td>{{ $event->action }}</td>
                            <td>{{ $event->actor_name ?: ($event->user_id ? 'Usuario #'.$event->user_id : 'Sistema / consola') }}</td>
                            <td>{{ $event->context }}</td>
                            <td><button type="button" class="text-button" wire:click="show({{ $event->id }})">Ver detalle</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><strong>No hay eventos para estos filtros.</strong></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($events->hasPages())
            <div class="pagination-container">{{ $events->links() }}</div>
        @endif
    </section>

    @if ($detail)
        <div class="resource-modal-backdrop" role="presentation" wire:key="audit-detail-{{ $detail->id }}">
            <section class="resource-modal" role="dialog" aria-modal="true" aria-labelledby="audit-detail-title" style="max-width:900px" x-on:keydown.escape.window="$wire.closeDetail()">
                <header class="resource-modal-header">
                    <div><p class="eyebrow">Auditoría</p><h2 id="audit-detail-title">{{ $detail->entity }} #{{ $detail->entity_id }} · {{ $detail->action }}</h2></div>
                    <button type="button" class="close-btn" wire:click="closeDetail" aria-label="Cerrar detalle">×</button>
                </header>
                <div class="resource-modal-body space-y-5">
                    <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="font-semibold">Fecha (UTC)</dt><dd>{{ $detail->created_at?->format('Y-m-d H:i:s') }}</dd></div>
                        <div><dt class="font-semibold">Usuario / ID</dt><dd>{{ $detail->actor_name ?: 'Sistema' }} {{ $detail->user_id ? '#'.$detail->user_id : '' }}</dd></div>
                        <div><dt class="font-semibold">Roles</dt><dd>{{ implode(', ', $detail->roles ?? []) ?: '—' }}</dd></div>
                        <div><dt class="font-semibold">Contexto</dt><dd>{{ $detail->context }}</dd></div>
                        <div><dt class="font-semibold">Ruta</dt><dd class="break-all">{{ $detail->route ?: '—' }}</dd></div>
                        <div><dt class="font-semibold">Acción / comando</dt><dd class="break-all">{{ $detail->action_name ?: $detail->command ?: '—' }}</dd></div>
                        <div><dt class="font-semibold">IP</dt><dd>{{ $detail->ip ?: '—' }}</dd></div>
                        <div><dt class="font-semibold">User agent</dt><dd class="break-all">{{ $detail->user_agent ?: '—' }}</dd></div>
                    </dl>
                    @php $fields = array_unique(array_merge(array_keys($detail->old_values ?? []), array_keys($detail->new_values ?? []))); @endphp
                    <div class="overflow-x-auto">
                        <table>
                            <thead><tr><th>Campo</th><th>Antes (old)</th><th>Después (new)</th></tr></thead>
                            <tbody>
                                @forelse ($fields as $field)
                                    <tr wire:key="audit-field-{{ $field }}">
                                        <th>{{ $field }}</th>
                                        <td class="bg-red-50 text-red-900">{{ isset($detail->old_values[$field]) ? (is_scalar($detail->old_values[$field]) ? $detail->old_values[$field] : json_encode($detail->old_values[$field], JSON_UNESCAPED_UNICODE)) : '—' }}</td>
                                        <td class="bg-emerald-50 text-emerald-900">{{ isset($detail->new_values[$field]) ? (is_scalar($detail->new_values[$field]) ? $detail->new_values[$field] : json_encode($detail->new_values[$field], JSON_UNESCAPED_UNICODE)) : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3">No hay campos modificados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <footer class="resource-modal-footer"><button type="button" class="button secondary" wire:click="closeDetail">Cerrar</button></footer>
            </section>
        </div>
    @endif

    @if ($maintenance !== '')
        <div class="resource-modal-backdrop" role="presentation" wire:key="audit-maintenance">
            <section class="resource-modal" role="dialog" aria-modal="true" aria-labelledby="audit-maintenance-title" style="max-width:520px" x-on:keydown.escape.window="$wire.closeMaintenance()">
                <header class="resource-modal-header">
                    <div><p class="eyebrow">Mantenimiento restringido</p><h2 id="audit-maintenance-title">{{ $maintenance === 'export' ? 'Confirmar exportación' : 'Confirmar purga' }}</h2></div>
                    <button type="button" class="close-btn" wire:click="closeMaintenance" aria-label="Cerrar confirmación">×</button>
                </header>
                <div class="resource-modal-body space-y-4">
                    @if ($maintenance === 'export')
                        <p>Se exportarán todos los eventos que cumplan los filtros actuales.</p>
                        <div class="field"><label for="audit-format">Formato</label>
                            <x-searchable-select id="audit-format" class="control" wire:model="format">
                                <option value="csv">CSV</option><option value="json">JSON</option>
                            </x-searchable-select>
                        </div>
                    @else
                        <p>Se eliminarán los eventos anteriores a la fecha elegida, sin filtros. No se puede deshacer.</p>
                        <div class="field"><label for="audit-cutoff">Anterior a</label>
                            <input id="audit-cutoff" type="date" class="control" wire:model="cutoff" max="{{ today()->subDays(90)->toDateString() }}">
                            @error('cutoff') <span class="field-error">{{ $message }}</span> @enderror
                        </div>
                    @endif
                    <div class="field">
                        <label for="audit-confirmation">Escribe {{ $maintenance === 'export' ? 'EXPORTAR' : 'PURGAR' }} para confirmar</label>
                        <input id="audit-confirmation" class="control" wire:model="confirmation" autocomplete="off">
                        @error('confirmation') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <footer class="resource-modal-footer">
                    <button type="button" class="button secondary" wire:click="closeMaintenance">Cancelar</button>
                    <button type="button" class="button {{ $maintenance === 'export' ? 'primary' : 'danger' }}" wire:click="confirmMaintenance" wire:loading.attr="disabled">Confirmar</button>
                </footer>
            </section>
        </div>
    @endif
</div>

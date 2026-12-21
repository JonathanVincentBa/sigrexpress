<?php

namespace App\Livewire\Resources;

use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('components.layouts.app')]
#[Title('Auditoría')]
class AuditManager extends Component
{
    use WithPagination;

    public string $entity = '';

    public string $action = '';

    public string $actor = '';

    public string $recordId = '';

    public string $from = '';

    public string $to = '';

    public ?int $detailId = null;

    public string $maintenance = '';

    public string $format = 'csv';

    public string $confirmation = '';

    public string $cutoff = '';

    public string $notice = '';

    public function boot(): void
    {
        Gate::authorize('audit.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['entity', 'action', 'actor', 'recordId', 'from', 'to'], true)) {
            $this->resetPage();
            $this->notice = '';
        }
    }

    public function clearFilters(): void
    {
        Gate::authorize('audit.view');
        $this->reset(['entity', 'action', 'actor', 'recordId', 'from', 'to']);
        $this->resetValidation();
        $this->resetPage();
    }

    public function show(int $id): void
    {
        Gate::authorize('audit.view');
        $this->detailId = AuditLog::query()->findOrFail($id)->id;
    }

    public function closeDetail(): void
    {
        Gate::authorize('audit.view');
        $this->detailId = null;
    }

    public function openMaintenance(string $mode): void
    {
        Gate::authorize('audit.view');
        abort_unless(in_array($mode, ['export', 'purge'], true), 404);
        $this->maintenance = $mode;
        $this->confirmation = '';
        $this->cutoff = $mode === 'purge' ? today()->subDays(90)->toDateString() : '';
        $this->resetValidation();
    }

    public function closeMaintenance(): void
    {
        Gate::authorize('audit.view');
        $this->reset(['maintenance', 'confirmation', 'cutoff']);
        $this->resetValidation();
    }

    public function confirmMaintenance(): ?StreamedResponse
    {
        Gate::authorize('audit.view');
        abort_unless(in_array($this->maintenance, ['export', 'purge'], true), 404);

        if ($this->maintenance === 'export') {
            $this->validate([
                'format' => ['required', Rule::in(['csv', 'json'])],
                'confirmation' => ['required', Rule::in(['EXPORTAR'])],
            ], ['confirmation.in' => 'Escribe EXPORTAR para confirmar.']);
            $this->filters();
            $format = $this->format;
            $filters = $this->filterValues();
            $this->closeMaintenance();

            return response()->streamDownload(function () use ($format, $filters): void {
                $output = fopen('php://output', 'w');
                if ($format === 'csv') {
                    fputcsv($output, ['id', 'tabla', 'registro_id', 'accion', 'old', 'new', 'user_id', 'autor', 'roles', 'contexto', 'ruta', 'accion_ruta', 'comando', 'ip', 'user_agent', 'fecha'], ',', '"', '');
                } else {
                    fwrite($output, '[');
                }
                $first = true;
                foreach (AuditLog::query()->filtered($filters)->lazyByIdDesc(500) as $event) {
                    if ($format === 'csv') {
                        fputcsv($output, array_map($this->csvValue(...), array_values($this->exportRow($event))), ',', '"', '');
                    } else {
                        fwrite($output, ($first ? '' : ',').json_encode($this->exportRow($event), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                    }
                    $first = false;
                }
                if ($format === 'json') {
                    fwrite($output, ']');
                }
                fclose($output);
            }, 'auditoria_'.now()->format('Ymd_His').'.'.$format, [
                'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json',
            ]);
        }

        $this->validate([
            'cutoff' => ['required', 'date', 'before_or_equal:'.today()->subDays(90)->toDateString()],
            'confirmation' => ['required', Rule::in(['PURGAR'])],
        ], [
            'cutoff.before_or_equal' => 'Solo puedes purgar registros con al menos 90 días de antigüedad.',
            'confirmation.in' => 'Escribe PURGAR para confirmar.',
        ]);
        $cutoff = $this->cutoff.' 00:00:00';
        $total = DB::transaction(function () use ($cutoff): int {
            $total = 0;
            do {
                $ids = AuditLog::query()->where('created_at', '<', $cutoff)->limit(500)->pluck('id');
                $total += AuditLog::query()->whereIn('id', $ids)->delete();
            } while ($ids->isNotEmpty());

            return $total;
        });
        $this->closeMaintenance();
        $this->notice = $total.' registro(s) purgados.';
        $this->resetPage();

        return null;
    }

    private function filters(): void
    {
        $this->validate([
            'entity' => ['nullable', Rule::in(AuditLog::ENTITIES)],
            'action' => ['nullable', Rule::in(AuditLog::ACTIONS)],
            'actor' => ['nullable', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== 'system' && (! ctype_digit((string) $value) || (int) $value < 1)) {
                    $fail('Selecciona un usuario válido.');
                }
            }],
            'recordId' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
    }

    /** @return array<string, string> */
    private function filterValues(): array
    {
        return [
            'entity' => $this->entity, 'action' => $this->action, 'actor' => $this->actor,
            'recordId' => $this->recordId, 'from' => $this->from, 'to' => $this->to,
        ];
    }

    private function query(): Builder
    {
        return AuditLog::query()->filtered($this->filterValues());
    }

    /** @return array<string, mixed> */
    private function exportRow(AuditLog $event): array
    {
        return [
            'id' => $event->id, 'tabla' => $event->entity, 'registro_id' => $event->entity_id, 'accion' => $event->action,
            'old' => $event->old_values, 'new' => $event->new_values,
            'user_id' => $event->user_id, 'autor' => $event->actor_name, 'roles' => $event->roles,
            'contexto' => $event->context, 'ruta' => $event->route, 'accion_ruta' => $event->action_name,
            'comando' => $event->command, 'ip' => $event->ip, 'user_agent' => $event->user_agent,
            'fecha' => $event->created_at?->toDateTimeString(),
        ];
    }

    private function csvValue(mixed $value): string
    {
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        $value = (string) $value;

        return preg_match('/^[\s]*[=+\-@]/', $value) ? "'".$value : $value;
    }

    public function render(): View
    {
        Gate::authorize('audit.view');
        $this->filters();

        return view('livewire.resources.audit-manager', [
            'events' => $this->query()->orderByDesc('created_at')->orderByDesc('id')->paginate(20),
            'detail' => $this->detailId === null ? null : AuditLog::query()->findOrFail($this->detailId),
            'actors' => AuditLog::query()->whereNotNull('user_id')->selectRaw('user_id, MAX(actor_name) as actor_name')
                ->groupBy('user_id')->orderBy('user_id')->get(),
            'entities' => AuditLog::ENTITIES,
            'actions' => AuditLog::ACTIONS,
        ]);
    }
}

<?php

namespace App\Livewire\Resources;

use App\Concerns\WithSweetAlert;
use App\Models\Cabecera;
use App\Models\Ciudad;
use App\Models\Detalle;
use App\Models\FormasPago;
use App\Models\Persona;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\User;
use App\Services\GuideReportService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Gestión de Caja y Cierres')]
class CajaManager extends Component
{
    use WithPagination;
    use WithSweetAlert;

    public string $vistaActiva = 'listado'; // listado | crear | revision

    public string $searchText = '';

    public string $fechaCaja = '';

    public string $usuarioAdmin = '';

    public string $usuarioAdminSearch = '';

    public string $fechaAdmin = '';

    public string $remitenteSearch = '';

    public string $origenSearch = '';

    public string $destinoSearch = '';

    public ?int $confirmingPayId = null;

    public ?int $editingId = null;

    public string $edit_num_guia = '';

    public string $edit_id_forma_pago = '';

    public string $edit_recargo = '0.00';

    public string $edit_flete = '0.00';

    public string $edit_prima = '0.00';

    public string $edit_valor_guia = '0.00';

    public string $edit_ciudad_origen = '';

    public string $edit_ciudad_destino = '';

    public string $edit_id_persona = '';

    public string $edit_nota = '';

    /** @var list<array{id_detalle:int, cantidad:int, descripcion:string, v_unitario:float, v_parcial:float}> */
    public array $editDetalles = [];

    public function mount(): void
    {
        $hoy = now('America/Guayaquil')->toDateString();
        $this->fechaCaja = $hoy;
        $this->fechaAdmin = $hoy;
        $this->aplicarReglaRolUsuarioAdmin();
    }

    public function isPrivilegedCajaUser(): bool
    {
        return $this->currentUser()?->isAdministrator() ?? false;
    }

    private function aplicarReglaRolUsuarioAdmin(): void
    {
        $user = $this->currentUser();
        if (! $user) {
            return;
        }

        if (! $this->isPrivilegedCajaUser()) {
            $this->usuarioAdmin = (string) $user->id;
            $this->usuarioAdminSearch = (string) $user->name;
        }
    }

    public function seleccionarUsuarioAdmin(int $userId): void
    {
        if (! $this->isPrivilegedCajaUser()) {
            return;
        }

        $user = User::query()->findOrFail($userId);

        $this->usuarioAdmin = (string) $user->id;
        $this->usuarioAdminSearch = $user->name;
    }

    public function limpiarUsuarioAdmin(): void
    {
        if (! $this->isPrivilegedCajaUser()) {
            return;
        }

        $this->usuarioAdmin = '';
        $this->usuarioAdminSearch = '';
    }

    public function seleccionarRemitente(int $personaId, string $personaNombre): void
    {
        $this->edit_id_persona = (string) $personaId;
        $this->remitenteSearch = $personaNombre;
    }

    public function seleccionarCiudadOrigen(string $ciudad): void
    {
        $this->edit_ciudad_origen = $ciudad;
        $this->origenSearch = $ciudad;
    }

    public function seleccionarCiudadDestino(string $ciudad): void
    {
        $this->edit_ciudad_destino = $ciudad;
        $this->destinoSearch = $ciudad;
    }

    public function cambiarVista(string $vista): void
    {
        if (in_array($vista, ['listado', 'crear', 'revision'], true)) {
            if ($vista === 'crear') {
                abort_unless($this->currentUser()?->can('cajas.cerrar'), 403);
            }

            if ($vista === 'revision') {
                abort_unless($this->currentUser()?->can('cajas.gestionar'), 403);
            }

            $this->vistaActiva = $vista;
            $this->editingId = null;
            $this->confirmingPayId = null;
            $this->aplicarReglaRolUsuarioAdmin();
            $this->resetValidation();
        }
    }

    public function updatedSearchText(): void
    {
        $this->resetPage();
    }

    public function updatedFechaAdmin(): void
    {
        $hoy = now('America/Guayaquil')->toDateString();
        if ($this->fechaAdmin !== '' && $this->fechaAdmin > $hoy) {
            $this->fechaAdmin = '';
            $this->alertError('Fecha inválida', '¡Debe seleccionar una fecha igual o menor a la fecha actual!');
        }
    }

    public function updatedFechaCaja(): void
    {
        $hoy = now('America/Guayaquil')->toDateString();
        if ($this->fechaCaja !== '' && $this->fechaCaja > $hoy) {
            $this->fechaCaja = '';
            $this->alertError('Fecha inválida', '¡Debe seleccionar una fecha igual o menor a la fecha actual!');
        }
    }

    public function solicitarPago(int $idCabecera): void
    {
        abort_unless($this->currentUser()?->can('cajas.cerrar'), 403);

        $this->confirmingPayId = $idCabecera;
    }

    public function cancelarConfirmacionPago(): void
    {
        $this->confirmingPayId = null;
    }

    public function confirmarPagoGuia(): void
    {
        if ($this->confirmingPayId === null) {
            return;
        }

        $user = $this->currentUser();
        if (! $user) {
            return;
        }
        abort_unless($user->can('cajas.cerrar'), 403);

        $cabecera = Cabecera::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->findOrFail($this->confirmingPayId);

        if ($cabecera->estado !== '1' || $cabecera->estatus_cobro !== 'Pendiente') {
            $this->confirmingPayId = null;
            $this->alertError('No se puede registrar el pago', 'La guía ya está cancelada o no está activa.');

            return;
        }

        $cabecera->update([
            'id_users_update' => $user->id,
            'estatus_cobro' => 'Cancelado',
            'fecha_cancelacion' => now('America/Guayaquil'),
        ]);

        $this->confirmingPayId = null;
        $this->alertSuccess('Guía cancelada', 'La guía se marcó como cancelada y se registró en tu caja.');
    }

    public function abrirEdicion(int $idCabecera): void
    {
        abort_unless($this->currentUser()?->can('cajas.gestionar'), 403);

        $cabecera = Cabecera::query()
            ->forGuideManagement($this->currentUser())
            ->with([
                'persona',
                'detalles' => fn ($query) => $query->forGuideManagement($this->currentUser()),
            ])
            ->findOrFail($idCabecera);

        $this->editingId = $cabecera->id_cabecera;
        $this->edit_num_guia = (string) $cabecera->num_guia;
        $this->edit_id_forma_pago = (string) $cabecera->id_forma_pago;
        $this->edit_recargo = number_format((float) ($cabecera->recargo ?? 0), 3, '.', '');
        $this->edit_flete = number_format((float) $cabecera->flete, 2, '.', '');
        $this->edit_prima = number_format((float) ($cabecera->prima ?? 0), 2, '.', '');
        $this->edit_valor_guia = number_format((float) $cabecera->valor_guia, 2, '.', '');
        $this->edit_ciudad_origen = (string) $cabecera->ciudad_origen;
        $this->edit_ciudad_destino = (string) $cabecera->ciudad_destino;
        $this->edit_id_persona = (string) $cabecera->id_persona;
        $this->edit_nota = (string) ($cabecera->nota ?? '');

        $this->origenSearch = $this->edit_ciudad_origen;
        $this->destinoSearch = $this->edit_ciudad_destino;
        $this->remitenteSearch = (string) ($cabecera->persona?->nombre ?? $cabecera->nom_remitente ?? '');

        $this->editDetalles = $cabecera->detalles->map(fn (Detalle $d): array => [
            'id_detalle' => (int) $d->id_detalle,
            'cantidad' => (int) $d->cantidad,
            'descripcion' => (string) $d->descripcion,
            'v_unitario' => (float) $d->v_unitario,
            'v_parcial' => (float) $d->v_parcial,
        ])->all();
    }

    public function cerrarEdicion(): void
    {
        $this->editingId = null;
        $this->editDetalles = [];
        $this->remitenteSearch = '';
        $this->origenSearch = '';
        $this->destinoSearch = '';
        $this->resetValidation();
    }

    public function recalcularTotalesEdicion(): void
    {
        $flete = 0.0;
        foreach ($this->editDetalles as $i => $det) {
            $unitValue = round((float) ($det['v_unitario'] ?? 0), 2);
            $parcial = round(((int) ($det['cantidad'] ?? 0)) * $unitValue, 2);
            $this->editDetalles[$i]['v_unitario'] = $unitValue;
            $this->editDetalles[$i]['v_parcial'] = $parcial;
            $flete += $parcial;
        }

        $flete = round($flete, 2);
        $recargo = round((float) ($this->edit_recargo !== '' ? $this->edit_recargo : 0), 2);
        $prima = round((float) ($this->edit_prima !== '' ? $this->edit_prima : 0), 2);

        $this->edit_flete = number_format($flete, 2, '.', '');
        $this->edit_recargo = number_format($recargo, 2, '.', '');
        $this->edit_prima = number_format($prima, 2, '.', '');
        $this->edit_valor_guia = number_format(round($flete + $prima + $recargo, 2), 2, '.', '');
    }

    public function guardarEdicion(): void
    {
        if ($this->editingId === null) {
            return;
        }

        abort_unless($this->currentUser()?->can('cajas.gestionar'), 403);

        $this->validate([
            'edit_num_guia' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('cabecera', 'num_guia')->ignore($this->editingId, 'id_cabecera'),
            ],
            'edit_id_forma_pago' => ['required', 'integer', 'exists:formas_pago,id_formas_pago'],
            'edit_recargo' => ['nullable', 'numeric', 'min:0'],
            'edit_prima' => ['nullable', 'numeric', 'min:0'],
            'edit_ciudad_origen' => ['required', 'string', 'max:50'],
            'edit_ciudad_destino' => ['required', 'string', 'max:50'],
            'edit_id_persona' => [
                'required',
                'integer',
                Rule::exists('persona', 'id_persona')->where(fn ($query) => $query->where('tipo_persona', 'C')),
            ],
            'edit_nota' => ['nullable', 'string'],
            'editDetalles' => ['required', 'array', 'min:1'],
            'editDetalles.*.id_detalle' => ['required', 'integer', 'distinct'],
            'editDetalles.*.cantidad' => ['required', 'integer', 'min:1'],
            'editDetalles.*.descripcion' => ['required', 'string', 'max:100'],
            'editDetalles.*.v_unitario' => ['required', 'numeric', 'min:0'],
        ]);

        $this->recalcularTotalesEdicion();
        $user = $this->currentUser();

        try {
            DB::transaction(function () use ($user): void {
                $cabecera = Cabecera::query()
                    ->forGuideManagement($user)
                    ->findOrFail($this->editingId);

                $formaPagoId = (int) $this->edit_id_forma_pago;

                $cabecera->update([
                    'num_guia' => (int) $this->edit_num_guia,
                    'id_forma_pago' => $formaPagoId,
                    'recargo' => round((float) ($this->edit_recargo !== '' ? $this->edit_recargo : 0), 2),
                    'flete' => (float) $this->edit_flete,
                    'prima' => round((float) ($this->edit_prima !== '' ? $this->edit_prima : 0), 2),
                    'valor_guia' => (float) $this->edit_valor_guia,
                    'ciudad_origen' => $this->edit_ciudad_origen,
                    'ciudad_destino' => $this->edit_ciudad_destino,
                    'id_persona' => (int) $this->edit_id_persona,
                    'nota' => $this->edit_nota,
                    'estatus_cobro' => $formaPagoId === 1 ? 'Cancelado' : 'Pendiente',
                    'fecha_cancelacion' => $formaPagoId === 1
                        ? ($cabecera->fecha_cancelacion ?? now('America/Guayaquil'))
                        : null,
                    'id_users_update' => $cabecera->estatus_cobro === 'Cancelado' && $formaPagoId === 1
                        ? $cabecera->id_users_update
                        : ($user?->id ?? $cabecera->id_users_update),
                ]);

                foreach ($this->editDetalles as $det) {
                    Detalle::query()
                        ->forGuideManagement($user)
                        ->where('id_detalle', $det['id_detalle'])
                        ->where('id_cabecera', $cabecera->id_cabecera)
                        ->firstOrFail()
                        ->update([
                            'cantidad' => (int) $det['cantidad'],
                            'descripcion' => (string) $det['descripcion'],
                            'v_unitario' => round((float) $det['v_unitario'], 2),
                            'v_parcial' => (float) $det['v_parcial'],
                        ]);
                }
            });

            $this->editingId = null;
            $this->alertSuccess('Registro actualizado', 'La guía y sus detalles se guardaron correctamente.');
        } catch (\Throwable $exception) {
            report($exception);
            $this->alertError('Error', 'No se pudo guardar el registro.');
        }
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    public function render()
    {
        $this->aplicarReglaRolUsuarioAdmin();

        $user = $this->currentUser();
        $isPrivileged = $this->isPrivilegedCajaUser();
        $search = trim($this->searchText);
        $fechaActiva = $this->fechaCaja ?: now('America/Guayaquil')->toDateString();

        $guiasQuery = Cabecera::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->with([
                'usuario',
                'persona',
                'sucursal' => fn ($query) => $query->withoutGlobalScope(AssignedBranchScope::class)->with('ciudad'),
                'sucursalDestino' => fn ($query) => $query->withoutGlobalScope(AssignedBranchScope::class)->with('ciudad'),
            ]);

        $canSeeAllGuides = $user?->canManageGuidesAcrossBranches() ?? false;

        if (! $canSeeAllGuides) {
            if ($user?->id_sucursal !== null) {
                $guiasQuery->where('id_sucursal', $user->id_sucursal);
            } else {
                $guiasQuery->whereRaw('1 = 0');
            }
        }

        if ($search !== '') {
            $guiasQuery->where(function ($q) use ($search): void {
                $q->where('num_guia', 'like', "%{$search}%")
                    ->orWhere('nom_remitente', 'like', "%{$search}%")
                    ->orWhere('nom_destinatario', 'like', "%{$search}%");
            });
        }

        $targetUserId = $isPrivileged && $this->usuarioAdmin !== '' ? (int) $this->usuarioAdmin : (int) $user?->id;
        $cierre = app(GuideReportService::class)->obtenerCierreDiarioUsuario(
            $targetUserId,
            $fechaActiva,
            $fechaActiva,
            $isPrivileged || $user?->canManageGuidesAcrossBranches() ? null : $user?->id_sucursal,
        );

        $userQuery = mb_strtolower(trim($this->usuarioAdminSearch));
        $filteredUsers = $isPrivileged
            ? User::query()
                ->when($userQuery !== '', fn ($query) => $query->where('name', 'like', "%{$userQuery}%"))
                ->orderBy('name')
                ->limit(12)
                ->get(['id', 'name'])
            : collect();

        $filteredPersonas = $this->editingId !== null
            ? Persona::query()
                ->where('estado', '1')
                ->when(trim($this->remitenteSearch) !== '', fn ($query) => $query->where('nombre', 'like', '%'.trim($this->remitenteSearch).'%'))
                ->orderBy('nombre')
                ->limit(12)
                ->get(['id_persona', 'nombre'])
            : collect();

        $filteredOrigenes = $this->editingId !== null
            ? Ciudad::query()
                ->where('estado', '1')
                ->when(trim($this->origenSearch) !== '', fn ($query) => $query->where('descripcion', 'like', '%'.trim($this->origenSearch).'%'))
                ->orderBy('descripcion')
                ->limit(12)
                ->get(['id_ciudad', 'descripcion'])
            : collect();

        $filteredDestinos = $this->editingId !== null
            ? Ciudad::query()
                ->where('estado', '1')
                ->when(trim($this->destinoSearch) !== '', fn ($query) => $query->where('descripcion', 'like', '%'.trim($this->destinoSearch).'%'))
                ->orderBy('descripcion')
                ->limit(12)
                ->get(['id_ciudad', 'descripcion'])
            : collect();

        return view('livewire.resources.caja-manager', [
            'guias' => $guiasQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id_cabecera')
                ->paginate(10),
            'guiasCajaDia' => $cierre['guias'],
            'totalCajaDia' => $cierre['total_valor'],
            'formasPago' => FormasPago::query()->where('estado', '1')->orderBy('descripcion')->get(),
            'filteredUsers' => $filteredUsers,
            'filteredPersonas' => $filteredPersonas,
            'filteredOrigenes' => $filteredOrigenes,
            'filteredDestinos' => $filteredDestinos,
            'isPrivilegedCajaUser' => $isPrivileged,
        ]);
    }
}

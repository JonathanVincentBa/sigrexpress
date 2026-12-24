<?php

namespace App\Livewire\Resources;

use App\Models\Cabecera;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\User;
use App\Services\GuideReportService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('components.layouts.app')]
#[Title('Gestión de Caja y Cierres')]
class CajaManager extends CabeceraManager
{
    public string $vistaActiva = 'listado'; // listado | crear | revision

    public string $searchText = '';

    public string $fechaCaja = '';

    public string $usuarioAdmin = '';

    public string $usuarioAdminSearch = '';

    public string $fechaAdmin = '';

    public ?int $confirmingPayId = null;

    public ?int $editingId = null;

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

    protected function isCajaContext(): bool
    {
        return true;
    }

    public function edit(int $id): void
    {
        parent::edit($id);
        $this->editingId = $this->selectedId;
    }

    public function abrirEdicion(int $idCabecera): void
    {
        $this->edit($idCabecera);
    }

    public function guardarEdicion(): void
    {
        $this->save();
    }

    public function save(): void
    {
        parent::save();
        if (! $this->showModal) {
            $this->editingId = null;
        }
    }

    public function closeGuideForm(): void
    {
        parent::closeGuideForm();
        $this->cerrarEdicion();
    }

    public function cerrarEdicion(): void
    {
        $this->editingId = null;
        $this->showModal = false;
        $this->resetValidation();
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
            $this->showModal = false;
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

        return view('livewire.resources.caja-manager', [
            'guias' => $guiasQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id_cabecera')
                ->paginate(10),
            'guiasCajaDia' => $cierre['guias'],
            'totalCajaDia' => $cierre['total_valor'],
            ...$this->guideFormViewData(),
            'filteredUsers' => $filteredUsers,
            'isPrivilegedCajaUser' => $isPrivileged,
        ]);
    }
}

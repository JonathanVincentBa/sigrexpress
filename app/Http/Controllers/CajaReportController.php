<?php

namespace App\Http\Controllers;

use App\Models\Cabecera;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\User;
use App\Services\GuideReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CajaReportController extends Controller
{
    public function usuarioPdf(Request $request, GuideReportService $reportService): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdministrator() || $actor->id_sucursal !== null, 403);

        $validated = validator([
            'fecha' => $request->input('fecha', now('America/Guayaquil')->toDateString()),
            'usuario' => $request->input('usuario'),
        ], [
            'fecha' => ['required', 'date', 'before_or_equal:'.now('America/Guayaquil')->toDateString()],
            'usuario' => ['nullable', 'integer', 'exists:users,id'],
        ])->validate();

        $requestedUserId = $validated['usuario'] ?? null;
        if (! $actor->isAdministrator() && $requestedUserId !== null) {
            abort_unless((int) $requestedUserId === (int) $actor->id, 403);
        }

        $targetUser = $actor->isAdministrator() && $requestedUserId !== null
            ? User::query()->findOrFail((int) $requestedUserId)
            : $actor;

        $datos = $reportService->obtenerCierreDiarioUsuario(
            (int) $targetUser->id,
            $validated['fecha'],
            $validated['fecha'],
            $actor->isBranchRestricted() && ! $actor->canManageGuidesAcrossBranches() ? $actor->id_sucursal : null,
            'actualizado',
        );

        return Pdf::loadView('caja.reportes.usuario', [
            'usuario' => $targetUser,
            'guias' => $datos['guias'],
            'total' => $datos['total_valor'],
            'suma' => $datos['suma'],
            'users' => $targetUser,
            'fecha' => $validated['fecha'],
        ])->setPaper('a4', 'portrait')->download('CajaUsuario.pdf');
    }

    public function adminPdf(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can('cajas.gestionar'), 403);
        abort_unless($actor->isAdministrator() || $actor->id_sucursal !== null, 403);

        $validated = $request->validate([
            'usuario' => ['required', 'integer', 'exists:users,id'],
            'fecha' => ['required', 'date', 'before_or_equal:'.now('America/Guayaquil')->toDateString()],
        ]);

        $targetUser = User::query()->findOrFail((int) $validated['usuario']);

        $query = Cabecera::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->with([
                'persona',
                'sucursal' => fn ($q) => $q->withoutGlobalScope(AssignedBranchScope::class)->with('ciudad'),
                'sucursalDestino' => fn ($q) => $q->withoutGlobalScope(AssignedBranchScope::class)->with('ciudad'),
                'formaPago',
            ])
            ->where('estado', '1')
            ->where('id_users_update', $targetUser->id)
            ->where('estatus_cobro', 'Cancelado')
            ->whereNotNull('fecha_cancelacion')
            ->whereDate('fecha_cancelacion', $validated['fecha']);

        if ($actor->isBranchRestricted() && ! $actor->canManageGuidesAcrossBranches() && ! empty($actor->id_sucursal)) {
            $query->where('id_sucursal', $actor->id_sucursal);
        }

        $guias = $query->orderBy('fecha_cancelacion')->orderBy('id_cabecera')->get();
        $total = (float) $guias->sum(fn (Cabecera $g) => (float) $g->valor_guia);

        return Pdf::loadView('caja.reportes.admin', [
            'targetUser' => $targetUser,
            'guias' => $guias,
            'total' => $total,
            'fecha' => $validated['fecha'],
        ])->setPaper('a4', 'portrait')->download('CajaUsuario.pdf');
    }
}

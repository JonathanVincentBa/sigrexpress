<?php

use App\Http\Controllers\CajaReportController;
use App\Http\Controllers\GuideCustomerSearchController;
use App\Http\Controllers\ManifestPdfController;
use App\Http\Controllers\ReportesController;
use App\Http\Controllers\ReportExportController;
use App\Livewire\DashboardManager;
use App\Livewire\Resources\AuditManager;
use App\Livewire\Resources\CabeceraManager;
use App\Livewire\Resources\CajaManager;
use App\Livewire\Resources\CargoManager;
use App\Livewire\Resources\CiudadManager;
use App\Livewire\Resources\DetalleManager;
use App\Livewire\Resources\EmpresaManager;
use App\Livewire\Resources\FormasPagoManager;
use App\Livewire\Resources\GuiaEstadoManager;
use App\Livewire\Resources\ManifiestoManager;
use App\Livewire\Resources\MotivoTrasladoManager;
use App\Livewire\Resources\PersonaManager;
use App\Livewire\Resources\ReportesManager;
use App\Livewire\Resources\RoleManager;
use App\Livewire\Resources\SucursalManager;
use App\Livewire\Resources\UserManager;
use App\Livewire\Resources\VehiculoManager;
use App\Livewire\Tracking\TrackingGuia;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::view('/', 'welcome')->name('home');
Route::livewire('/seguimiento-guia', TrackingGuia::class)->name('tracking.guia');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', DashboardManager::class)->name('dashboard');
});

Route::middleware('auth')->group(function () {
    Route::livewire('auditoria', AuditManager::class)
        ->middleware('can:audit.view')
        ->name('audit.index');
    // Manual de ayuda
    Route::get('manual-ayuda', function () {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $exists = $disk->exists('manual/manual_usuario.pdf');

        return view('help.manual', [
            'manualExists' => $exists,
            'manualUrl' => $exists ? $disk->url('manual/manual_usuario.pdf') : null,
        ]);
    })->name('manual.index');

    Route::get('manual-ayuda/descargar', function () {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        abort_unless($disk->exists('manual/manual_usuario.pdf'), 404);

        return $disk->download('manual/manual_usuario.pdf', 'Manual-Usuario-SIGRExpress.pdf');
    })->name('manual.download');

    // Módulos Operativos (Protegidos por permisos)
    Route::middleware('can:guias.acceso')->group(function () {
        Route::livewire('resources/guias', CabeceraManager::class)->name('resources.cabecera.index');
        Route::get('resources/guias/{guide}/pdf', [ReportExportController::class, 'guidePdf'])->name('resources.guias.pdf');
        Route::get('resources/guias/clientes/buscar', GuideCustomerSearchController::class)->name('resources.guias.clientes.buscar');
        Route::livewire('resources/detalles', DetalleManager::class)->middleware('can:guias.modulos_operativos')->name('resources.detalle.index');
        Route::livewire('resources/estados-guia', GuiaEstadoManager::class)->middleware('can:guias.modulos_operativos')->name('resources.guia-estado.index');
        Route::livewire('resources/manifiestos', ManifiestoManager::class)->middleware('can:guias.modulos_operativos')->name('resources.manifiesto.index');
        Route::get('manifiestos/{manifest}/pdf', ManifestPdfController::class)->middleware('can:guias.modulos_operativos')->name('manifiests.pdf');
    });

    Route::middleware('can:cajas.ver')->group(function () {
        Route::livewire('resources/caja', CajaManager::class)->name('resources.caja.index');
        Route::get('caja/reportes/usuario', [CajaReportController::class, 'usuarioPdf'])
            ->middleware('can:cajas.cerrar')
            ->name('caja.reportes.usuario');
        Route::get('caja/reportes/admin', [CajaReportController::class, 'adminPdf'])
            ->middleware('can:cajas.gestionar')
            ->name('caja.reportes.admin');
    });

    Route::middleware('can:clientes.acceso')->group(function () {
        Route::livewire('resources/personas', PersonaManager::class)->name('resources.persona.index');
    });

    Route::middleware(['auth', 'verified', 'can:reportes.ver'])->group(function () {
        Route::prefix('reportes')->group(function () {
            Route::livewire('/', ReportesManager::class)->name('reports.index');
            Route::get('/controlador', [ReportesController::class, 'index'])->name('reports.controller');
            Route::get('/clientes/buscar', [ReportesController::class, 'buscarClientes'])->name('reports.clientes.buscar');
            Route::post('/generar', [ReportesController::class, 'generar'])->name('reports.generar');
            Route::get('/cierre-usuario', [ReportesController::class, 'cierreCajaUsuario'])->name('reports.cierre.usuario');

            // Aliases de URL manteniendo nombres únicos
            Route::post('/generar-reporte', [ReportesController::class, 'generar'])->name('reportes.generar');
            Route::get('/cierre-usuario-pdf', [ReportesController::class, 'cierreCajaUsuario'])->name('reportes.cierre.usuario');
        });
        Route::get('/reportes-general', fn () => redirect()->route('reports.index'))->name('reportes.index');
    });

    // Módulos Administrativos y de Seguridad
    Route::middleware('can:usuarios.ver')->group(function () {
        Route::livewire('resources/usuarios', UserManager::class)->name('resources.users.index');
    });

    Route::middleware('can:roles.gestionar')->group(function () {
        Route::livewire('resources/roles', RoleManager::class)->name('resources.roles.index');
        Route::livewire('resources/empresas', EmpresaManager::class)->name('resources.empresa.index');
        Route::livewire('resources/sucursales', SucursalManager::class)->name('resources.sucursal.index');
        Route::livewire('resources/ciudades', CiudadManager::class)->name('resources.ciudad.index');
        Route::livewire('resources/cargos', CargoManager::class)->name('resources.cargo.index');
        Route::livewire('resources/motivos-traslado', MotivoTrasladoManager::class)->name('resources.motivo-traslado.index');
        Route::livewire('resources/formas-pago', FormasPagoManager::class)->name('resources.formas-pago.index');
        Route::livewire('resources/vehiculos', VehiculoManager::class)->name('resources.vehiculo.index');
    });
});

require __DIR__.'/settings.php';

<?php

use App\Exports\ReporteGeneralExport;
use App\Livewire\Resources\CabeceraManager;
use App\Livewire\Resources\CajaManager;
use App\Livewire\Resources\ReportesManager;
use App\Models\Cabecera;
use App\Models\Cargo;
use App\Models\Ciudad;
use App\Models\Detalle;
use App\Models\Empresa;
use App\Models\FormasPago;
use App\Models\MotivoTraslado;
use App\Models\Persona;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\GuideReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function cajaTestPermission(string $name): Permission
{
    return Permission::query()->firstOrCreate([
        'name' => $name,
        'guard_name' => 'web',
    ]);
}

/**
 * @return array{Cabecera, Detalle}
 */
function createCajaTestGuide(User $user, int $guideNumber = 987654321, ?Sucursal $branchOverride = null): array
{
    $company = Empresa::query()->create([
        'razon_social' => 'Empresa de caja',
        'ruc' => '1790000000001',
        'direccion' => 'Av. Principal',
        'telefono' => '022000000',
        'email' => 'caja@example.test',
        'representante' => 'Representante',
        'porcentaje_impuesto' => 15,
        'estado' => '1',
    ]);
    $cargo = Cargo::query()->create(['descripcion' => 'Cliente', 'estado' => '1']);
    $city = Ciudad::query()->create(['descripcion' => 'Quito', 'estado' => '1']);
    $branch = Sucursal::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_ciudad' => $city->id_ciudad,
        'nombre' => 'Agencia de caja',
        'direccion' => 'Av. Principal',
        'telefono' => '022000000',
        'email' => 'sucursal-caja@example.test',
        'estado' => '1',
    ]);
    $reason = MotivoTraslado::query()->create(['descripcion' => 'Venta', 'estado' => '1']);
    $payment = FormasPago::query()->create(['descripcion' => 'Efectivo', 'estado' => '1']);
    $person = Persona::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_cargo' => $cargo->id_cargo,
        'tipo_persona' => 'C',
        'nombre' => 'Cliente de caja',
        'direccion' => 'Calle 1',
        'tipo_dni' => 'C',
        'num_dni' => '1712345678',
        'telefono' => '0991234567',
        'estado' => '1',
    ]);

    $guide = Cabecera::query()->create([
        'id_sucursal' => $branchOverride?->id_sucursal ?? $branch->id_sucursal,
        'id_motivo_traslado' => $reason->id_motivo_traslado,
        'id_forma_pago' => $payment->id_formas_pago,
        'id_users' => $user->id,
        'id_persona' => $person->id_persona,
        'ciudad_origen' => $city->descripcion,
        'ciudad_destino' => 'Guayaquil',
        'nom_remitente' => $person->nombre,
        'dni_remitente' => $person->num_dni,
        'direccion_remitente' => $person->direccion,
        'fono_remitente' => $person->telefono,
        'nom_destinatario' => 'Destinatario de caja',
        'num_guia' => $guideNumber,
        'fecha_emision' => now(),
        'flete' => 2.46,
        'valor_guia' => 2.46,
        'estado' => '1',
    ]);
    $detail = $guide->detalles()->create([
        'cantidad' => 2,
        'descripcion' => 'Paquete de prueba',
        'v_unitario' => 1.23,
        'v_parcial' => 2.46,
    ]);

    return [$guide, $detail];
}

function assignCajaTestRole(User $user, string $roleName): void
{
    $role = Role::query()->firstOrCreate([
        'name' => $roleName,
        'guard_name' => 'web',
    ]);

    $user->assignRole($role);
}

function cajaTestPdfResponse(bool $setsPaper = true): Barryvdh\DomPDF\PDF
{
    $pdf = Mockery::mock(Barryvdh\DomPDF\PDF::class);

    if ($setsPaper) {
        $pdf->shouldReceive('setPaper')
            ->once()
            ->with('a4', 'portrait')
            ->andReturnSelf();
    }

    $pdf->shouldReceive('download')
        ->once()
        ->with(Mockery::type('string'))
        ->andReturn(response('PDF', 200, ['Content-Type' => 'application/pdf']));

    return $pdf;
}

it('requires caja permission instead of guide permission to open the caja module', function () {
    $guideViewer = User::factory()->create();
    $guideViewer->givePermissionTo(cajaTestPermission('guias.ver'));

    $this->actingAs($guideViewer)
        ->get(route('resources.caja.index'))
        ->assertForbidden();

    $cajaViewer = User::factory()->create();
    $cajaViewer->givePermissionTo(cajaTestPermission('cajas.ver'));

    $this->actingAs($cajaViewer)
        ->get(route('resources.caja.index'))
        ->assertOk()
        ->assertSee('Caja y Cierres');
});

it('requires authentication to access the caja module', function () {
    $this->get(route('resources.caja.index'))
        ->assertRedirect(route('login'));
});

it('requires caja closing permission to generate a personal cash report', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(cajaTestPermission('cajas.ver'));

    $this->actingAs($viewer)
        ->get(route('caja.reportes.usuario', [
            'fecha' => now('America/Guayaquil')->toDateString(),
        ]))
        ->assertForbidden();
});

it('generates the authenticated user cash report with caja closing permission', function () {
    $cashier = User::factory()->create();
    $cashier->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
    ]);
    [$guide] = createCajaTestGuide($cashier);
    $cashier->update(['id_sucursal' => $guide->id_sucursal]);

    $this->actingAs($cashier)
        ->get(route('caja.reportes.usuario', [
            'fecha' => now('America/Guayaquil')->toDateString(),
        ]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('rejects future dates when generating a personal cash report', function () {
    $cashier = User::factory()->create();
    $cashier->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
    ]);
    [$guide] = createCajaTestGuide($cashier);
    $cashier->update(['id_sucursal' => $guide->id_sucursal]);

    $this->actingAs($cashier)
        ->get(route('caja.reportes.usuario', [
            'fecha' => now('America/Guayaquil')->addDay()->toDateString(),
        ]))
        ->assertSessionHasErrors('fecha');
});

it('forbids generating another user cash report without caja management permission', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
    ]);
    $targetUser = User::factory()->create();

    $this->actingAs($viewer)
        ->get(route('caja.reportes.admin', [
            'usuario' => $targetUser->id,
            'fecha' => now('America/Guayaquil')->toDateString(),
        ]))
        ->assertForbidden();
});

it('shows administrators guides of every status from every agency without date limits', function (string $roleName) {
    $administrator = User::factory()->create();
    assignCajaTestRole($administrator, $roleName);
    $creator = User::factory()->create();

    [$olderGuide] = createCajaTestGuide($creator, 111111111);
    $olderGuide->update(['estatus_cobro' => 'Pendiente']);
    $olderGuide->created_at = now()->subYears(2);
    $olderGuide->save();

    [$otherAgencyGuide] = createCajaTestGuide(User::factory()->create(), 222222222);
    $otherAgencyGuide->update(['estatus_cobro' => 'Pendiente']);

    [$cancelledGuide] = createCajaTestGuide(
        $creator,
        333333333,
        Sucursal::query()->findOrFail($olderGuide->id_sucursal),
    );
    $cancelledGuide->update(['estatus_cobro' => 'Cancelado']);

    [$annulledGuide] = createCajaTestGuide($creator, 444444444, Sucursal::query()->findOrFail($olderGuide->id_sucursal));
    $annulledGuide->update(['estado' => '0', 'estatus_cobro' => 'Cancelado']);

    $this->actingAs($administrator);

    Livewire::test(CajaManager::class)
        ->assertSee('111111111')
        ->assertSee('222222222')
        ->assertSee('333333333')
        ->assertSee('444444444')
        ->assertSee('Anulada')
        ->assertDontSee('wire:click="solicitarPago('.$cancelledGuide->id_cabecera.')"')
        ->assertDontSee('wire:click="solicitarPago('.$annulledGuide->id_cabecera.')"');
})->with([
    'Administrador' => ['Administrador'],
    'Super Admin' => ['Super Admin'],
]);

it('shows secretaries guides of every status from every agency', function () {
    $secretary = User::factory()->create();
    assignCajaTestRole($secretary, 'Secretaria');
    $firstCreator = User::factory()->create();
    $secondCreator = User::factory()->create();

    [$agencyGuide] = createCajaTestGuide($firstCreator, 444444444);
    $agencyBranch = Sucursal::query()->findOrFail($agencyGuide->id_sucursal);
    $agencyGuide->update(['estatus_cobro' => 'Pendiente']);

    [$olderAgencyGuide] = createCajaTestGuide($secondCreator, 555555555, $agencyBranch);
    $olderAgencyGuide->update(['estatus_cobro' => 'Pendiente']);
    $olderAgencyGuide->created_at = now()->subYears(2);
    $olderAgencyGuide->save();

    [$cancelledAgencyGuide] = createCajaTestGuide($firstCreator, 666666666, $agencyBranch);
    $cancelledAgencyGuide->update(['estatus_cobro' => 'Cancelado']);

    [$annulledAgencyGuide] = createCajaTestGuide($secondCreator, 888888888, $agencyBranch);
    $annulledAgencyGuide->update(['estado' => '0', 'estatus_cobro' => 'Cancelado']);

    [$otherAgencyGuide] = createCajaTestGuide(User::factory()->create(), 777777777);
    $otherAgencyGuide->update(['estatus_cobro' => 'Pendiente']);

    $secretary->update(['id_sucursal' => $agencyBranch->id_sucursal]);
    $secretary->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
        cajaTestPermission('cajas.gestionar'),
    ]);
    $this->actingAs($secretary);

    Livewire::test(CajaManager::class)
        ->assertSee('444444444')
        ->assertSee('555555555')
        ->assertSee('666666666')
        ->assertSee('888888888')
        ->assertSee('777777777');
});

it('lets a secretary edit a guide and its details from another agency in caja', function () {
    $creator = User::factory()->create();
    [$guide, $detail] = createCajaTestGuide($creator, 889990011);
    $other = Sucursal::query()->create([
        'id_empresa' => Empresa::query()->value('id_empresa'), 'id_ciudad' => Ciudad::query()->value('id_ciudad'),
        'nombre' => 'Otra agencia', 'direccion' => 'Centro', 'telefono' => '022000000',
        'email' => 'otra-caja@example.test', 'estado' => '1',
    ]);
    $secretary = User::factory()->create(['id_sucursal' => $other->id_sucursal]);
    assignCajaTestRole($secretary, 'Secretaria');
    $secretary->givePermissionTo([cajaTestPermission('cajas.ver'), cajaTestPermission('cajas.gestionar')]);

    $this->actingAs($secretary);
    Livewire::test(CajaManager::class)
        ->assertSee('889990011')
        ->call('abrirEdicion', $guide->id_cabecera)
        ->assertSet('editingId', $guide->id_cabecera)
        ->assertSet('detalles.0.id_detalle', $detail->id_detalle)
        ->set('detalles.0.cantidad', 3)
        ->call('guardarEdicion')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    expect($detail->fresh()->cantidad)->toBe(3)
        ->and($guide->fresh()->id_sucursal)->toBe($guide->id_sucursal);
});

it('preserves the cancelling user when a secretary edits an already cancelled guide', function () {
    $creator = User::factory()->create();
    $cashier = User::factory()->create();
    $secretary = User::factory()->create();
    $secretary->givePermissionTo(cajaTestPermission('cajas.gestionar'));
    [$guide] = createCajaTestGuide($creator, 765432130);
    $guide->update(['id_users_update' => $cashier->id, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => '2026-02-02 10:00:00']);

    $this->actingAs($secretary);
    Livewire::test(CajaManager::class)
        ->call('abrirEdicion', $guide->id_cabecera)
        ->set('formData.nota', 'Cambio administrativo')
        ->call('guardarEdicion')
        ->assertHasNoErrors();

    expect($guide->fresh()->id_users_update)->toBe($cashier->id)
        ->and($guide->fresh()->fecha_cancelacion->format('Y-m-d H:i:s'))->toBe('2026-02-02 10:00:00');
});

it('does not allow a non-secretary assigned to another agency to edit a guide in caja', function () {
    [$guide] = createCajaTestGuide(User::factory()->create(), 889990012);
    $other = Sucursal::query()->create([
        'id_empresa' => Empresa::query()->value('id_empresa'), 'id_ciudad' => Ciudad::query()->value('id_ciudad'),
        'nombre' => 'Otra agencia', 'direccion' => 'Centro', 'telefono' => '022000000',
        'email' => 'otra-caja@example.test', 'estado' => '1',
    ]);
    $cashier = User::factory()->create(['id_sucursal' => $other->id_sucursal]);
    $cashier->givePermissionTo(cajaTestPermission('cajas.gestionar'));
    $this->actingAs($cashier);

    Livewire::test(CajaManager::class)
        ->call('abrirEdicion', $guide->id_cabecera)
        ->assertNotFound();
});

it('lets administrators find inactive users when creating and reviewing cash', function (string $roleName) {
    $administrator = User::factory()->create();
    assignCajaTestRole($administrator, $roleName);
    $administrator->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
        cajaTestPermission('cajas.gestionar'),
    ]);
    $inactiveUser = User::factory()->create(['estado' => '0']);

    $this->actingAs($administrator);

    Livewire::test(CajaManager::class)
        ->call('cambiarVista', 'crear')
        ->set('usuarioAdminSearch', $inactiveUser->name)
        ->assertViewHas('filteredUsers', fn ($users): bool => $users->contains('id', $inactiveUser->id))
        ->call('seleccionarUsuarioAdmin', $inactiveUser->id)
        ->assertSet('usuarioAdmin', (string) $inactiveUser->id)
        ->call('cambiarVista', 'revision')
        ->set('usuarioAdminSearch', $inactiveUser->name)
        ->assertViewHas('filteredUsers', fn ($users): bool => $users->contains('id', $inactiveUser->id))
        ->assertSee($inactiveUser->name);
})->with([
    'Administrador' => ['Administrador'],
    'Super Admin' => ['Super Admin'],
]);

it('generates the selected inactive user cash report for administrators', function () {
    $administrator = User::factory()->create();
    assignCajaTestRole($administrator, 'Administrador');
    $administrator->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
    ]);
    $inactiveUser = User::factory()->create(['estado' => '0']);
    [$guide] = createCajaTestGuide($inactiveUser, 123456789);
    $today = now('America/Guayaquil')->toDateString();
    $guide->update([
        'id_users_update' => $inactiveUser->id,
        'estatus_cobro' => 'Cancelado',
        'fecha_cancelacion' => now('America/Guayaquil'),
    ]);

    $pdf = cajaTestPdfResponse();
    Pdf::expects('loadView')
        ->with('caja.reportes.usuario', Mockery::on(function (array $data) use ($inactiveUser, $guide): bool {
            return $data['usuario']->is($inactiveUser)
                && array_map('intval', $data['guias']->pluck('id_cabecera')->all()) === [(int) $guide->id_cabecera]
                && (float) $data['total'] === (float) $guide->valor_guia;
        }))
        ->andReturn($pdf);

    $this->actingAs($administrator)
        ->get(route('caja.reportes.usuario', [
            'fecha' => $today,
            'usuario' => $inactiveUser->id,
        ]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('renders a daily cash PDF with the guide cancellation date', function () {
    $this->travelTo(now('America/Guayaquil')->setTime(12, 0));
    $administrator = User::factory()->create();
    assignCajaTestRole($administrator, 'Administrador');
    $administrator->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
    ]);
    $cashier = User::factory()->create();
    [$guide] = createCajaTestGuide($cashier, 123456788);
    $emissionDate = now('America/Guayaquil')->setTime(9, 15);
    $guide->update(['fecha_emision' => $emissionDate, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => $emissionDate->copy()->addHour(), 'id_users_update' => $cashier->id]);
    $date = $emissionDate->toDateString();
    $report = app(GuideReportService::class)->obtenerCierreDiarioUsuario($cashier->id, $date, $date);

    $this->view('caja.reportes.usuario', [
        'usuario' => $cashier,
        'fecha' => $date,
        'guias' => $report['guias'],
        'total' => $report['total_valor'],
    ])->assertSee('123456788')
        ->assertSee($emissionDate->copy()->addHour()->format('Y-m-d H:i:s'));

    $response = $this->actingAs($administrator)
        ->get(route('caja.reportes.usuario', ['fecha' => $date, 'usuario' => $cashier->id]));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload('CajaUsuario.pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('generates the managerial daily cash report', function () {
    $this->travelTo(now('America/Guayaquil')->setTime(12, 0));
    $user = User::factory()->create();
    $user->givePermissionTo(cajaTestPermission('reportes.ver'));
    [$guide] = createCajaTestGuide($user, 123456787);
    $guide->update(['estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => now(), 'id_users_update' => $user->id]);
    $date = now('America/Guayaquil')->toDateString();

    $response = $this->actingAs($user)->post(route('reports.generar'), [
        'tipo_reporte' => 'cierres_diarios',
        'formato' => 'pdf',
        'fecha_inicio' => $date,
        'fecha_final' => $date,
        'id_users' => $user->id,
    ]);

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('filters managerial cash reports by cancellation dates across a range', function () {
    $user = User::factory()->create();
    [$included] = createCajaTestGuide($user, 765432101);
    $included->update(['fecha_emision' => '2026-01-01 09:00:00', 'fecha_cancelacion' => '2026-02-02 00:00:00', 'estatus_cobro' => 'Cancelado', 'id_users_update' => $user->id]);
    $end = $included->replicate()->fill(['num_guia' => 765432102, 'fecha_cancelacion' => '2026-02-03 23:59:59']);
    $end->save();
    $before = $included->replicate()->fill(['num_guia' => 765432103, 'fecha_cancelacion' => '2026-02-01 23:59:59']);
    $before->save();
    $after = $included->replicate()->fill(['num_guia' => 765432104, 'fecha_cancelacion' => '2026-02-04 00:00:00']);
    $after->save();
    $pending = $included->replicate()->fill(['num_guia' => 765432105, 'estatus_cobro' => 'Pendiente']);
    $pending->save();
    $null = $included->replicate()->fill(['num_guia' => 765432106, 'fecha_cancelacion' => null]);
    $null->save();

    $report = app(GuideReportService::class)->obtenerDatos('cierres_diarios', [
        'id_users' => $user->id, 'fecha_inicio' => '2026-02-02', 'fecha_final' => '2026-02-03',
    ]);

    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$included->id_cabecera, $end->id_cabecera])
        ->and($report['guias']->first()->fecha_cancelacion)->toBe('2026-02-02 00:00:00')
        ->and((float) $report['total_valor'])->toBe(4.92);
});

it('supports legacy emitted cash reports with the same filtered total and no detail inflation', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    [$included, $detail] = createCajaTestGuide($user, 765432200);
    $included->update(['fecha_emision' => '2026-02-02 00:00:00', 'estatus_cobro' => 'Pendiente', 'fecha_cancelacion' => null, 'id_users_update' => $other->id, 'valor_guia' => 10]);
    $included->detalles()->create(['cantidad' => 3, 'descripcion' => 'Otra línea', 'v_unitario' => 1, 'v_parcial' => 3]);
    $end = $included->replicate()->fill(['num_guia' => 765432201, 'fecha_emision' => '2026-02-03 23:59:59', 'valor_guia' => 20]);
    $end->save();
    $wrongUser = $included->replicate()->fill(['num_guia' => 765432202, 'id_users' => $other->id, 'id_users_update' => $user->id]);
    $wrongUser->save();
    $deleted = $included->replicate()->fill(['num_guia' => 765432203]);
    $deleted->save();
    $deleted->delete();
    $inactive = $included->replicate()->fill(['num_guia' => 765432204, 'estado' => '0']);
    $inactive->save();
    $outside = $included->replicate()->fill(['num_guia' => 765432205, 'fecha_emision' => '2026-02-04 00:00:00']);
    $outside->save();
    $payment = FormasPago::query()->create(['descripcion' => 'AL COBRO', 'estado' => '1']);
    $wrongPayment = $included->replicate()->fill(['num_guia' => 765432206, 'id_forma_pago' => $payment->id_formas_pago]);
    $wrongPayment->save();

    $report = app(GuideReportService::class)->obtenerDatos('cierres_diarios', [
        'id_users' => $user->id, 'fecha_inicio' => '2026-02-02', 'fecha_final' => '2026-02-03',
        'criterio' => 'emitidas', 'ciudad_origen' => 'Quito', 'id_sucursal' => $included->id_sucursal,
    ]);

    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())->toBe([$included->id_cabecera, $end->id_cabecera])
        ->and((float) $report['total_valor'])->toBe(30.0)
        ->and((float) $report['sumaXciudad'])->toBe(30.0)
        ->and($report['guiasXciudad']->count())->toBe(2)
        ->and((int) $report['guias']->first()->cantidad)->toBe(5)
        ->and((int) $detail->cantidad)->toBe(2);

    $current = app(GuideReportService::class)->obtenerCierreDiarioUsuario($user->id, '2026-02-02', '2026-02-03');
    expect($current['guias'])->toHaveCount(0);
});

it('uses CierresDiarios.pdf for managerial closure and exposes the legacy criterion', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(cajaTestPermission('reportes.ver'));
    [$guide] = createCajaTestGuide($user, 765432210);
    $guide->update(['fecha_emision' => '2026-02-02 12:00:00', 'estatus_cobro' => 'Pendiente', 'fecha_cancelacion' => null]);
    $this->actingAs($user);

    $component = Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'cierres_diarios')
        ->set('ciudad_origen', 'Quito')
        ->set('fecha_inicio', '2026-02-02')
        ->set('fecha_final', '2026-02-02');
    $pdf = Mockery::mock(Barryvdh\DomPDF\PDF::class);
    $pdf->shouldReceive('setPaper')->with('a4', 'landscape')->andReturnSelf();
    $pdf->shouldReceive('download')->with('CierresDiarios.pdf')->andReturn(response('PDF', 200, ['Content-Type' => 'application/pdf']));
    Pdf::expects('loadView')
        ->with('reportes.varios.pdf.cierreDiarios', Mockery::on(fn (array $data): bool => $data['filtros']['criterio'] === 'emitidas'
            && $data['guiasXciudad']->count() === 1 && (float) $data['sumaXciudad'] === 2.46))
        ->andReturn($pdf);

    $component->call('generar', 'pdf')->assertHasNoErrors()->assertFileDownloaded();
});

it('uses the cancellation date in the managerial cash export', function () {
    $user = User::factory()->create();
    [$guide] = createCajaTestGuide($user, 765432110);
    $guide->update(['fecha_emision' => '2026-01-01 09:00:00', 'fecha_cancelacion' => '2026-02-02 10:00:00', 'estatus_cobro' => 'Cancelado', 'id_users_update' => $user->id]);
    $report = app(GuideReportService::class)->obtenerCierreDiarioUsuario($user->id, '2026-02-02', '2026-02-02');
    $export = new ReporteGeneralExport($report['guias'], 'Cierre', ['tipo_reporte' => 'cierres_diarios']);

    expect($export->headings()[1])->toBe('Fecha Cancelación')
        ->and($export->map($report['guias']->first())[1])->toBe('02/02/2026');
});

it('includes guides cancelled by the selected user across branches and payment methods but excludes their own uncollected guides', function () {
    $creator = User::factory()->create();
    $cashier = User::factory()->create();
    $other = User::factory()->create();
    [$included] = createCajaTestGuide($creator, 765432120);
    $included->update(['id_users_update' => $cashier->id, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => '2026-02-02 10:00:00']);
    $otherPayment = FormasPago::query()->create(['descripcion' => 'AL COBRO', 'estado' => '1']);
    $crossBranch = Sucursal::query()->create([
        'id_empresa' => Empresa::query()->value('id_empresa'), 'id_ciudad' => Ciudad::query()->value('id_ciudad'),
        'nombre' => 'Otra agencia', 'direccion' => 'Centro', 'telefono' => '022000000',
        'email' => 'cross@example.test', 'estado' => '1',
    ]);
    [$alsoIncluded] = createCajaTestGuide($other, 765432121, $crossBranch);
    $alsoIncluded->update(['id_forma_pago' => $otherPayment->id_formas_pago, 'id_users_update' => $cashier->id, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => '2026-02-02 11:00:00']);
    [$excluded] = createCajaTestGuide($cashier, 765432122);
    $excluded->update(['id_users_update' => $other->id, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => '2026-02-02 12:00:00']);
    [$pending] = createCajaTestGuide($cashier, 765432123);
    $pending->update(['id_users_update' => $cashier->id, 'estatus_cobro' => 'Pendiente', 'fecha_cancelacion' => '2026-02-02 12:00:00']);

    $report = app(GuideReportService::class)->obtenerCierreDiarioUsuario($cashier->id, '2026-02-02', '2026-02-02');
    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$included->id_cabecera, $alsoIncluded->id_cabecera])
        ->and((float) $report['total_valor'])->toBe(4.92);
});

it('prevents non-administrators from selecting another user for a cash report', function () {
    $cashier = User::factory()->create();
    $cashier->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
    ]);
    [$guide] = createCajaTestGuide($cashier, 123456790);
    $cashier->update(['id_sucursal' => $guide->id_sucursal]);
    $otherUser = User::factory()->create();

    $this->actingAs($cashier)
        ->get(route('caja.reportes.usuario', [
            'fecha' => now('America/Guayaquil')->toDateString(),
            'usuario' => $otherUser->id,
        ]))
        ->assertForbidden();
});

it('does not show guides to non-administrators without an assigned agency', function () {
    $cashier = User::factory()->create();
    $cashier->givePermissionTo(cajaTestPermission('cajas.ver'));
    [$guide] = createCajaTestGuide(User::factory()->create(), 888888888);
    $guide->update(['estatus_cobro' => 'Pendiente']);

    $this->actingAs($cashier);

    Livewire::test(CajaManager::class)
        ->assertDontSee('888888888');
});

it('lets a branch-restricted cashier pay a pending guide from another branch', function () {
    [$guide] = createCajaTestGuide(User::factory()->create(), 889990001);
    [$otherGuide] = createCajaTestGuide(User::factory()->create(), 889990002, Sucursal::query()->create([
        'id_empresa' => Empresa::query()->value('id_empresa'),
        'id_ciudad' => Ciudad::query()->value('id_ciudad'),
        'nombre' => 'Otra agencia',
        'direccion' => 'Calle 2',
        'telefono' => '022000001',
        'email' => 'otra@example.test',
        'estado' => '1',
    ]));
    $otherBranch = $otherGuide;
    $cashier = User::factory()->create(['id_sucursal' => $otherBranch->id_sucursal]);
    $cashier->givePermissionTo(cajaTestPermission('cajas.cerrar'));
    assignCajaTestRole($cashier, 'Secretaria');
    $guide->update(['estatus_cobro' => 'Pendiente']);

    $this->actingAs($cashier);

    Livewire::test(CajaManager::class)
        ->call('solicitarPago', $guide->id_cabecera)
        ->call('confirmarPagoGuia');

    $guide = Cabecera::query()->withoutGlobalScopes()->findOrFail($guide->id_cabecera);

    expect($guide->estatus_cobro)->toBe('Cancelado')
        ->and($guide->id_users_update)->toBe($cashier->id)
        ->and($guide->fecha_cancelacion)->not->toBeNull()
        ->and($guide->id_sucursal)->not->toBe($otherBranch->id_sucursal);
});

it('formats destination as city and branch, falling back to the city alone', function () {
    [$guide] = createCajaTestGuide(User::factory()->create(), 889990003);

    expect($guide->destino_formateado)->toBe('Guayaquil');

    $guide->update(['id_sucursal_destino' => $guide->id_sucursal, 'ciudad_destino' => 'Quito']);
    expect($guide->fresh('sucursalDestino.ciudad')->destino_formateado)->toBe('Quito - Agencia de caja');

    $user = User::factory()->create();
    $this->actingAs($user);
    $row = app(GuideReportService::class)->obtenerDatos('todas', [
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
    ])['guias']->firstWhere('id_cabecera', $guide->id_cabecera);

    expect($row?->destino_completo)->toBe('Quito - Agencia de caja');
});

it('does not register payment again for a cancelled guide', function () {
    $cashier = User::factory()->create();
    $cashier->givePermissionTo(cajaTestPermission('cajas.cerrar'));
    [$guide] = createCajaTestGuide($cashier, 889999999);
    $previousUpdater = User::factory()->create();
    $guide->update([
        'estatus_cobro' => 'Cancelado',
        'fecha_cancelacion' => now('America/Guayaquil')->subDay(),
        'id_users_update' => $previousUpdater->id,
    ]);

    $this->actingAs($cashier);

    Livewire::test(CajaManager::class)
        ->call('solicitarPago', $guide->id_cabecera)
        ->call('confirmarPagoGuia')
        ->assertSet('confirmingPayId', null);

    $guide->refresh();

    expect($guide->estatus_cobro)->toBe('Cancelado')
        ->and($guide->id_users_update)->toBe($previousUpdater->id);
});

it('lists guides of every status newest first with ten guides per page', function () {
    $cashier = User::factory()->create();
    [$newestGuide] = createCajaTestGuide($cashier, 900000001);
    $branchId = $newestGuide->id_sucursal;
    $cashier->update(['id_sucursal' => $branchId]);

    $newestGuide->estatus_cobro = 'Pendiente';
    $newestGuide->created_at = now();
    $newestGuide->save();

    for ($offset = 1; $offset <= 10; $offset++) {
        $guide = $newestGuide->replicate();
        $guide->num_guia = 900000001 + $offset;
        $guide->created_at = now()->subDays($offset);
        $guide->save();
    }

    $this->actingAs($cashier);

    Livewire::test(CajaManager::class)
        ->assertViewHas('guias', function ($guias): bool {
            return $guias->perPage() === 10
                && $guias->getCollection()
                    ->pluck('num_guia')
                    ->map(fn ($number): int => (int) $number)
                    ->all() === range(900000001, 900000010);
        })
        ->assertDontSee('900000011');
});

it('denies cash reports to non-administrators without an assigned agency', function () {
    $secretary = User::factory()->create();
    $secretary->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.cerrar'),
        cajaTestPermission('cajas.gestionar'),
    ]);

    $this->actingAs($secretary)
        ->get(route('caja.reportes.usuario', [
            'fecha' => now('America/Guayaquil')->toDateString(),
        ]))
        ->assertForbidden();

    $this->get(route('caja.reportes.admin', [
        'usuario' => User::factory()->create()->id,
        'fecha' => now('America/Guayaquil')->toDateString(),
    ]))
        ->assertForbidden();
});

it('generates the gerencial cash close for the logged-in user who cancelled the guide', function () {
    $this->travelTo(now('America/Guayaquil')->setTime(12, 0));
    $cashier = User::factory()->create();
    $cashier->givePermissionTo(cajaTestPermission('reportes.ver'));
    $anotherUser = User::factory()->create();
    $today = now('America/Guayaquil')->toDateString();

    [$paidGuide] = createCajaTestGuide($cashier, 234567890);
    $paidGuide->id_users_update = $cashier->id;
    $paidGuide->estatus_cobro = 'Cancelado';
    $paidGuide->fecha_cancelacion = now('America/Guayaquil')->setTime(10, 0);
    $paidGuide->fecha_emision = now('America/Guayaquil')->subDay();
    $paidGuide->updated_at = now('America/Guayaquil')->subDay();
    $paidGuide->save();

    [$otherUserGuide] = createCajaTestGuide($anotherUser, 345678901);
    $otherUserGuide->update([
        'id_users_update' => $cashier->id,
        'estatus_cobro' => 'Cancelado',
        'fecha_cancelacion' => now('America/Guayaquil')->setTime(10, 0),
    ]);

    $pdf = cajaTestPdfResponse(false);
    Pdf::expects('loadView')
        ->with('reports.pdf.cierre_usuario', Mockery::on(function (array $data) use ($cashier, $paidGuide, $otherUserGuide, $today): bool {
            return $data['usuario']->is($cashier)
                && $data['fecha'] === $today
                && array_map('intval', $data['guias']->pluck('id_cabecera')->all()) === [(int) $paidGuide->id_cabecera, (int) $otherUserGuide->id_cabecera]
                && (float) $data['total'] === (float) $paidGuide->valor_guia + (float) $otherUserGuide->valor_guia;
        }))
        ->andReturn($pdf);

    $this->actingAs($cashier)
        ->get(route('reports.cierre.usuario'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('uses the cancelling user for both managerial cash options and allows secretaries across branches', function () {
    $cashier = User::factory()->create();
    $cashier->givePermissionTo(cajaTestPermission('reportes.ver'));
    assignCajaTestRole($cashier, 'Secretaria');
    $other = User::factory()->create();
    [$included] = createCajaTestGuide($other, 765432140);
    $branch = Sucursal::query()->create([
        'id_empresa' => Empresa::query()->value('id_empresa'), 'id_ciudad' => Ciudad::query()->value('id_ciudad'),
        'nombre' => 'Otra agencia', 'direccion' => 'Centro', 'telefono' => '022000000',
        'email' => 'reports-cash@example.test', 'estado' => '1',
    ]);
    $cashier->update(['id_sucursal' => $branch->id_sucursal]);
    $included->update(['id_users_update' => $cashier->id, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => now('America/Guayaquil')]);
    [$excluded] = createCajaTestGuide($cashier, 765432141);
    $excluded->update(['id_users_update' => $other->id, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => now('America/Guayaquil')]);
    $this->actingAs($cashier);

    $component = Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'cierres_diarios')
        ->assertSet('id_users', (string) $cashier->id);

    $pdf = cajaTestPdfResponse(false);
    Pdf::expects('loadView')
        ->with('reports.pdf.cierre_usuario', Mockery::on(fn (array $data): bool => $data['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all() === [$included->id_cabecera]))
        ->andReturn($pdf);
    $this->get(route('reports.cierre.usuario'))->assertOk();

    $pdf = Mockery::mock(Barryvdh\DomPDF\PDF::class);
    $pdf->shouldReceive('setPaper')->with('a4', 'landscape')->andReturnSelf();
    $pdf->shouldReceive('download')->andReturn(response('PDF', 200, ['Content-Type' => 'application/pdf']));
    Pdf::expects('loadView')
        ->with('reportes.varios.pdf.cierreDiarios', Mockery::on(fn (array $data): bool => $data['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all() === [$included->id_cabecera]))
        ->andReturn($pdf);
    $component->call('generar', 'pdf')->assertHasNoErrors()->assertFileDownloaded();
});

it('uses the same cancellation-date and cancelling user in the service, preview and both PDFs', function () {
    $this->travelTo(now('America/Guayaquil')->setTime(12, 0));
    $today = now('America/Guayaquil')->toDateString();
    $cashier = User::factory()->create();
    $other = User::factory()->create();
    $cashier->givePermissionTo([cajaTestPermission('cajas.ver'), cajaTestPermission('cajas.cerrar'), cajaTestPermission('reportes.ver')]);
    [$included] = createCajaTestGuide($other, 123450001);
    $cashier->update(['id_sucursal' => $included->id_sucursal]);
    $included->update(['id_users_update' => $cashier->id, 'estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => now(), 'fecha_emision' => now()->subDay()]);

    foreach ([
        ['num_guia' => 123450002, 'id_users' => $cashier->id, 'id_users_update' => $other->id],
        ['num_guia' => 123450003, 'estado' => '0'],
        ['num_guia' => 123450004, 'fecha_cancelacion' => now()->subDay()],
    ] as $values) {
        $excluded = $included->replicate();
        $excluded->fill($values)->save();
    }
    $otherPayment = FormasPago::query()->create(['descripcion' => 'AL COBRO', 'estado' => '1']);
    $excludedPayment = $included->replicate();
    $excludedPayment->fill(['num_guia' => 123450005, 'id_forma_pago' => $otherPayment->id_formas_pago, 'id_users_update' => $other->id])->save();
    $pending = $included->replicate();
    $pending->fill(['num_guia' => 123450006, 'estatus_cobro' => 'Pendiente'])->save();
    $withoutCancellation = $included->replicate();
    $withoutCancellation->fill(['num_guia' => 123450007, 'fecha_cancelacion' => null])->save();
    $withoutCancellationOrUpdater = $included->replicate();
    $withoutCancellationOrUpdater->fill(['num_guia' => 123450008, 'fecha_cancelacion' => null, 'id_users_update' => null, 'id_users' => $cashier->id])->save();
    $withoutUpdater = $included->replicate();
    $withoutUpdater->fill(['num_guia' => 123450009, 'id_users_update' => null, 'id_users' => $cashier->id])->save();

    $matches = fn ($guides) => $guides->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all() === [$included->id_cabecera];
    $service = app(GuideReportService::class);
    $direct = $service->obtenerCierreDiarioUsuario($cashier->id, $today, $today);
    $report = $service->obtenerDatos('cierres_diarios', ['id_users' => $cashier->id, 'fecha_inicio' => $today, 'fecha_final' => $today, 'criterio' => 'canceladas']);
    expect($matches($direct['guias']))->toBeTrue()
        ->and($matches($report['guias']))->toBeTrue()
        ->and((float) $direct['total_valor'])->toBe(2.46)
        ->and((int) $direct['total_bultos'])->toBe(2);

    $this->actingAs($cashier);
    Livewire::test(CajaManager::class)
        ->call('cambiarVista', 'crear')
        ->assertViewHas('guiasCajaDia', $matches)
        ->assertViewHas('totalCajaDia', fn ($total) => (float) $total === 2.46);

    Pdf::expects('loadView')
        ->with('caja.reportes.usuario', Mockery::on(fn ($data) => $data['guias']->contains('id_cabecera', $included->id_cabecera) && (float) $data['total'] === (float) $data['guias']->sum('valor_guia')))
        ->andReturn(cajaTestPdfResponse());
    $this->get(route('caja.reportes.usuario', ['fecha' => $today]))->assertOk();

    Pdf::expects('loadView')
        ->with('reports.pdf.cierre_usuario', Mockery::on(fn ($data) => $matches($data['guias']) && (float) $data['total'] === 2.46))
        ->andReturn(cajaTestPdfResponse(false));
    $this->get(route('reports.cierre.usuario'))->assertOk();
});

it('limits daily cash closures to the cashier branch', function () {
    $this->travelTo(now('America/Guayaquil')->setTime(12, 0));
    $today = now('America/Guayaquil')->toDateString();
    $cashier = User::factory()->create();

    [$included] = createCajaTestGuide($cashier, 123450011);
    [$excluded] = createCajaTestGuide($cashier, 123450012);
    foreach ([$included, $excluded] as $guide) {
        $guide->update(['estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => now(), 'id_users_update' => $cashier->id]);
    }

    $service = app(GuideReportService::class);
    $closing = $service->obtenerCierreDiarioUsuario(
        $cashier->id,
        $today,
        $today,
        (int) $included->id_sucursal,
    );

    expect($closing['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([(int) $included->id_cabecera])
        ->and((int) $closing['guias']->count())->toBe(1)
        ->and((float) $closing['total_valor'])->toBe((float) $included->valor_guia)
        ->and((int) $excluded->id_sucursal)->not->toBe((int) $included->id_sucursal);
});

it('shows the issuing agency in reports and a combined origin in grids, falling back to the city', function () {
    $this->travelTo(now('America/Guayaquil')->setTime(12, 0));
    $today = now('America/Guayaquil')->toDateString();
    $cashier = User::factory()->create();
    [$guide] = createCajaTestGuide($cashier, 123450021);
    $guide->update(['estatus_cobro' => 'Cancelado', 'fecha_cancelacion' => now(), 'id_users_update' => $cashier->id]);
    $guide->load('sucursal.ciudad');

    expect($guide->agencia_origen)->toBe('Agencia de caja')
        ->and($guide->origen_completo)->toBe('Quito - Agencia de caja');

    $closing = app(GuideReportService::class)->obtenerCierreDiarioUsuario($cashier->id, $today, $today);
    $row = $closing['guias']->first();

    expect($row->origen_reporte)->toBe('Agencia de caja')
        ->and($row->origen_completo)->toBe('Quito - Agencia de caja');

    $guide->sucursal->update(['nombre' => 'QUITO']);
    expect($guide->fresh('sucursal')->origen_completo)->toBe('Quito');

    Cabecera::query()->withoutGlobalScopes()->whereKey($guide->id_cabecera)->update(['id_sucursal' => null]);
    $historical = Cabecera::query()->withoutGlobalScopes()->findOrFail($guide->id_cabecera);
    $historicalRow = app(GuideReportService::class)->obtenerCierreDiarioUsuario($cashier->id, $today, $today)['guias']->first();

    expect($historical->agencia_origen)->toBe('Quito')
        ->and($historical->origen_completo)->toBe('Quito')
        ->and($historicalRow->origen_reporte)->toBe('Quito');
});

it('updates a guide and recalculates its detail and cash totals', function () {
    $user = User::factory()->create();
    $user->givePermissionTo([
        cajaTestPermission('cajas.ver'),
        cajaTestPermission('cajas.gestionar'),
    ]);
    [$guide, $detail] = createCajaTestGuide($user);

    $this->actingAs($user);

    Livewire::test(CajaManager::class)
        ->call('abrirEdicion', $guide->id_cabecera)
        ->set('detalles.0.cantidad', 3)
        ->set('detalles.0.v_unitario', '1.239')
        ->set('formData.recargo', '0.105')
        ->call('guardarEdicion')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    $guide->refresh();
    $detail->refresh();

    expect((float) $detail->v_unitario)->toBe(1.24)
        ->and((float) $detail->v_parcial)->toBe(3.72)
        ->and((float) $guide->flete)->toBe(3.72)
        ->and((float) $guide->recargo)->toBe(0.11)
        ->and((float) $guide->valor_guia)->toBe(3.83);
});

it('preselects and updates destination agencies in caja and exposes the same location in reports', function () {
    $user = User::factory()->create();
    assignCajaTestRole($user, 'Administrador');
    $user->givePermissionTo([cajaTestPermission('cajas.ver'), cajaTestPermission('cajas.gestionar'), cajaTestPermission('guias.ver')]);
    [$guide] = createCajaTestGuide($user, 889991001);
    $origin = Sucursal::query()->findOrFail($guide->id_sucursal);
    $cuenca = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $agency = $origin->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Agencia Cuenca']);
    $agency->save();
    $otherAgency = $origin->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Bodega Cuenca']);
    $otherAgency->save();
    $loja = Ciudad::query()->create(['descripcion' => 'Loja', 'estado' => '1']);
    $guide->update(['ciudad_destino' => 'Cuenca', 'id_sucursal_destino' => $agency->id_sucursal]);
    $this->actingAs($user);

    $component = Livewire::test(CajaManager::class)
        ->assertSee('Cuenca - Agencia Cuenca')
        ->call('abrirEdicion', $guide->id_cabecera)
        ->assertSet('formData.ciudad_destino', 'Cuenca')
        ->assertSet('formData.id_sucursal_destino', $agency->id_sucursal)
        ->assertSeeHtml('id="guide-destination-branch"')
        ->assertSee('Bodega Cuenca')
        ->set('formData.id_sucursal_destino', $otherAgency->id_sucursal)
        ->call('guardarEdicion')
        ->assertHasNoErrors()
        ->assertSee('Cuenca - Bodega Cuenca');

    $row = app(GuideReportService::class)->obtenerDatos('todas', [
        'fecha_inicio' => now()->toDateString(), 'fecha_final' => now()->toDateString(),
    ])['guias']->firstWhere('id_cabecera', $guide->id_cabecera);
    $export = new ReporteGeneralExport(collect([$row]));
    expect($row->destino_completo)->toBe('Cuenca - Bodega Cuenca')
        ->and($export->map($row)[3])->toBe('Cuenca - Bodega Cuenca')
        ->and($export->map($row)[2])->toBe('Quito - Agencia de caja');

    $report = app(GuideReportService::class)->obtenerDatos('todas', [
        'fecha_inicio' => now()->toDateString(), 'fecha_final' => now()->toDateString(),
    ]);
    $html = view('reports.pdf.plantilla_maestra', [
        'titulo' => 'Reporte', 'tipo' => 'todas',
        'filtros' => ['fecha_inicio' => now()->toDateString(), 'fecha_final' => now()->toDateString()],
        ...$report,
    ])->render();
    expect($html)->toContain('Quito - Agencia de caja', 'Cuenca - Bodega Cuenca');

    $this->get(route('resources.guias.pdf', $guide->id_cabecera))
        ->assertOk()->assertHeader('content-type', 'application/pdf')
        ->assertDownload('Guia-'.$guide->num_guia.'.pdf');

    $component->call('abrirEdicion', $guide->id_cabecera)
        ->set('formData.ciudad_destino', $loja->descripcion)
        ->assertSet('formData.id_sucursal_destino', '')
        ->assertDontSeeHtml('id="guide-destination-branch"')
        ->assertSee('No hay agencias disponibles')
        ->call('guardarEdicion')
        ->assertHasNoErrors()
        ->assertSee('Loja');

    expect($guide->fresh()->id_sucursal_destino)->toBeNull()
        ->and($guide->fresh()->destino_completo)->toBe('Loja');
});

it('validates caja agency ownership and only saves authorized secretary fields', function () {
    $creator = User::factory()->create();
    [$guide, $detail] = createCajaTestGuide($creator, 889991002);
    $origin = Sucursal::query()->findOrFail($guide->id_sucursal);
    $cuenca = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $agency = $origin->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Agencia Cuenca']);
    $agency->save();
    $secretary = User::factory()->create();
    assignCajaTestRole($secretary, 'Secretaria');
    $secretary->givePermissionTo(cajaTestPermission('cajas.gestionar'));
    $this->actingAs($secretary);

    $component = Livewire::test(CajaManager::class)
        ->call('abrirEdicion', $guide->id_cabecera)
        ->set('formData.ciudad_destino', 'Cuenca')
        ->set('formData.id_sucursal_destino', $origin->id_sucursal)
        ->call('guardarEdicion')
        ->assertHasErrors(['formData.id_sucursal_destino']);

    $component->set('formData.id_sucursal_destino', $agency->id_sucursal)
        ->set('formData.num_guia', '123')
        ->set('formData.ciudad_origen', 'CAMBIO NO AUTORIZADO')
        ->set('formData.nota', 'CAMBIO NO AUTORIZADO')
        ->set('formData.recargo', '99')
        ->set('detalles.0.cantidad', 3)
        ->set('detalles.0.v_unitario', 2)
        ->call('guardarEdicion')
        ->assertHasNoErrors();

    expect($guide->fresh()->ciudad_destino)->toBe('Cuenca')
        ->and($guide->fresh()->id_sucursal_destino)->toBe($agency->id_sucursal)
        ->and($guide->fresh()->num_guia)->toBe(889991002)
        ->and($guide->fresh()->ciudad_origen)->toBe('Quito')
        ->and($guide->fresh()->nota)->toBeNull()
        ->and((float) $guide->fresh()->recargo)->toBe(0.0)
        ->and((float) $guide->fresh()->valor_guia)->toBe(6.0)
        ->and((float) $detail->fresh()->v_parcial)->toBe(6.0);
});

it('shares the guide edit form in caja and protects recipient names from administrator tampering', function () {
    $user = User::factory()->create();
    assignCajaTestRole($user, 'Administrador');
    $user->givePermissionTo(cajaTestPermission('cajas.gestionar'));
    [$guide] = createCajaTestGuide($user, 889991004);
    $origin = Sucursal::query()->findOrFail($guide->id_sucursal);
    $cuenca = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $first = $origin->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Agencia Cuenca']);
    $first->save();
    $second = $origin->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Bodega Cuenca']);
    $second->save();
    $this->actingAs($user);

    $component = Livewire::test(CajaManager::class)
        ->call('abrirEdicion', $guide->id_cabecera)
        ->assertSeeHtml('wire:submit="save" novalidate data-guide-save-form')
        ->assertSee('1. INFORMACIÓN GENERAL DE LA GUÍA')
        ->assertSee('3. DESTINATARIO')
        ->assertSee('4. LÍNEAS DE DETALLE Y COSTOS')
        ->assertSee('El nombre del destinatario no se puede editar desde Caja.')
        ->set('formData.ciudad_destino', 'Cuenca')
        ->assertSet('formData.id_sucursal_destino', '')
        ->assertSee('Agencia de destino')
        ->set('formData.nom_destinatario', 'INTENTO DE CAMBIO')
        ->call('guardarEdicion')
        ->assertHasErrors(['formData.id_sucursal_destino'])
        ->assertSee('Revisa los siguientes campos antes de guardar')
        ->assertSeeHtml('role="alert" data-guide-save-errors');

    $component->set('formData.id_sucursal_destino', $second->id_sucursal)
        ->call('guardarEdicion')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    expect($guide->fresh()->nom_destinatario)->toBe('Destinatario de caja')
        ->and($guide->fresh()->id_sucursal_destino)->toBe($second->id_sucursal);

    Livewire::test(CabeceraManager::class)
        ->call('edit', $guide->id_cabecera)
        ->set('formData.nom_destinatario', 'Destinatario autorizado')
        ->call('save')
        ->assertHasNoErrors();

    expect($guide->fresh()->nom_destinatario)->toBe('DESTINATARIO AUTORIZADO');
});

it('saves an active guide in caja without validating or overwriting an unrelated cancellation date', function (string $role) {
    $user = User::factory()->create();
    assignCajaTestRole($user, $role);
    $user->givePermissionTo(cajaTestPermission('cajas.gestionar'));
    [$guide, $detail] = createCajaTestGuide($user, 889991005);
    $guide->update(['estatus_cobro' => 'Cancelado']);
    DB::table('cabecera')->where('id_cabecera', $guide->id_cabecera)->update(['fecha_cancelacion' => 'fecha-historica-invalida']);
    $this->actingAs($user);

    $component = Livewire::test(CajaManager::class)
        ->call('abrirEdicion', $guide->id_cabecera)
        ->assertSet('formData.fecha_cancelacion', null)
        ->set('formData.fecha_anulacion', 'tambien-invalida')
        ->set('formData.fecha_cancelacion', 'no-es-una-fecha')
        ->set('detalles.0.cantidad', 3)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    expect(DB::table('cabecera')->where('id_cabecera', $guide->id_cabecera)->value('fecha_cancelacion'))->toBe('fecha-historica-invalida')
        ->and($guide->fresh()->estado)->toBe('1')
        ->and((int) $detail->fresh()->cantidad)->toBe(3)
        ->and((float) $guide->fresh()->valor_guia)->toBe(3.69);
})->with(['Administrador', 'Secretaria']);

it('omits bank columns from caja updates for cash on delivery', function () {
    $user = User::factory()->create();
    assignCajaTestRole($user, 'Administrador');
    $user->givePermissionTo(cajaTestPermission('cajas.gestionar'));
    [$guide] = createCajaTestGuide($user, 573556);
    $cash = FormasPago::query()->create(['descripcion' => 'AL COBRO', 'estado' => '1']);
    $guide->update(['id_forma_pago' => $cash->id_formas_pago, 'estatus_cobro' => 'Cancelado', 'banco' => 'BANCO ANTERIOR', 'numero_comprobante' => 'ANTERIOR']);
    $this->actingAs($user);

    $component = Livewire::test(CajaManager::class)
        ->call('abrirEdicion', $guide->id_cabecera)
        ->assertDontSeeHtml('id="guide-bank"')
        ->set('formData.banco', 'NO DEBE ENVIARSE')
        ->set('formData.numero_comprobante', 'NO DEBE ENVIARSE');
    DB::enableQueryLog();
    $component->call('save')->assertHasNoErrors()->assertSet('editingId', null);
    $updates = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with(strtolower($query['query']), 'update "cabecera"') || str_starts_with(strtolower($query['query']), 'update `cabecera`'));
    DB::disableQueryLog();

    expect($updates)->toHaveCount(1)
        ->and($updates->first()['query'])->not->toContain('banco', 'numero_comprobante')
        ->and($guide->fresh()->banco)->toBe('BANCO ANTERIOR')
        ->and($guide->fresh()->numero_comprobante)->toBe('ANTERIOR')
        ->and($guide->fresh()->estatus_cobro)->toBe('Cancelado');
});

it('uses city alone when a guide has no branch name or a zero destination branch', function () {
    [$guide] = createCajaTestGuide(User::factory()->create(), 889991003);
    $guide->update(['ciudad_destino' => 'Cuenca', 'id_sucursal_destino' => $guide->id_sucursal]);
    $guide->sucursal->update(['nombre' => '   ']);
    $guide->refresh();

    expect($guide->origen_completo)->toBe('Quito')
        ->and($guide->destino_completo)->toBe('Cuenca');

    $driver = DB::connection()->getDriverName();
    DB::statement($driver === 'sqlite' ? 'PRAGMA defer_foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 0');
    try {
        DB::table('cabecera')->where('id_cabecera', $guide->id_cabecera)->update(['id_sucursal_destino' => 0]);
    } finally {
        DB::statement($driver === 'sqlite' ? 'PRAGMA defer_foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 1');
    }

    $row = app(GuideReportService::class)->obtenerDatos('todas', [
        'fecha_inicio' => now()->toDateString(), 'fecha_final' => now()->toDateString(),
    ])['guias']->firstWhere('id_cabecera', $guide->id_cabecera);
    expect($guide->fresh()->destino_completo)->toBe('Cuenca')
        ->and($row->origen_completo)->toBe('Quito')
        ->and($row->destino_completo)->toBe('Cuenca');
});

<?php

use App\Livewire\Resources\CajaManager;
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
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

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
function createCajaTestGuide(User $user): array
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
        'id_sucursal' => $branch->id_sucursal,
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
        'num_guia' => 987654321,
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
        ->set('editDetalles.0.cantidad', 3)
        ->set('editDetalles.0.v_unitario', '1.239')
        ->set('edit_recargo', '0.105')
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

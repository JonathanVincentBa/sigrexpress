<?php

use App\Livewire\Resources\CabeceraManager;
use App\Livewire\Resources\PersonaManager;
use App\Models\Cabecera;
use App\Models\Cargo;
use App\Models\Ciudad;
use App\Models\Empresa;
use App\Models\FormasPago;
use App\Models\MotivoTraslado;
use App\Models\Persona;
use App\Models\Sucursal;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * @return array{Sucursal, MotivoTraslado, FormasPago, Persona, Ciudad}
 */
function createCabeceraManagerPaymentReferences(string $paymentDescription, ?int $paymentId = null): array
{
    $company = Empresa::query()->create([
        'razon_social' => 'Empresa de prueba para pagos',
        'ruc' => '1790000000001',
        'direccion' => 'Av. Principal',
        'telefono' => '022000000',
        'email' => 'pagos@example.test',
        'representante' => 'Representante',
        'porcentaje_impuesto' => 15,
        'estado' => '1',
    ]);
    $cargo = Cargo::query()->create(['descripcion' => 'Cliente', 'estado' => '1']);
    $city = Ciudad::query()->create(['descripcion' => 'Quito', 'estado' => '1']);
    $branch = Sucursal::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_ciudad' => $city->id_ciudad,
        'nombre' => 'Agencia de prueba',
        'direccion' => 'Av. Principal',
        'telefono' => '022000000',
        'email' => 'agencia-pagos@example.test',
        'estado' => '1',
    ]);
    $reason = MotivoTraslado::query()->create(['descripcion' => 'Venta', 'estado' => '1']);
    $payment = new FormasPago([
        'descripcion' => $paymentDescription,
        'estado' => '1',
    ]);
    if ($paymentId !== null) {
        $payment->id_formas_pago = $paymentId;
    }
    $payment->save();
    $person = Persona::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_cargo' => $cargo->id_cargo,
        'tipo_persona' => 'C',
        'nombre' => 'Cliente de prueba',
        'direccion' => 'Calle 1',
        'tipo_dni' => 'C',
        'num_dni' => '1712345678',
        'telefono' => '0991234567',
        'estado' => '1',
    ]);

    return [$branch, $reason, $payment, $person, $city];
}

it('allows digitadores to choose any agency, see guides and create guides and remitentes without editing', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $other = $branch->replicate()->fill(['nombre' => 'Otra agencia']);
    $other->save();
    $user = User::factory()->create(['id_sucursal' => $branch->id_sucursal]);
    $user->assignRole(Role::findOrCreate('Digitador', 'web'));
    $user->givePermissionTo([Permission::findOrCreate('guias.ver', 'web'), Permission::findOrCreate('guias.crear', 'web'), Permission::findOrCreate('clientes.ver', 'web'), Permission::findOrCreate('clientes.gestionar', 'web')]);
    $this->actingAs($user);

    expect($user->isBranchRestricted())->toBeFalse()
        ->and($user->isDigitador())->toBeTrue();

    $component = Livewire::test(CabeceraManager::class)
        ->assertSee('Buscar por número, cliente o remitente...')
        ->call('create')
        ->assertSet('formData.id_sucursal', '')
        ->assertViewHas('sucursales', fn ($branches) => $branches->contains('id_sucursal', $branch->id_sucursal) && $branches->contains('id_sucursal', $other->id_sucursal))
        ->set('formData.id_sucursal', $other->id_sucursal)
        ->assertSet('formData.ciudad_origen', $city->descripcion)
        ->set('formData.num_guia', '1234567890')
        ->set('formData.id_motivo_traslado', $reason->id_motivo_traslado)
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.ciudad_destino', $city->descripcion)
        ->set('formData.id_sucursal_destino', $other->id_sucursal)
        ->set('formData.nom_destinatario', 'Destinatario')
        ->set('detalles.0.cantidad', 1)
        ->set('detalles.0.descripcion', 'Paquete')
        ->set('detalles.0.v_unitario', 10)
        ->call('openQuickCustomerModal', 'Cliente nuevo')
        ->set('quickCustomer.num_dni', '1711111111')
        ->set('quickCustomer.direccion', 'Centro')
        ->set('quickCustomer.telefono', '0991111111')
        ->call('saveQuickCustomer')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors();

    $guide = Cabecera::query()->sole();
    expect($guide->id_sucursal)->toBe($other->id_sucursal)
        ->and($guide->id_users)->toBe($user->id)
        ->and($guide->persona->nombre)->toBe('CLIENTE NUEVO');

    $anotherCreator = User::factory()->create();
    $anotherGuide = $guide->replicate()->fill(['num_guia' => 1234567891, 'id_users' => $anotherCreator->id, 'id_sucursal' => $branch->id_sucursal]);
    $anotherGuide->save();
    Livewire::test(CabeceraManager::class)
        ->assertSee('1234567890')
        ->assertSee('1234567891')
        ->set('search', '1234567891')
        ->assertSee('1234567891')
        ->assertDontSee('1234567890');

    Livewire::test(CabeceraManager::class)->call('edit', $guide->id_cabecera)->assertForbidden();
    Livewire::test(CabeceraManager::class)
        ->assertSee('1234567890')
        ->assertSee('wire:click="view('.$guide->id_cabecera.')"', false)
        ->assertDontSee('wire:click="edit('.$guide->id_cabecera.')"', false)
        ->assertDontSee('wire:click="prepareDelete('.$guide->id_cabecera.')"', false)
        ->call('view', $guide->id_cabecera)
        ->assertSet('isViewing', true)
        ->assertSet('selectedId', $guide->id_cabecera)
        ->assertSee('Cerrar');
    Livewire::test(CabeceraManager::class)->call('prepareDelete', $guide->id_cabecera)->assertForbidden();

    $this->get(route('resources.detalle.index'))->assertForbidden();
    $this->get(route('resources.guia-estado.index'))->assertForbidden();
    $this->get(route('reports.index'))->assertForbidden();
});

it('only lets secretaries change destination and detail quantities and prices', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $creator = User::factory()->create();
    $secretary = User::factory()->create();
    $secretary->assignRole(Role::findOrCreate('Secretaria', 'web'));
    $otherCity = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $destination = $branch->replicate()->fill(['nombre' => 'Agencia Cuenca', 'id_ciudad' => $otherCity->id_ciudad]);
    $destination->save();
    $guide = Cabecera::query()->create([
        'id_sucursal' => $branch->id_sucursal, 'id_motivo_traslado' => $reason->id_motivo_traslado,
        'id_forma_pago' => $payment->id_formas_pago, 'id_users' => $creator->id, 'id_persona' => $person->id_persona,
        'ciudad_origen' => $city->descripcion, 'ciudad_destino' => $city->descripcion,
        'nom_remitente' => $person->nombre, 'dni_remitente' => $person->num_dni,
        'direccion_remitente' => $person->direccion, 'fono_remitente' => $person->telefono,
        'nom_destinatario' => 'Destinatario', 'num_guia' => 1234567890, 'fecha_emision' => now(),
        'flete' => 10, 'valor_guia' => 12, 'recargo' => 2, 'estado' => '1',
    ]);
    $detail = $guide->detalles()->create(['cantidad' => 1, 'descripcion' => 'Paquete', 'v_unitario' => 10, 'v_parcial' => 10]);
    $this->actingAs($secretary);

    Livewire::test(CabeceraManager::class)
        ->call('edit', $guide->id_cabecera)
        ->set('formData.nom_destinatario', 'No permitido')
        ->set('formData.estado', '0')
        ->set('formData.recargo', 100)
        ->set('formData.ciudad_destino', 'Cuenca')
        ->set('formData.id_sucursal_destino', $destination->id_sucursal)
        ->set('detalles.0.cantidad', 2)
        ->set('detalles.0.v_unitario', 7.25)
        ->call('save')
        ->assertHasNoErrors();

    expect($guide->fresh()->nom_destinatario)->toBe('Destinatario')
        ->and($guide->fresh()->estado)->toBe('1')
        ->and((float) $guide->fresh()->recargo)->toBe(2.0)
        ->and($guide->fresh()->ciudad_destino)->toBe('Cuenca')
        ->and($guide->fresh()->id_sucursal_destino)->toBe($destination->id_sucursal)
        ->and((float) $guide->fresh()->flete)->toBe(14.5)
        ->and((float) $guide->fresh()->valor_guia)->toBe(16.5)
        ->and((float) $detail->fresh()->v_parcial)->toBe(14.5);

    Livewire::test(CabeceraManager::class)->call('edit', $guide->id_cabecera)
        ->set('detalles.0.descripcion', 'No permitido')
        ->call('save')->assertForbidden();
});

it('restricts digitadores to creating clients in the persona directory', function () {
    [$branch, , , $person] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('Digitador', 'web'));
    $employee = $person->replicate()->fill(['nombre' => 'Empleado privado', 'num_dni' => '1711111111', 'tipo_persona' => 'E']);
    $employee->save();
    $this->actingAs($user);

    $component = Livewire::test(PersonaManager::class)
        ->assertSee($person->nombre)
        ->assertDontSee($employee->nombre)
        ->assertDontSee('wire:click="edit(', false)
        ->call('create')
        ->set('formData.id_empresa', $branch->id_empresa)
        ->set('formData.id_cargo', $person->id_cargo)
        ->set('formData.nombre', 'Nuevo cliente')
        ->set('formData.tipo_persona', 'C')
        ->set('formData.num_dni', '1722222222')
        ->set('formData.direccion', 'Centro')
        ->set('formData.telefono', '0992222222')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('persona', ['num_dni' => '1722222222', 'tipo_persona' => 'C']);
    Livewire::test(PersonaManager::class)->call('edit', $person->id_persona)->assertForbidden();
    Livewire::test(PersonaManager::class)->call('prepareDelete', $person->id_persona)->assertForbidden();
});

it('opens the guide and client routes for digitador role aliases without direct permissions', function (string $roleName) {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate($roleName, 'web'));
    $this->actingAs($user);

    $this->get(route('resources.cabecera.index'))->assertOk()->assertSee('+ Nueva guía');
    $this->get(route('resources.persona.index'))->assertOk();
    $this->get(route('resources.guias.clientes.buscar', ['term' => 'ab']))->assertOk();
    $this->get(route('reports.index'))->assertForbidden();
    Livewire::test(CabeceraManager::class)->call('create')->assertSet('showModal', true);
})->with(['Digitador', 'Diguitador']);

it('sets the guide payment status from the selected payment method', function (string $paymentDescription, string $expectedStatus) {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences($paymentDescription);

    $this->actingAs($user);

    Livewire::test(CabeceraManager::class)
        ->call('create')
        ->set('formData.num_guia', '1234567890')
        ->set('formData.id_sucursal', $branch->id_sucursal)
        ->set('formData.id_motivo_traslado', $reason->id_motivo_traslado)
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.id_persona', $person->id_persona)
        ->set('formData.ciudad_origen', $city->descripcion)
        ->set('formData.ciudad_destino', $city->descripcion)
        ->set('formData.nom_remitente', $person->nombre)
        ->set('formData.dni_remitente', $person->num_dni)
        ->set('formData.direccion_remitente', $person->direccion)
        ->set('formData.fono_remitente', $person->telefono)
        ->set('formData.nom_destinatario', 'Destinatario de prueba')
        ->set('formData.estatus_cobro', '')
        ->set('formData.banco', $paymentDescription === 'TRANSFERENCIA PENDIENTE' ? 'BANCO PICHINCHA' : '')
        ->set('formData.numero_comprobante', $paymentDescription === 'TRANSFERENCIA PENDIENTE' ? '12345' : '')
        ->set('detalles.0.cantidad', 1)
        ->set('detalles.0.descripcion', 'Paquete de prueba')
        ->set('detalles.0.v_unitario', '10.00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $guide = Cabecera::query()->sole();

    expect($guide->estatus_cobro)->toBe($expectedStatus);
})->with([
    'configured paid cash payment is immediately cancelled' => ['PAGADO/EFECTIVO', 'Cancelado'],
    'cash payment is immediately cancelled' => ['PAGO EFECTIVO', 'Cancelado'],
    'legacy cash payment is immediately cancelled' => ['Efectivo', 'Cancelado'],
    'other payment methods remain pending' => ['AL COBRO', 'Pendiente'],
    'pending transfers remain pending' => ['TRANSFERENCIA PENDIENTE', 'Pendiente'],
]);

it('sets the cancellation date to the creation timestamp only for the specified payment methods', function (int $paymentId, string $description, bool $isPaidOnCreation) {
    $this->travelTo(now()->setDate(2026, 2, 14)->setTime(12, 34, 56));
    $user = User::factory()->create();
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences($description, $paymentId);
    $this->actingAs($user);

    $component = Livewire::test(CabeceraManager::class)
        ->call('create')
        ->set('formData.num_guia', '1234567890')
        ->set('formData.id_sucursal', $branch->id_sucursal)
        ->set('formData.id_motivo_traslado', $reason->id_motivo_traslado)
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.id_persona', $person->id_persona)
        ->set('formData.ciudad_destino', $city->descripcion)
        ->set('formData.nom_remitente', $person->nombre)
        ->set('formData.dni_remitente', $person->num_dni)
        ->set('formData.direccion_remitente', $person->direccion)
        ->set('formData.fono_remitente', $person->telefono)
        ->set('formData.nom_destinatario', 'Destinatario de prueba')
        ->set('formData.banco', 'Banco de prueba')
        ->set('formData.numero_comprobante', '12345')
        ->set('formData.fecha_cancelacion', '2020-01-01T10:20')
        ->set('detalles.0.cantidad', 1)
        ->set('detalles.0.descripcion', 'Paquete de prueba')
        ->set('detalles.0.v_unitario', '10.00')
        ->call('save')
        ->assertHasNoErrors();

    $guide = Cabecera::query()->sole();
    expect($guide->getRawOriginal('created_at'))->toBe('2026-02-14 12:34:56')
        ->and($guide->getRawOriginal('fecha_cancelacion'))
        ->toBe($isPaidOnCreation ? '2026-02-14 12:34:56' : null);

    if ($isPaidOnCreation) {
        $component->call('edit', $guide->id_cabecera)
            ->set('formData.fecha_cancelacion', '2020-01-01T10:20')
            ->call('save')
            ->assertHasNoErrors();

        expect($guide->fresh()->getRawOriginal('fecha_cancelacion'))->toBe('2026-02-14 12:34:56');
    }
})->with([
    'cash' => [1, 'EFECTIVO', true],
    'transfer' => [4, 'TRANSFERENCIA', true],
    'other payment' => [2, 'AL COBRO', false],
]);

it('renders each guide form section and its primary fields only once', function () {
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(CabeceraManager::class)->call('create');
    $html = $component->html();

    foreach ([
        '1. INFORMACIÓN GENERAL DE LA GUÍA',
        '2. CLIENTE / REMITENTE',
        '3. DESTINATARIO',
        '4. LÍNEAS DE DETALLE Y COSTOS',
        '5. REFERENCIAS Y NOTAS ADICIONALES',
    ] as $heading) {
        expect(substr_count($html, $heading))->toBe(1);
    }

    expect(substr_count($html, 'id="guide-number"'))->toBe(1)
        ->and(substr_count($html, 'id="guide-transport-number"'))->toBe(1)
        ->and(substr_count($html, 'id="guide-client-search"'))->toBe(1);
});

it('offers destination agencies only after their city is selected', function () {
    [$branch, , , , $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $otherCity = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $cityWithoutBranches = Ciudad::query()->create(['descripcion' => 'Loja', 'estado' => '1']);
    $otherBranch = $branch->replicate();
    $otherBranch->fill(['nombre' => 'Cuenca', 'id_ciudad' => $otherCity->id_ciudad])->save();
    $this->actingAs(User::factory()->create());

    Livewire::test(CabeceraManager::class)
        ->call('create')
        ->assertViewHas('sucursalesDestino', fn ($branches) => $branches->isEmpty())
        ->assertDontSeeHtml('id="guide-destination-branch"')
        ->set('formData.id_sucursal', $branch->id_sucursal)
        ->assertSet('formData.ciudad_origen', $city->descripcion)
        ->set('formData.ciudad_destino', $otherCity->descripcion)
        ->assertSeeHtml('id="guide-destination-branch"')
        ->assertViewHas('sucursalesDestino', fn ($branches) => $branches->contains('id_sucursal', $otherBranch->id_sucursal) && ! $branches->contains('id_sucursal', $branch->id_sucursal))
        ->set('formData.id_sucursal_destino', $otherBranch->id_sucursal)
        ->assertSet('formData.ciudad_destino', $otherCity->descripcion)
        ->set('formData.ciudad_destino', $city->descripcion)
        ->assertSet('formData.id_sucursal_destino', (string) $branch->id_sucursal)
        ->assertViewHas('sucursalesDestino', fn ($branches) => $branches->contains('id_sucursal', $branch->id_sucursal) && ! $branches->contains('id_sucursal', $otherBranch->id_sucursal))
        ->set('formData.id_sucursal_destino', $branch->id_sucursal)
        ->set('formData.ciudad_destino', $cityWithoutBranches->descripcion)
        ->assertSet('formData.id_sucursal_destino', '')
        ->assertViewHas('sucursalesDestino', fn ($branches) => $branches->isEmpty())
        ->assertDontSeeHtml('id="guide-destination-branch"')
        ->assertSee('No hay agencias disponibles para esta ciudad.')
        ->set('formData.ciudad_destino', '')
        ->assertDontSeeHtml('id="guide-destination-branch"');
});

it('saves matching agencies, allows destinations without agencies and rejects mismatches', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $cityWithoutBranches = Ciudad::query()->create(['descripcion' => 'Loja', 'estado' => '1']);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(CabeceraManager::class)
        ->call('create')
        ->set('formData.num_guia', '1234567890')
        ->set('formData.id_sucursal', $branch->id_sucursal)
        ->set('formData.id_motivo_traslado', $reason->id_motivo_traslado)
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.id_persona', $person->id_persona)
        ->set('formData.ciudad_destino', $cityWithoutBranches->descripcion)
        ->set('formData.nom_remitente', $person->nombre)
        ->set('formData.dni_remitente', $person->num_dni)
        ->set('formData.direccion_remitente', $person->direccion)
        ->set('formData.fono_remitente', $person->telefono)
        ->set('formData.nom_destinatario', 'Destinatario de prueba')
        ->set('detalles.0.cantidad', 1)
        ->set('detalles.0.descripcion', 'Paquete de prueba')
        ->set('detalles.0.v_unitario', '10.00')
        ->set('formData.id_sucursal_destino', $branch->id_sucursal)
        ->call('save')
        ->assertHasErrors(['formData.id_sucursal_destino'])
        ->assertSet('formData.ciudad_destino', $cityWithoutBranches->descripcion);

    $component->set('formData.ciudad_destino', $city->descripcion)
        ->set('formData.id_sucursal_destino', $branch->id_sucursal)
        ->call('save')
        ->assertHasNoErrors();

    $guide = Cabecera::query()->sole();
    expect($guide->ciudad_destino)->toBe('QUITO')
        ->and($guide->id_sucursal_destino)->toBe($branch->id_sucursal);

    $component->call('edit', $guide->id_cabecera)
        ->set('formData.ciudad_destino', $cityWithoutBranches->descripcion)
        ->assertSet('formData.id_sucursal_destino', '')
        ->call('save')
        ->assertHasNoErrors();

    $guide->refresh();
    expect($guide->ciudad_destino)->toBe('LOJA')
        ->and($guide->id_sucursal_destino)->toBeNull();
});

it('requires an active destination agency when available and auto selects the only active agency', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $cuenca = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $inactive = $branch->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Inactiva', 'estado' => '0']);
    $inactive->save();
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(CabeceraManager::class)
        ->call('create')
        ->set('formData.num_guia', '1234567890')
        ->set('formData.id_sucursal', $branch->id_sucursal)
        ->set('formData.id_motivo_traslado', $reason->id_motivo_traslado)
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.id_persona', $person->id_persona)
        ->set('formData.nom_remitente', $person->nombre)
        ->set('formData.dni_remitente', $person->num_dni)
        ->set('formData.direccion_remitente', $person->direccion)
        ->set('formData.fono_remitente', $person->telefono)
        ->set('formData.nom_destinatario', 'Destinatario')
        ->set('detalles.0.cantidad', 1)
        ->set('detalles.0.descripcion', 'Paquete')
        ->set('detalles.0.v_unitario', 10)
        ->set('formData.ciudad_destino', $cuenca->descripcion)
        ->assertDontSeeHtml('id="guide-destination-branch"')
        ->assertSet('formData.id_sucursal_destino', '');

    $active = $branch->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Activa', 'estado' => '1']);
    $active->save();
    $component->set('formData.ciudad_destino', $city->descripcion)
        ->set('formData.ciudad_destino', $cuenca->descripcion)
        ->assertSet('formData.id_sucursal_destino', (string) $active->id_sucursal)
        ->assertSeeHtml('required')
        ->set('formData.id_sucursal_destino', '')
        ->call('save')
        ->assertHasErrors(['formData.id_sucursal_destino'])
        ->assertSee('Selecciona una agencia de destino; esta ciudad tiene agencias activas.')
        ->set('formData.id_sucursal_destino', $inactive->id_sucursal)
        ->call('save')
        ->assertHasErrors(['formData.id_sucursal_destino'])
        ->set('formData.id_sucursal_destino', $active->id_sucursal)
        ->call('save')
        ->assertHasNoErrors();

    expect(Cabecera::query()->sole()->id_sucursal_destino)->toBe($active->id_sucursal);
});

it('submits the edit form through Livewire and shows validation without native browser blocking', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $user = User::factory()->create();
    $this->actingAs($user);
    $guide = Cabecera::query()->create([
        'id_sucursal' => $branch->id_sucursal, 'id_motivo_traslado' => $reason->id_motivo_traslado,
        'id_forma_pago' => $payment->id_formas_pago, 'id_users' => $user->id, 'id_persona' => $person->id_persona,
        'ciudad_origen' => $city->descripcion, 'ciudad_destino' => $city->descripcion,
        'nom_remitente' => $person->nombre, 'dni_remitente' => $person->num_dni,
        'direccion_remitente' => $person->direccion, 'fono_remitente' => $person->telefono,
        'nom_destinatario' => 'Destinatario', 'num_guia' => 1234567890, 'fecha_emision' => now(),
        'flete' => 10, 'valor_guia' => 10, 'estado' => '1',
    ]);
    $guide->detalles()->create(['cantidad' => 1, 'descripcion' => 'Paquete', 'v_unitario' => 10, 'v_parcial' => 10]);

    $component = Livewire::test(CabeceraManager::class)
        ->call('edit', $guide->id_cabecera)
        ->assertSeeHtml('wire:submit="save" novalidate data-guide-save-form')
        ->assertSeeHtml('aria-required="true"')
        ->assertSeeHtml('wire:target="save"')
        ->set('formData.id_sucursal_destino', '')
        ->call('save')
        ->assertHasErrors(['formData.id_sucursal_destino'])
        ->assertSee('Revisa los siguientes campos antes de guardar')
        ->assertSee('Selecciona una agencia de destino')
        ->assertSeeHtml('role="alert" data-guide-save-errors');

    $component->set('formData.id_sucursal_destino', $branch->id_sucursal)
        ->set('detalles.0.v_unitario', '12.345')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    expect((float) $guide->fresh()->valor_guia)->toBe(12.35);
});

it('edits historical guides without requiring a missing origin branch or person to be invented', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $user = User::factory()->create();
    $this->actingAs($user);
    $guide = Cabecera::query()->create([
        'id_sucursal' => $branch->id_sucursal, 'id_motivo_traslado' => $reason->id_motivo_traslado,
        'id_forma_pago' => $payment->id_formas_pago, 'id_users' => $user->id, 'id_persona' => $person->id_persona,
        'ciudad_origen' => $city->descripcion, 'ciudad_destino' => 'Loja',
        'nom_remitente' => $person->nombre, 'dni_remitente' => $person->num_dni,
        'direccion_remitente' => $person->direccion, 'fono_remitente' => $person->telefono,
        'nom_destinatario' => 'Destinatario', 'num_guia' => 1234567890, 'fecha_emision' => now(),
        'flete' => 10, 'valor_guia' => 10, 'estado' => '1',
    ]);
    $guide->detalles()->create(['cantidad' => 1, 'descripcion' => 'Paquete', 'v_unitario' => 10, 'v_parcial' => 10]);
    $guide->update(['id_sucursal' => null, 'id_persona' => null]);

    Livewire::test(CabeceraManager::class)
        ->call('edit', $guide->id_cabecera)
        ->set('formData.nota', 'Nota histórica')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    expect($guide->fresh()->id_sucursal)->toBeNull()
        ->and($guide->fresh()->id_persona)->toBeNull()
        ->and($guide->fresh()->ciudad_origen)->toBe('QUITO')
        ->and($guide->fresh()->nota)->toBe('NOTA HISTÓRICA');
});

it('prevents a secretary from changing the assigned origin branch', function () {
    [$branch, , , , $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $otherBranch = $branch->replicate();
    $otherBranch->fill(['nombre' => 'Otra agencia'])->save();
    $secretary = User::factory()->create(['id_sucursal' => $branch->id_sucursal]);
    $secretary->assignRole(Role::findOrCreate('Secretaria', 'web'));
    $this->actingAs($secretary);

    Livewire::test(CabeceraManager::class)
        ->call('create')
        ->assertSet('formData.id_sucursal', (string) $branch->id_sucursal)
        ->assertSet('formData.ciudad_origen', $city->descripcion)
        ->set('formData.id_sucursal', $otherBranch->id_sucursal)
        ->call('save')
        ->assertForbidden();
});

it('lets a secretary edit guide details from another agency without moving the origin', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('EFECTIVO');
    $other = $branch->replicate()->fill(['nombre' => 'Otra agencia']);
    $other->save();
    $creator = User::factory()->create();
    $secretary = User::factory()->create(['id_sucursal' => $other->id_sucursal]);
    $secretary->assignRole(Role::findOrCreate('Secretaria', 'web'));
    $secretary->givePermissionTo(Permission::findOrCreate('guias.editar', 'web'));
    $guide = Cabecera::query()->create([
        'id_sucursal' => $branch->id_sucursal, 'id_motivo_traslado' => $reason->id_motivo_traslado,
        'id_forma_pago' => $payment->id_formas_pago, 'id_users' => $creator->id, 'id_persona' => $person->id_persona,
        'ciudad_origen' => $city->descripcion, 'ciudad_destino' => $city->descripcion,
        'nom_remitente' => $person->nombre, 'dni_remitente' => $person->num_dni,
        'direccion_remitente' => $person->direccion, 'fono_remitente' => $person->telefono,
        'nom_destinatario' => 'Destinatario', 'num_guia' => 1234567890, 'fecha_emision' => now(),
        'flete' => 10, 'valor_guia' => 10, 'estado' => '1',
    ]);
    $detail = $guide->detalles()->create(['cantidad' => 1, 'descripcion' => 'Paquete', 'v_unitario' => 10, 'v_parcial' => 10]);

    $this->actingAs($secretary);
    Livewire::test(CabeceraManager::class)
        ->assertSee('1234567890')
        ->call('edit', $guide->id_cabecera)
        ->assertSet('isViewing', false)
        ->assertSet('formData.id_sucursal', $branch->id_sucursal)
        ->assertSet('detalles.0.id_detalle', $detail->id_detalle)
        ->set('formData.id_sucursal_destino', $branch->id_sucursal)
        ->set('detalles.0.cantidad', 2)
        ->set('detalles.0.v_unitario', 12)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    expect($detail->fresh()->descripcion)->toBe('Paquete')
        ->and((int) $detail->fresh()->cantidad)->toBe(2)
        ->and((float) $detail->fresh()->v_parcial)->toBe(24.0)
        ->and($guide->fresh()->id_sucursal)->toBe($branch->id_sucursal);
});

it('requires and saves bank details for transfers and omits them for other payment methods', function () {
    [$branch, $reason, $payment, $person, $city] = createCabeceraManagerPaymentReferences('TRANSFERENCIA');
    $pending = FormasPago::query()->create(['descripcion' => 'TRANSFERENCIA PENDIENTE', 'estado' => '1']);
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(CabeceraManager::class)
        ->call('create')
        ->set('formData.num_guia', '1234567890')
        ->set('formData.id_sucursal', $branch->id_sucursal)
        ->set('formData.id_motivo_traslado', $reason->id_motivo_traslado)
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.id_persona', $person->id_persona)
        ->set('formData.ciudad_destino', $city->descripcion)
        ->set('formData.nom_remitente', $person->nombre)
        ->set('formData.dni_remitente', $person->num_dni)
        ->set('formData.direccion_remitente', $person->direccion)
        ->set('formData.fono_remitente', $person->telefono)
        ->set('formData.nom_destinatario', 'Destinatario')
        ->set('detalles.0.cantidad', 1)
        ->set('detalles.0.descripcion', 'Paquete')
        ->set('detalles.0.v_unitario', '10')
        ->call('save')
        ->assertHasErrors(['formData.banco', 'formData.numero_comprobante'])
        ->set('formData.banco', 'BANCO PICHINCHA')
        ->set('formData.numero_comprobante', '12345')
        ->set('formData.id_forma_pago', $pending->id_formas_pago)
        ->assertSet('formData.banco', '')
        ->assertSet('formData.numero_comprobante', '')
        ->assertSeeHtml('id="guide-bank"')
        ->call('save')
        ->assertHasErrors(['formData.banco', 'formData.numero_comprobante'])
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.banco', 'BANCO PICHINCHA')
        ->set('formData.numero_comprobante', '12345')
        ->call('save')
        ->assertHasNoErrors();

    $guide = Cabecera::query()->sole();
    expect($guide->estatus_cobro)->toBe('Cancelado')
        ->and($guide->banco)->toBe('BANCO PICHINCHA')
        ->and($guide->numero_comprobante)->toBe('12345');

    $component->call('edit', $guide->id_cabecera)
        ->set('formData.banco', '')
        ->call('save')
        ->assertHasErrors(['formData.banco'])
        ->assertSet('formData.ciudad_destino', $city->descripcion)
        ->set('formData.id_forma_pago', $pending->id_formas_pago)
        ->set('formData.fecha_cancelacion', now()->format('Y-m-d\TH:i'))
        ->set('formData.banco', 'BANCO GUAYAQUIL')
        ->set('formData.numero_comprobante', '67890')
        ->call('save')
        ->assertHasNoErrors();

    $guide->refresh();
    expect($guide->estatus_cobro)->toBe('Pendiente')
        ->and($guide->fecha_cancelacion)->toBeNull()
        ->and($guide->banco)->toBe('BANCO GUAYAQUIL')
        ->and($guide->numero_comprobante)->toBe('67890');

    $cash = FormasPago::query()->create(['descripcion' => 'AL COBRO', 'estado' => '1']);
    $component->call('edit', $guide->id_cabecera)
        ->set('formData.id_forma_pago', $cash->id_formas_pago)
        ->assertDontSeeHtml('id="guide-bank"')
        ->call('save')
        ->assertHasNoErrors();

    expect($guide->fresh()->banco)->toBe('BANCO GUAYAQUIL')
        ->and($guide->fresh()->numero_comprobante)->toBe('67890');
});

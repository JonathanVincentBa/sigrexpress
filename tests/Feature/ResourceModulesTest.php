<?php

use App\Livewire\DashboardManager;
use App\Livewire\Resources\CabeceraManager;
use App\Livewire\Resources\CiudadManager;
use App\Livewire\Resources\DetalleManager;
use App\Livewire\Resources\EmpresaManager;
use App\Livewire\Resources\GuiaEstadoManager;
use App\Livewire\Resources\ManifiestoManager;
use App\Livewire\Resources\ReportesManager;
use App\Livewire\Resources\SucursalManager;
use App\Livewire\Resources\UserManager;
use App\Models\Cabecera;
use App\Models\Cargo;
use App\Models\Ciudad;
use App\Models\Empresa;
use App\Models\FormasPago;
use App\Models\Manifiesto;
use App\Models\MotivoTraslado;
use App\Models\Persona;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\GuideReportService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\NormalizeLegacyBranchCitySeeder;
use Database\Seeders\OperationalDemoSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function createGuideReferences(): array
{
    $company = Empresa::query()->create([
        'razon_social' => 'Transportes Test S.A.',
        'ruc' => '1790000000001',
        'direccion' => 'Av. Principal',
        'telefono' => '022000000',
        'email' => 'test@transportes.example',
        'representante' => 'Representante Test',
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
        'email' => 'sucursal@transportes.example',
        'estado' => '1',
    ]);
    $reason = MotivoTraslado::query()->create(['descripcion' => 'Venta', 'estado' => '1']);
    $payment = FormasPago::query()->create(['descripcion' => 'Efectivo', 'estado' => '1']);
    $person = Persona::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_cargo' => $cargo->id_cargo,
        'tipo_persona' => 'C',
        'nombre' => 'Cliente de Prueba',
        'direccion' => 'Calle 1',
        'tipo_dni' => 'C',
        'num_dni' => '1712345678',
        'telefono' => '0991234567',
        'estado' => '1',
    ]);

    return [$branch, $reason, $payment, $city, $company, $cargo, $person];
}

function createGuideRecord(
    User $user,
    Sucursal $branch,
    MotivoTraslado $reason,
    FormasPago $payment,
    Ciudad $city,
    Persona $person,
    array $attributes = [],
): Cabecera {
    return Cabecera::query()->create(array_replace([
        'id_sucursal' => $branch->id_sucursal,
        'id_motivo_traslado' => $reason->id_motivo_traslado,
        'id_forma_pago' => $payment->id_formas_pago,
        'id_users' => $user->id,
        'id_persona' => $person->id_persona,
        'ciudad_origen' => $city->descripcion,
        'ciudad_destino' => $city->descripcion,
        'nom_remitente' => $person->nombre,
        'dni_remitente' => $person->num_dni,
        'direccion_remitente' => $person->direccion,
        'fono_remitente' => $person->telefono,
        'nom_destinatario' => 'Destinatario de Prueba',
        'num_guia' => 987654321,
        'num_guia_trans' => 987654321,
        'fecha_emision' => now(),
        'flete' => 1,
        'valor_guia' => 1,
    ], $attributes));
}

it('requires authentication for every resource module', function () {
    foreach ([
        'resources.empresa.index',
        'resources.sucursal.index',
        'resources.ciudad.index',
        'resources.cargo.index',
        'resources.motivo-traslado.index',
        'resources.formas-pago.index',
        'resources.persona.index',
        'resources.users.index',
        'resources.roles.index',
        'resources.cabecera.index',
        'resources.detalle.index',
        'resources.vehiculo.index',
        'resources.guia-estado.index',
        'resources.manifiesto.index',
        'resources.guias.clientes.buscar',
        'reports.index',
        'reports.clientes.buscar',
        'reports.export.pdf',
        'reports.export.excel',
    ] as $routeName) {
        $this->get(route($routeName))->assertRedirect(route('login'));
    }
});

it('renders every authenticated resource module', function () {
    $this->actingAs(User::factory()->create());

    foreach ([
        'resources.empresa.index',
        'resources.sucursal.index',
        'resources.ciudad.index',
        'resources.cargo.index',
        'resources.motivo-traslado.index',
        'resources.formas-pago.index',
        'resources.persona.index',
        'resources.users.index',
        'resources.roles.index',
        'resources.cabecera.index',
        'resources.detalle.index',
    ] as $routeName) {
        $this->get(route($routeName))->assertOk();
    }
});

it('renders the controller-based report page with the Select2 customer search endpoint', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    $this->actingAs($user);

    $this->get(route('reports.controller'))
        ->assertOk()
        ->assertSee('data-placeholder="Cliente"', false)
        ->assertSee('data-ajax-url="'.route('reports.clientes.buscar').'"', false);
});

it('shows validation messages in Spanish', function () {
    $validator = Validator::make([], ['nombre' => ['required']]);

    expect($validator->errors()->first('nombre'))->toBe('El campo nombre es obligatorio.');
});

it('creates a catalog record through its resource modal', function () {
    $this->actingAs(User::factory()->create());

    $component = Livewire::test(CiudadManager::class)
        ->call('create')
        ->assertSet('showModal', true)
        ->set('formData.descripcion', 'Cuenca')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $this->assertDatabaseHas('ciudad', ['descripcion' => 'CUENCA', 'estado' => '1']);
    $city = Ciudad::query()->where('descripcion', 'CUENCA')->firstOrFail();

    $component
        ->call('view', $city->id_ciudad)
        ->assertSet('showModal', true)
        ->assertSet('isViewing', true)
        ->call('edit', $city->id_ciudad)
        ->assertSet('isViewing', false)
        ->set('formData.descripcion', 'Cuenca Actualizada')
        ->call('save')
        ->assertHasNoErrors()
        ->call('prepareDelete', $city->id_ciudad)
        ->assertSet('showDeleteModal', true)
        ->call('confirmDelete')
        ->assertSet('showDeleteModal', false);

    $this->assertSoftDeleted('ciudad', ['id_ciudad' => $city->id_ciudad]);
});

it('normalizes legacy branch labels and preserves their branch data', function () {
    [$branch, , , $city, $company] = createGuideReferences();
    $branch->update(['nombre' => 'Agencia QUITO SUR']);

    $legacyQuitoAlias = Ciudad::query()->create(['descripcion' => 'QUITO SUR', 'estado' => '1']);
    $branch->update(['id_ciudad' => $legacyQuitoAlias->id_ciudad]);

    $versalles = Ciudad::query()->create(['descripcion' => 'Versalles', 'estado' => '1']);
    Ciudad::query()->create(['descripcion' => 'BODEGA VERSALLES', 'estado' => '1']);

    $firstManta = Ciudad::query()->create(['descripcion' => 'manta', 'estado' => '1']);
    $duplicateManta = Ciudad::query()->create(['descripcion' => 'MANTA', 'estado' => '1']);
    $branchForDuplicate = Sucursal::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_ciudad' => $duplicateManta->id_ciudad,
        'nombre' => 'Agencia Manta',
        'direccion' => 'Dirección que debe conservarse',
        'telefono' => '0991234567',
        'email' => 'manta@example.test',
        'estado' => '1',
    ]);
    $cuenca = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $branchWithDefaultName = Sucursal::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_ciudad' => $cuenca->id_ciudad,
        'nombre' => 'Sucursal',
        'direccion' => 'Av. Cuenca',
        'telefono' => '072000000',
        'email' => 'cuenca@example.test',
        'estado' => '1',
    ]);

    $seeder = app(NormalizeLegacyBranchCitySeeder::class);
    $seeder->run();
    $branchCountAfterFirstRun = Sucursal::query()->count();
    $seeder->run();

    $branch->refresh();
    $branchForDuplicate->refresh();
    $branchWithDefaultName->refresh();

    expect($branch->nombre)->toBe('Agencia Quito Sur')
        ->and($branch->id_ciudad)->toBe($city->id_ciudad)
        ->and($branch->direccion)->toBe('Av. Principal')
        ->and($branchForDuplicate->id_ciudad)->toBe($firstManta->id_ciudad)
        ->and($branchForDuplicate->direccion)->toBe('Dirección que debe conservarse')
        ->and(Sucursal::query()->count())->toBe($branchCountAfterFirstRun);
    expect($branchWithDefaultName->nombre)->toBe('Agencia Cuenca');

    $this->assertDatabaseMissing('ciudad', ['descripcion' => 'QUITO SUR']);
    $this->assertDatabaseMissing('ciudad', ['id_ciudad' => $duplicateManta->id_ciudad]);
    $this->assertDatabaseHas('sucursal', [
        'id_empresa' => $company->id_empresa,
        'id_ciudad' => $city->id_ciudad,
        'nombre' => 'Bodega Versalles',
        'direccion' => '',
        'telefono' => '',
        'email' => '',
    ]);
});

it('creates a branch using its name and normalized city table', function () {
    $this->actingAs(User::factory()->create());
    [, , , $city, $company] = createGuideReferences();

    Livewire::test(SucursalManager::class)
        ->call('create')
        ->set('formData.nombre', 'Agencia Quito Norte')
        ->set('formData.id_empresa', $company->id_empresa)
        ->set('formData.id_ciudad', $city->id_ciudad)
        ->set('formData.direccion', 'Av. Norte')
        ->set('formData.telefono', '022000000')
        ->set('formData.email', 'norte@example.test')
        ->set('formData.estado', '1')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $this->assertDatabaseHas('sucursal', [
        'nombre' => 'AGENCIA QUITO NORTE',
        'id_empresa' => $company->id_empresa,
        'id_ciudad' => $city->id_ciudad,
    ]);
});

it('does not assign a missing legacy branch to an arbitrary company', function () {
    foreach (['Empresa Uno', 'Empresa Dos'] as $name) {
        Empresa::query()->create([
            'razon_social' => $name,
            'ruc' => $name === 'Empresa Uno' ? '1790000000001' : '1790000000002',
            'direccion' => 'Av. Principal',
            'telefono' => '022000000',
            'email' => 'empresa@example.test',
            'representante' => 'Representante',
            'porcentaje_impuesto' => 15,
            'estado' => '1',
        ]);
    }

    Ciudad::query()->create(['descripcion' => 'BODEGA VERSALLES', 'estado' => '1']);

    expect(fn () => app(NormalizeLegacyBranchCitySeeder::class)->run())
        ->toThrow(RuntimeException::class);

    $this->assertDatabaseHas('ciudad', ['descripcion' => 'BODEGA VERSALLES']);
    $this->assertDatabaseMissing('ciudad', ['descripcion' => 'Versalles']);
    $this->assertDatabaseCount('sucursal', 0);
});

it('creates a user and assigns its selected role', function () {
    $this->actingAs(User::factory()->create());
    $role = Role::query()->create(['name' => 'Operador', 'guard_name' => 'web']);

    Livewire::test(UserManager::class)
        ->call('create')
        ->set('name', '  Usuario Operador  ')
        ->set('email', ' Operador@Example.Test ')
        ->set('password', 'password-segura')
        ->set('password_confirmation', 'password-segura')
        ->set('roles', [$role->id])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $user = User::query()->where('email', 'operador@example.test')->firstOrFail();

    expect(Hash::check('password-segura', $user->password))->toBeTrue();
    expect($user->hasRole($role))->toBeTrue()
        ->and($user->name)->toBe('USUARIO OPERADOR')
        ->and($user->email)->toBe('operador@example.test');
});

it('searches and selects a linked person when creating a user', function () {
    $this->actingAs(User::factory()->create());
    [, , , , , , $person] = createGuideReferences();

    Livewire::test(UserManager::class)
        ->call('create')
        ->assertDontSee('Cliente de Prueba')
        ->set('personaSearch', 'Cliente de')
        ->assertSee('Cliente de Prueba')
        ->call('selectPersona', $person->id_persona)
        ->assertSet('id_persona', (string) $person->id_persona)
        ->set('name', 'Usuario con Persona')
        ->set('email', 'persona@example.test')
        ->set('password', 'password-segura')
        ->set('password_confirmation', 'password-segura')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('users', [
        'email' => 'persona@example.test',
        'id_persona' => $person->id_persona,
    ]);
});

it('searches and selects a guide without loading the complete guide list', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $guide = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'nom_destinatario' => 'Destinatario para detalle',
    ]);

    $cabeceraQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$cabeceraQueries): void {
        if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'cabecera')) {
            $cabeceraQueries++;
        }
    });

    $component = Livewire::test(DetalleManager::class)
        ->call('create')
        ->assertDontSee('987654321')
        ->assertSet('showModal', true);

    expect($cabeceraQueries)->toBe(0);

    $component
        ->set('guideSearch', '987654321')
        ->assertSee('Destinatario para detalle');

    expect($cabeceraQueries)->toBe(1);

    $component
        ->call('selectGuide', $guide->id_cabecera)
        ->assertSet('id_cabecera', (string) $guide->id_cabecera)
        ->set('descripcion', 'Caja de prueba')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $this->assertDatabaseHas('detalle', [
        'id_cabecera' => $guide->id_cabecera,
        'descripcion' => 'CAJA DE PRUEBA',
    ]);
});

it('aggregates dashboard guide metrics without separate full-table sums per month', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 987654322,
        'num_guia_trans' => 987654322,
        'valor_guia' => 15.25,
        'estatus_cobro' => 'Pendiente',
    ]);

    $cabeceraQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$cabeceraQueries): void {
        if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'cabecera')) {
            $cabeceraQueries++;
        }
    });

    $component = Livewire::test(DashboardManager::class);

    expect($cabeceraQueries)->toBe(2);
    expect($component->viewData('metrics'))->toMatchArray([
        'guias' => 1,
        'ingresos' => 15.25,
        'pendiente' => 15.25,
    ]);
    expect($component->viewData('monthly')[5])->toMatchArray([
        'count' => 1,
        'revenue' => 15.25,
    ]);
    expect((float) $component->viewData('branchCosts')->sole()->total)->toBe(15.25)
        ->and((float) $component->viewData('historicalBranchValues')->sole()->total)->toBe(15.25);
});

it('selects a report customer through the AJAX selector', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    createGuideRecord($user, $branch, $reason, $payment, $city, $person);
    $this->actingAs($user);

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'cliente_xfacturar')
        ->assertSee('data-placeholder="Cliente"', false)
        ->assertSee('data-ajax-url="'.route('reports.clientes.buscar').'"', false)
        ->assertSee('data-livewire-action="selectCliente"', false)
        ->assertDontSee('wire:model.live="nom_remitente"', false)
        ->call('selectCliente', $person->nombre)
        ->assertSet('nom_remitente', $person->nombre)
        ->assertSee('Cliente seleccionado')
        ->assertSee($person->nombre)
        ->call('clearCliente')
        ->assertSet('nom_remitente', '')
        ->assertSee('data-placeholder="Cliente"', false);
});

it('lets secretaries pick several origin and destination cities like administrators', function () {
    [$branch] = createGuideReferences();
    $secretary = User::factory()->create(['id_sucursal' => $branch->id_sucursal]);
    $secretary->assignRole(Role::query()->firstOrCreate(['name' => 'secretaria', 'guard_name' => 'web']));
    $this->actingAs($secretary);

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'manifiesto_origen')
        ->assertSet('ciudad_origen', ['Quito'])
        ->call('toggleCiudadOrigen', 'Cuenca')
        ->assertSet('ciudad_origen', ['Quito', 'Cuenca'])
        ->call('removeCiudadOrigen', 'Quito')
        ->assertSet('ciudad_origen', ['Cuenca'])
        ->call('clearCiudadesOrigen')
        ->assertSet('ciudad_origen', [])
        ->call('generar', 'pdf')
        ->assertHasErrors(['ciudad_origen' => 'required'])
        ->set('tipo_reporte', 'manifiesto_destino')
        ->assertSet('ciudad_destino', ['Quito'])
        ->call('toggleCiudadDestino', 'Loja')
        ->assertSet('ciudad_destino', ['Quito', 'Loja'])
        ->call('removeCiudadDestino', 'Quito')
        ->call('clearCiudadesDestino')
        ->assertSet('ciudad_destino', []);
});

it('filters manifests by every selected origin or destination city', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $guides = collect(['QUITO', 'CUENCA', 'LOJA'])->map(fn (string $name, int $index) => createGuideRecord(
        $user, $branch, $reason, $payment, $city, $person,
        ['ciudad_origen' => $name, 'ciudad_destino' => $name, 'num_guia' => 500 + $index, 'estado' => '1'],
    ));
    $service = app(GuideReportService::class);
    $period = ['fecha_inicio' => now()->toDateString(), 'fecha_final' => now()->toDateString()];

    $origins = $service->obtenerDatos('manifiesto_origen', $period + ['ciudad_origen' => ['QUITO', 'CUENCA']]);
    $destinations = $service->obtenerDatos('manifiesto_destino', $period + ['ciudad_destino' => ['CUENCA', 'LOJA']]);

    expect($origins['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->sort()->values()->all())
        ->toBe([$guides[0]->id_cabecera, $guides[1]->id_cabecera])
        ->and($destinations['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->sort()->values()->all())
        ->toBe([$guides[1]->id_cabecera, $guides[2]->id_cabecera]);
});

it('allows administrators to search inactive users for daily cash closure reports', function (string $roleName) {
    $administrator = User::factory()->create();
    $role = Role::query()->firstOrCreate([
        'name' => $roleName,
        'guard_name' => 'web',
    ]);
    $administrator->assignRole($role);
    $inactiveUser = User::factory()->create(['estado' => '0']);

    $this->actingAs($administrator);

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'cierres_diarios')
        ->assertSee('Escribe el nombre del usuario para mostrar resultados.')
        ->assertDontSee($inactiveUser->name)
        ->set('userSearch', $inactiveUser->name)
        ->assertViewHas('usuarios', fn ($users): bool => collect($users)->contains(
            fn (array $user): bool => $user['id'] === $inactiveUser->id && $user['estado'] === '0',
        ))
        ->assertSee($inactiveUser->name)
        ->assertSee('Inactivo')
        ->set('id_users', (string) $inactiveUser->id)
        ->assertSee('Usuario seleccionado')
        ->assertSee($inactiveUser->name);
})->with([
    'Administrador' => ['Administrador'],
    'Super Admin' => ['Super Admin'],
]);

it('keeps inactive users out of the daily cash closure selector for non-administrators', function () {
    $user = User::factory()->create();
    $inactiveUser = User::factory()->create(['estado' => '0']);

    $this->actingAs($user);

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'cierres_diarios')
        ->set('userSearch', $inactiveUser->name)
        ->assertDontSee($inactiveUser->name)
        ->assertSee('No se encontraron usuarios con ese nombre.');
});

it('saves a guide and calculates each detail line and guide charge', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $this->actingAs($user);

    Livewire::test(CabeceraManager::class)
        ->call('create')
        ->set('formData.num_guia', '1234567890')
        ->set('formData.id_sucursal', $branch->id_sucursal)
        ->set('formData.id_motivo_traslado', $reason->id_motivo_traslado)
        ->set('formData.id_forma_pago', $payment->id_formas_pago)
        ->set('formData.ciudad_origen', $city->descripcion)
        ->set('formData.ciudad_destino', $city->descripcion)
        ->set('formData.nom_destinatario', 'Destinatario de Prueba')
        ->set('formData.dni_destinatario', '1712345678')
        ->set('formData.direccion_destinatario', 'Calle 2')
        ->set('formData.fono_destinatario', '0990000000')
        ->set('formData.recargo', '2.00')
        ->set('formData.prima', '2.75')
        ->set('detalles.0.cantidad', 2)
        ->set('detalles.0.descripcion', 'Caja de repuestos')
        ->set('detalles.0.v_unitario', '30.006')
        ->call('addDetail')
        ->assertSet('showDetailDeleteModal', false)
        ->call('prepareRemoveDetail', 1)
        ->assertSet('showDetailDeleteModal', true)
        ->call('confirmRemoveDetail')
        ->assertSet('showDetailDeleteModal', false)
        ->call('selectClient', $person->id_persona)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $guide = Cabecera::query()->with('detalles')->firstOrFail();

    expect($guide->num_guia_trans)->toBeNull()
        ->and((float) $guide->flete)->toBe(60.02)
        ->and((float) $guide->valor_guia)->toBe(64.77);
    expect((float) $guide->detalles->sole()->v_parcial)->toBe(60.02);
    expect($guide->nom_destinatario)->toBe('DESTINATARIO DE PRUEBA')
        ->and($guide->detalles->sole()->descripcion)->toBe('CAJA DE REPUESTOS');
    expect($guide->id_users)->toBe($user->id);
});

it('leaves guide number fields empty when creating a guide', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(CabeceraManager::class)
        ->call('create')
        ->assertSet('formData.num_guia', '')
        ->assertSet('formData.num_guia_trans', '');
});

it('searches guide customers reactively and creates a customer from an empty search', function () {
    $this->actingAs(User::factory()->create());
    [, , , , $company, $cargo, $person] = createGuideReferences();

    $component = Livewire::test(CabeceraManager::class)
        ->call('create')
        ->assertSee('wire:model.live.debounce.300ms="clientSearch"', false)
        ->assertDontSee('data-guide-customer-select', false)
        ->assertDontSee('data-guide-customer-empty-state', false)
        ->set('clientSearch', 'Cliente de Prueba')
        ->assertSee('data-guide-customer-results', false)
        ->assertSee('Cliente de Prueba')
        ->assertSee('1712345678')
        ->call('selectClient', $person->id_persona)
        ->assertSet('formData.id_persona', $person->id_persona)
        ->assertSet('formData.dni_remitente', $person->num_dni)
        ->set('clientSearch', '1798765432001')
        ->assertSet('formData.id_persona', '')
        ->assertSee('data-guide-customer-empty-state', false)
        ->assertSee('No encontramos coincidencias')
        ->assertSee('wire:click="openQuickCustomerModal"', false)
        ->call('openQuickCustomerModal')
        ->assertSet('showQuickCustomerModal', true)
        ->assertSet('quickCustomer.num_dni', '1798765432001')
        ->set('quickCustomer.nombre', 'Cliente Registrado Rápido')
        ->set('quickCustomer.id_empresa', $company->id_empresa)
        ->set('quickCustomer.id_cargo', $cargo->id_cargo)
        ->set('quickCustomer.tipo_dni', 'R')
        ->set('quickCustomer.direccion', 'Av. de Prueba')
        ->set('quickCustomer.telefono', '0991111111')
        ->call('saveQuickCustomer')
        ->assertHasNoErrors()
        ->assertSet('showQuickCustomerModal', false)
        ->assertSet('clientSearch', 'CLIENTE REGISTRADO RÁPIDO · 1798765432001');

    $customer = Persona::query()->where('num_dni', '1798765432001')->firstOrFail();

    $component
        ->assertSet('formData.id_persona', $customer->id_persona)
        ->assertSet('formData.nom_remitente', 'CLIENTE REGISTRADO RÁPIDO');
});

it('searches active guide customers by name and identification', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('guias.ver', 'web'));
    [, , , , , , $person] = createGuideReferences();
    $this->actingAs($user);

    $this->getJson(route('resources.guias.clientes.buscar', ['term' => 'Prueba']))
        ->assertOk()
        ->assertJsonPath('results.0.id', (string) $person->id_persona)
        ->assertJsonPath('results.0.text', "{$person->nombre} · {$person->num_dni}")
        ->assertJsonPath('pagination.more', false);

    $this->getJson(route('resources.guias.clientes.buscar', ['term' => substr($person->num_dni, 0, 4)]))
        ->assertOk()
        ->assertJsonPath('results.0.id', (string) $person->id_persona);
});

it('forbids users without guide permission from searching guide customers', function () {
    $this->actingAs(User::factory()->create());

    $this->getJson(route('resources.guias.clientes.buscar', ['term' => 'Prueba']))
        ->assertForbidden();
});

it('stores company logos and normalizes text while preserving lowercase emails', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    Livewire::test(EmpresaManager::class)
        ->call('create')
        ->set('formData.razon_social', '  Empresa de Prueba  ')
        ->set('formData.ruc', '1790000000001')
        ->set('formData.direccion', '  Av. Principal  ')
        ->set('formData.telefono', ' 022000000 ')
        ->set('formData.email', ' Contacto@Empresa.Test ')
        ->set('formData.representante', '  Representante Legal  ')
        ->set('formData.porcentaje_impuesto', '15')
        ->set('formData.estado', '1')
        ->set('uploads.logo', UploadedFile::fake()->createWithContent(
            'empresa.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/rWoAAAAASUVORK5CYII='),
        ))
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('swal');

    $company = Empresa::query()->where('ruc', '1790000000001')->firstOrFail();

    expect($company->razon_social)->toBe('EMPRESA DE PRUEBA')
        ->and($company->direccion)->toBe('AV. PRINCIPAL')
        ->and($company->representante)->toBe('REPRESENTANTE LEGAL')
        ->and($company->email)->toBe('contacto@empresa.test')
        ->and($company->logo)->toStartWith('logos/');

    Storage::disk('public')->assertExists($company->logo);
});

it('shows Spanish validation messages for required catalog fields', function () {
    Livewire::test(CiudadManager::class)
        ->call('create')
        ->set('formData.descripcion', '')
        ->call('save')
        ->assertHasErrors(['formData.descripcion' => 'required'])
        ->assertSee('El campo descripción es obligatorio.');
});

it('rejects non-image company logos without creating a company', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    Livewire::test(EmpresaManager::class)
        ->call('create')
        ->set('uploads.logo', UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['uploads.logo' => 'image']);

    $this->assertDatabaseCount('empresa', 0);
    Storage::disk('public')->assertEmpty();
});

it('preserves the administrator password when the configured seeder runs again', function () {
    config()->set('app.admin_name', 'Administrador de Prueba');
    config()->set('app.admin_email', 'admin@example.test');
    config()->set('app.admin_password', 'Password-Inicial-123');

    app(AdminUserSeeder::class)->run();
    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
    $originalPasswordHash = $admin->password;

    config()->set('app.admin_password', 'Otra-Password-456');
    app(AdminUserSeeder::class)->run();
    $admin->refresh();

    expect(User::query()->where('email', 'admin@example.test')->count())->toBe(1)
        ->and($admin->password)->toBe($originalPasswordHash)
        ->and($admin->hasRole('Super Admin'))->toBeTrue();
});

it('seeds operational demonstration records idempotently in local environments', function () {
    User::factory()->create();

    app(OperationalDemoSeeder::class)->run();
    app(OperationalDemoSeeder::class)->run();

    $this->assertDatabaseCount('cabecera', 1);
    $this->assertDatabaseCount('detalle', 1);
    $this->assertDatabaseCount('vehiculos', 1);
});

it('records each guide status change in its history', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $guide = createOperationalGuide($user, $branch, $reason, $payment, $city, $person);
    $this->actingAs($user);

    Livewire::test(GuiaEstadoManager::class)
        ->call('edit', $guide->id_cabecera)
        ->set('estado', 'EN CAMINO')
        ->set('observacion', '  Sale del centro de distribución  ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $this->assertDatabaseHas('cabecera', [
        'id_cabecera' => $guide->id_cabecera,
        'estado_tracking' => 'EN CAMINO',
    ]);
    $this->assertDatabaseHas('historial_estado_guia', [
        'id_cabecera' => $guide->id_cabecera,
        'id_usuario' => $user->id,
        'estado' => 'EN CAMINO',
        'observacion' => 'SALE DEL CENTRO DE DISTRIBUCIÓN',
    ]);
});

it('assigns eligible guides to a vehicle and records their route status', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, $company, $cargo, $person] = createGuideReferences();
    $guide = createOperationalGuide($user, $branch, $reason, $payment, $city, $person);
    $driver = Persona::query()->create([
        'id_empresa' => $company->id_empresa,
        'id_cargo' => $cargo->id_cargo,
        'tipo_persona' => 'E',
        'nombre' => 'Chofer de Prueba',
        'direccion' => 'Calle 2',
        'tipo_dni' => 'C',
        'num_dni' => '0912345678',
        'telefono' => '0992222222',
        'estado' => '1',
    ]);
    $vehicle = Vehiculo::query()->create([
        'placa' => 'ABC-1234',
        'marca' => 'Marca',
        'modelo' => 'Modelo',
        'capacidad' => 1000,
        'id_chofer' => $driver->id_persona,
        'estado' => '1',
    ]);
    $this->actingAs($user);

    Livewire::test(ManifiestoManager::class)
        ->call('create')
        ->set('idVehiculo', (string) $vehicle->id_vehiculo)
        ->set('idChofer', (string) $driver->id_persona)
        ->set('selectedGuides', [(string) $guide->id_cabecera])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $manifest = Manifiesto::query()->firstOrFail();

    $this->assertDatabaseHas('manifiesto_guia', [
        'id_manifiesto' => $manifest->id_manifiesto,
        'id_cabecera' => $guide->id_cabecera,
    ]);
    $this->assertDatabaseHas('cabecera', [
        'id_cabecera' => $guide->id_cabecera,
        'estado_tracking' => 'EN CAMINO',
    ]);
    $this->assertDatabaseHas('historial_estado_guia', [
        'id_cabecera' => $guide->id_cabecera,
        'estado' => 'EN CAMINO',
    ]);
});

it('renders every new authenticated management page', function () {
    $this->actingAs(User::factory()->create());

    foreach ([
        'dashboard',
        'resources.vehiculo.index',
        'resources.guia-estado.index',
        'resources.manifiesto.index',
        'reports.index',
        'manual.index',
    ] as $routeName) {
        $this->get(route($routeName))->assertOk();
    }
});

it('searches report clients with bounded Select2 results', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    createGuideRecord($user, $branch, $reason, $payment, $city, $person);
    $this->actingAs($user);

    $this->getJson(route('reports.clientes.buscar', ['term' => 'cliente de']))
        ->assertOk()
        ->assertJsonPath('results.0.id', 'Cliente de Prueba')
        ->assertJsonPath('results.0.text', 'Cliente de Prueba')
        ->assertJsonPath('pagination.more', false);
});

it('does not search report clients until the Select2 term has two characters', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    $this->actingAs($user);

    $this->getJson(route('reports.clientes.buscar', ['term' => 'a']))
        ->assertOk()
        ->assertJsonPath('results', [])
        ->assertJsonPath('pagination.more', false);
});

it('exports a validated management report as a PDF', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    createOperationalGuide($user, $branch, $reason, $payment, $city, $person);
    $this->actingAs($user);

    $response = $this->get(route('reports.export.pdf', [
        'tipo' => 'clientes',
        'fecha_desde' => now()->toDateString(),
        'fecha_hasta' => now()->toDateString(),
    ]));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('exports a protected Excel report with the selected filters', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    createOperationalGuide($user, $branch, $reason, $payment, $city, $person);
    $this->actingAs($user);

    $response = $this->get(route('reports.export.excel', [
        'tipo' => 'clientes',
        'fecha_desde' => now()->toDateString(),
        'fecha_hasta' => now()->toDateString(),
    ]));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    expect($response->baseResponse->headers->get('content-disposition'))->toContain('.xlsx');

    $filePath = $response->baseResponse->getFile()->getPathname();
    $archive = new ZipArchive;

    try {
        expect($archive->open($filePath))->toBeTrue();
        expect($archive->getFromName('xl/worksheets/sheet1.xml'))->toContain('sheetProtection');
    } finally {
        $archive->close();

        if (is_file($filePath)) {
            unlink($filePath);
        }
    }
});

function createOperationalGuide(
    User $user,
    Sucursal $branch,
    MotivoTraslado $reason,
    FormasPago $payment,
    Ciudad $city,
    Persona $person,
): Cabecera {
    return Cabecera::query()->create([
        'id_sucursal' => $branch->id_sucursal,
        'id_motivo_traslado' => $reason->id_motivo_traslado,
        'id_forma_pago' => $payment->id_formas_pago,
        'id_users' => $user->id,
        'id_persona' => $person->id_persona,
        'ciudad_origen' => $city->descripcion,
        'ciudad_destino' => $city->descripcion,
        'nom_remitente' => 'REMITENTE DE PRUEBA',
        'dni_remitente' => '1712345678',
        'direccion_remitente' => 'CALLE 1',
        'fono_remitente' => '0991111111',
        'nom_destinatario' => 'DESTINATARIO DE PRUEBA',
        'dni_destinatario' => '0912345678',
        'direccion_destinatario' => 'CALLE 2',
        'fono_destinatario' => '0992222222',
        'num_guia' => 123456789,
        'num_guia_trans' => 1,
        'fecha_emision' => now(),
        'flete' => 10,
        'valor_guia' => 10,
        'estatus_cobro' => 'Pendiente',
        'estado' => '1',
        'estado_tracking' => 'EN BODEGA',
    ]);
}

<?php

use App\Exports\ReporteGeneralExport;
use App\Livewire\DashboardManager;
use App\Livewire\Resources\CabeceraManager;
use App\Livewire\Resources\CiudadManager;
use App\Livewire\Resources\DetalleManager;
use App\Livewire\Resources\EmpresaManager;
use App\Livewire\Resources\GuiaEstadoManager;
use App\Livewire\Resources\ManifiestoManager;
use App\Livewire\Resources\ReportesManager;
use App\Livewire\Resources\RoleManager;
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
use Barryvdh\DomPDF\Facade\Pdf;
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

it('provides the same combined location options in the controller report form', function () {
    [$branch, , , $city] = createGuideReferences();
    $cityWithoutBranch = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));

    $this->actingAs($user)->get(route('reports.controller'))
        ->assertOk()
        ->assertSee('name="ubicaciones_origen[]"', false)
        ->assertSee('name="ubicaciones_destino[]"', false)
        ->assertSee('value="'.$city->id_ciudad.':'.$branch->id_sucursal.'"', false)
        ->assertSee('value="'.$cityWithoutBranch->id_ciudad.':0"', false)
        ->assertSee($city->descripcion.' - '.$branch->nombre)
        ->assertDontSee('name="ciudad_destino[]"', false);
});

it('loads combined city and agency options without per-city queries', function () {
    [$branch] = createGuideReferences();
    foreach (['CUENCA', 'AMBATO', 'LOJA'] as $name) {
        $city = Ciudad::query()->create(['descripcion' => $name, 'estado' => '1']);
        $copy = $branch->replicate()->fill(['id_ciudad' => $city->id_ciudad, 'nombre' => 'Agencia '.$name]);
        $copy->save();
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $options = app(GuideReportService::class)->opcionesUbicaciones();
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($options)->toHaveCount(4)
        ->and($queryCount)->toBeLessThanOrEqual(2);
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

it('syncs role permissions when Livewire sends numeric IDs as strings', function () {
    $user = User::factory()->create();
    $role = Role::findOrCreate('Digitador', 'web');
    $first = Permission::findOrCreate('guias.ver', 'web');
    $second = Permission::findOrCreate('guias.consultar', 'web');
    $otherGuard = Permission::findOrCreate('guias.ver', 'api');
    $this->actingAs($user);

    $component = Livewire::test(RoleManager::class)
        ->call('edit', $role->id)
        ->set('permissionIds', [(string) $first->id, (string) $second->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($role->fresh()->permissions->pluck('id')->sort()->values()->all())->toBe([$first->id, $second->id]);
    $component->call('edit', $role->id)
        ->set('permissionIds', [(string) $second->id, (string) $otherGuard->id])
        ->call('save')
        ->assertHasErrors('permissionIds.1');
    expect($role->fresh()->permissions->pluck('id')->sort()->values()->all())->toBe([$first->id, $second->id]);

    $component->set('permissionIds', [])
        ->call('save')
        ->assertHasNoErrors();
    expect($role->fresh()->permissions)->toHaveCount(0);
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
        ->assertSee('data-livewire-clear-action="clearCliente"', false)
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
    [$branch, , , $city] = createGuideReferences();
    $cuenca = Ciudad::query()->create(['descripcion' => 'Cuenca', 'estado' => '1']);
    $loja = Ciudad::query()->create(['descripcion' => 'Loja', 'estado' => '1']);
    $assigned = $city->id_ciudad.':'.$branch->id_sucursal;
    $secretary = User::factory()->create(['id_sucursal' => $branch->id_sucursal]);
    $secretary->assignRole(Role::query()->firstOrCreate(['name' => 'secretaria', 'guard_name' => 'web']));
    $this->actingAs($secretary);

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'manifiesto_origen')
        ->assertSet('ubicaciones_origen', [$assigned])
        ->set('ubicaciones_origen', [$assigned, $cuenca->id_ciudad.':0'])
        ->call('removeUbicacionOrigen', $assigned)
        ->assertSet('ubicaciones_origen', [$cuenca->id_ciudad.':0'])
        ->call('clearUbicacionesOrigen')
        ->assertSet('ubicaciones_origen', [])
        ->call('generar', 'pdf')
        ->assertHasErrors(['ubicaciones_origen' => 'required'])
        ->set('tipo_reporte', 'manifiesto_destino')
        ->assertSet('ubicaciones_destino', [$assigned])
        ->set('ubicaciones_destino', [$assigned, $loja->id_ciudad.':0'])
        ->call('removeUbicacionDestino', $assigned)
        ->call('clearUbicacionesDestino')
        ->assertSet('ubicaciones_destino', []);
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

it('filters legacy manifest agencies without excluding cities without agencies', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $otherBranch = $branch->replicate()->fill(['nombre' => 'Otra agencia Quito']);
    $otherBranch->save();
    $destination = Ciudad::query()->create(['descripcion' => 'CUENCA', 'estado' => '1']);
    $destinationBranch = $branch->replicate()->fill(['id_ciudad' => $destination->id_ciudad, 'nombre' => 'Agencia Cuenca']);
    $destinationBranch->save();
    $otherDestinationBranch = $branch->replicate()->fill(['id_ciudad' => $destination->id_ciudad, 'nombre' => 'Otra agencia Cuenca']);
    $otherDestinationBranch->save();
    $thirdDestinationBranch = $branch->replicate()->fill(['id_ciudad' => $destination->id_ciudad, 'nombre' => 'Tercera agencia Cuenca']);
    $thirdDestinationBranch->save();
    $cityWithoutAgency = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $attributes = ['estado' => '1', 'ciudad_destino' => $destination->descripcion];
    $matching = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $attributes + ['num_guia' => 101, 'id_sucursal_destino' => $destinationBranch->id_sucursal]);
    createGuideRecord($user, $otherBranch, $reason, $payment, $city, $person, $attributes + ['num_guia' => 102, 'id_sucursal_destino' => $destinationBranch->id_sucursal]);
    $secondMatching = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $attributes + ['num_guia' => 103, 'id_sucursal_destino' => $otherDestinationBranch->id_sucursal]);
    $thirdMatching = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $attributes + ['num_guia' => 105, 'id_sucursal_destino' => $thirdDestinationBranch->id_sucursal]);
    $withoutAgency = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'estado' => '1', 'num_guia' => 104, 'ciudad_destino' => $cityWithoutAgency->descripcion, 'id_sucursal_destino' => null,
    ]);

    $report = app(GuideReportService::class)->obtenerDatos('manifiesto_origen', [
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
        'ciudad_origen' => [$city->descripcion],
        'agencias_origen' => [(string) $branch->id_sucursal],
        'ciudad_destino' => [],
        'agencias_destino' => [],
    ]);

    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$matching->id_cabecera, $secondMatching->id_cabecera, $thirdMatching->id_cabecera, $withoutAgency->id_cabecera])
        ->and($report['guias']->last()->destino_completo)->toBe('LOJA')
        ->and($report['guias']->first()->destino_completo)->toContain($destinationBranch->nombre, 'CUENCA');
});

it('shows combined manifest options and keeps the selected values reactive', function () {
    [$branch, , , $city] = createGuideReferences();
    $emptyCity = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $this->actingAs(User::factory()->create());

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'manifiesto_origen')
        ->assertSee($city->descripcion.' - '.$branch->nombre)
        ->assertSee('propName:', false)
        ->assertSee('ubicaciones_origen', false)
        ->assertDontSee('ubicaciones_destino', false)
        ->assertDontSee('wire:model.live="agencias_origen"', false)
        ->assertSee($emptyCity->id_ciudad.':0', false)
        ->assertDontSee($city->id_ciudad.':0', false)
        ->set('ubicaciones_origen', [$city->id_ciudad.':'.$branch->id_sucursal, $emptyCity->id_ciudad.':0'])
        ->set('ubicaciones_origen', [$emptyCity->id_ciudad.':0'])
        ->assertSet('ubicaciones_origen', [$emptyCity->id_ciudad.':0'])
        ->set('tipo_reporte', 'anuladas')
        ->assertSet('ubicaciones_origen', []);
});

it('removes and clears combined location selections for each manifest', function (string $reportType, string $direction) {
    [$branch, , , $city] = createGuideReferences();
    $cityWithoutBranch = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $branchOption = $city->id_ciudad.':'.$branch->id_sucursal;
    $cityOption = $cityWithoutBranch->id_ciudad.':0';
    $field = 'ubicaciones_'.$direction;
    $remove = $direction === 'origen' ? 'removeUbicacionOrigen' : 'removeUbicacionDestino';
    $clear = $direction === 'origen' ? 'clearUbicacionesOrigen' : 'clearUbicacionesDestino';
    $this->actingAs(User::factory()->create());

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', $reportType)
        ->set($field, [$branchOption, $cityOption])
        ->assertSee('aria-label="Quitar LOJA de '.$direction.'"', false)
        ->assertSee('Limpiar '.$direction.' (2)')
        ->call($remove, $cityOption)
        ->assertSet($field, [$branchOption])
        ->assertDontSee('aria-label="Quitar LOJA de '.$direction.'"', false)
        ->call($clear)
        ->assertSet($field, []);
})->with([
    ['manifiesto_origen', 'origen'],
    ['manifiesto_destino', 'destino'],
]);

it('shows only destination and ignores hidden origins for a destination manifest', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $otherBranch = $branch->replicate()->fill(['nombre' => 'Otra agencia']);
    $otherBranch->save();
    $first = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 821, 'estado' => '1', 'ciudad_destino' => $branch->nombre,
    ]);
    $second = createGuideRecord($user, $otherBranch, $reason, $payment, $city, $person, [
        'num_guia' => 822, 'estado' => '1', 'ciudad_destino' => $branch->nombre,
    ]);
    $origin = $city->id_ciudad.':'.$branch->id_sucursal;
    $pdf = app('dompdf.wrapper');
    Pdf::expects('loadView')
        ->with('reportes.varios.pdf.xenvio', Mockery::on(function (array $data) use ($first, $second): bool {
            return $data['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all() === [
                $first->id_cabecera, $second->id_cabecera,
            ] && $data['filtros']['ciudad_origen'] === [];
        }))
        ->andReturnUsing(fn ($view, $data) => $pdf->loadView($view, $data));

    $this->actingAs($user);
    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'manifiesto_origen')
        ->set('ubicaciones_origen', [$origin])
        ->assertSee("propName: 'ubicaciones_origen'", false)
        ->assertDontSee("propName: 'ubicaciones_destino'", false)
        ->set('tipo_reporte', 'manifiesto_destino')
        ->assertSet('ubicaciones_origen', [])
        ->assertDontSee("propName: 'ubicaciones_origen'", false)
        ->assertSee("propName: 'ubicaciones_destino'", false)
        ->set('ubicaciones_origen', [$origin])
        ->set('ubicaciones_destino', [$origin])
        ->call('generar', 'pdf')
        ->assertHasNoErrors()
        ->assertFileDownloaded();
});

it('shows only origin and ignores hidden destinations for an origin manifest', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $loja = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $first = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 831, 'estado' => '1', 'ciudad_destino' => 'LOJA',
    ]);
    $second = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 832, 'estado' => '1', 'ciudad_destino' => 'CUENCA',
    ]);
    $origin = $city->id_ciudad.':'.$branch->id_sucursal;
    $destination = $loja->id_ciudad.':0';
    $pdf = app('dompdf.wrapper');
    Pdf::expects('loadView')
        ->with('reportes.varios.pdf.xciudad', Mockery::on(function (array $data) use ($first, $second): bool {
            return $data['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all() === [
                $first->id_cabecera, $second->id_cabecera,
            ] && $data['filtros']['ciudad_destino'] === [];
        }))
        ->andReturnUsing(fn ($view, $data) => $pdf->loadView($view, $data));

    $this->actingAs($user);
    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'manifiesto_destino')
        ->set('ubicaciones_destino', [$destination])
        ->set('tipo_reporte', 'manifiesto_origen')
        ->assertSet('ubicaciones_destino', [])
        ->assertDontSee("propName: 'ubicaciones_destino'", false)
        ->assertSee("propName: 'ubicaciones_origen'", false)
        ->set('ubicaciones_destino', [$destination])
        ->set('ubicaciones_origen', [$origin])
        ->call('generar', 'pdf')
        ->assertHasNoErrors()
        ->assertFileDownloaded();
});

it('downloads an origin manifest from Livewire with a combined location filter', function () {
    [$branch, , , $city] = createGuideReferences();
    $this->actingAs(User::factory()->create());

    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', 'manifiesto_origen')
        ->set('ubicaciones_origen', [$city->id_ciudad.':'.$branch->id_sucursal])
        ->call('generar', 'pdf')
        ->assertHasNoErrors()
        ->assertFileDownloaded();
});

it('filters combined manifest locations using only their report direction', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $otherBranch = $branch->replicate()->fill(['nombre' => 'Otra agencia Quito']);
    $otherBranch->save();
    $noBranchCity = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $destination = Ciudad::query()->create(['descripcion' => 'CUENCA', 'estado' => '1']);
    $destBranch = $branch->replicate()->fill(['id_ciudad' => $destination->id_ciudad, 'nombre' => 'Agencia Cuenca']);
    $destBranch->save();
    $matched = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 301, 'estado' => '1', 'ciudad_destino' => 'CUENCA', 'id_sucursal_destino' => $destBranch->id_sucursal,
    ]);
    createGuideRecord($user, $otherBranch, $reason, $payment, $city, $person, [
        'num_guia' => 302, 'estado' => '1', 'ciudad_destino' => 'CUENCA', 'id_sucursal_destino' => $destBranch->id_sucursal,
    ]);
    $historical = createGuideRecord($user, $otherBranch, $reason, $payment, $city, $person, [
        'num_guia' => 303, 'estado' => '1', 'ciudad_origen' => 'LOJA', 'ciudad_destino' => 'CUENCA', 'id_sucursal_destino' => $destBranch->id_sucursal,
    ]);
    $differentDestination = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 304, 'estado' => '1', 'ciudad_destino' => 'LOJA', 'id_sucursal_destino' => null,
    ]);
    $service = app(GuideReportService::class);
    $options = $service->opcionesUbicaciones();

    $report = $service->obtenerDatos('manifiesto_origen', [
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
        'ubicaciones_resueltas_origen' => $service->resolverUbicaciones([
            $city->id_ciudad.':'.$branch->id_sucursal, $noBranchCity->id_ciudad.':0',
        ], 'ubicaciones_origen', $options),
        'ubicaciones_resueltas_destino' => $service->resolverUbicaciones([
            $destination->id_ciudad.':'.$destBranch->id_sucursal,
        ], 'ubicaciones_destino', $options),
    ]);

    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$matched->id_cabecera, $historical->id_cabecera, $differentDestination->id_cabecera])
        ->and($report['guias']->first()->origen_completo)->toBe($city->descripcion.' - '.$branch->nombre)
        ->and($report['guias']->first()->destino_completo)->toBe('CUENCA - '.$destBranch->nombre)
        ->and($report['guias']->get(1)->origen_completo)->toBe('LOJA');

    $html = view('reports.pdf.plantilla_maestra', [
        'titulo' => 'Manifiesto',
        'filtros' => [
            'fecha_inicio' => now()->toDateString(),
            'fecha_final' => now()->toDateString(),
            'ciudad_origen' => [$city->descripcion.' - '.$branch->nombre, 'LOJA'],
        ],
        'tipo' => 'manifiesto_origen',
        ...$report,
    ])->render();
    expect($html)->toContain($city->descripcion.' - '.$branch->nombre, 'CUENCA - '.$destBranch->nombre, '>LOJA<');
});

it('rejects forged combined locations and generates a pdf for valid mixed selections', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $emptyCity = Ciudad::query()->create(['descripcion' => 'TULCAN', 'estado' => '1']);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, ['estado' => '1']);
    $this->actingAs($user);
    $payload = [
        'tipo_reporte' => 'manifiesto_origen', 'formato' => 'pdf',
        'fecha_inicio' => now()->toDateString(), 'fecha_final' => now()->toDateString(),
        'ubicaciones_origen' => [$city->id_ciudad.':0'],
    ];

    $this->post(route('reports.generar'), $payload)->assertSessionHasErrors('ubicaciones_origen');
    $this->post(route('reports.generar'), array_replace($payload, [
        'ubicaciones_origen' => [$emptyCity->id_ciudad.':'.$branch->id_sucursal],
    ]))->assertSessionHasErrors('ubicaciones_origen');
    $response = $this->post(route('reports.generar'), array_replace($payload, [
        'ubicaciones_origen' => [$city->id_ciudad.':'.$branch->id_sucursal, $emptyCity->id_ciudad.':0'],
    ]));
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});

it('matches multiple destination agencies and a city without an agency in one selection', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $second = $branch->replicate()->fill(['nombre' => 'Segunda agencia', 'estado' => '0']);
    $second->save();
    $third = $branch->replicate()->fill(['nombre' => 'Tercera agencia']);
    $third->save();
    $withoutAgency = Ciudad::query()->create(['descripcion' => 'TULCAN', 'estado' => '1']);
    $guides = collect([$branch, $second, $third])->map(fn ($destination, $index) => createGuideRecord(
        $user, $branch, $reason, $payment, $city, $person,
        ['estado' => '1', 'num_guia' => 401 + $index, 'ciudad_destino' => $destination->nombre, 'id_sucursal_destino' => $destination->id_sucursal],
    ));
    $historical = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'estado' => '1', 'num_guia' => 404, 'ciudad_destino' => 'TULCAN', 'id_sucursal_destino' => null,
    ]);
    $service = app(GuideReportService::class);
    $options = $service->opcionesUbicaciones();

    $report = $service->obtenerDatos('manifiesto_destino', [
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
        'ubicaciones_resueltas_origen' => [],
        'ubicaciones_resueltas_destino' => $service->resolverUbicaciones([
            $city->id_ciudad.':'.$branch->id_sucursal,
            $city->id_ciudad.':'.$second->id_sucursal,
            $withoutAgency->id_ciudad.':0',
        ], 'ubicaciones_destino', $options),
    ]);

    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$guides[0]->id_cabecera, $guides[1]->id_cabecera, $historical->id_cabecera])
        ->and($report['guias']->last()->destino_completo)->toBe('TULCAN');
});

it('uses destination agency names from the selection when generating the manifest pdf', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $ambato = Ciudad::query()->create(['descripcion' => 'AMBATO', 'estado' => '1']);
    $agency = $branch->replicate()->fill(['id_ciudad' => $ambato->id_ciudad, 'nombre' => 'BODEGA A2']);
    $agency->save();
    $other = $branch->replicate()->fill(['id_ciudad' => $ambato->id_ciudad, 'nombre' => 'BODEGA A3']);
    $other->save();
    $loja = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);

    $first = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 811, 'estado' => '1', 'ciudad_destino' => '  ambato - bodega a2  ', 'id_sucursal_destino' => null,
    ]);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 812, 'estado' => '1', 'ciudad_destino' => 'BODEGA A2', 'id_sucursal_destino' => $other->id_sucursal,
    ]);
    $cityOnly = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 813, 'estado' => '1', 'ciudad_destino' => 'LOJA', 'id_sucursal_destino' => null,
    ]);
    $nullAgency = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 818, 'estado' => '1', 'ciudad_destino' => 'BODEGA A2', 'id_sucursal_destino' => null,
    ]);
    $idMatch = createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 814, 'estado' => '1', 'ciudad_destino' => 'BODEGA A3', 'id_sucursal_destino' => $agency->id_sucursal,
    ]);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 815, 'estado' => '0', 'ciudad_destino' => 'BODEGA A2',
    ]);
    $otherOrigin = createGuideRecord($user, $other, $reason, $payment, $city, $person, [
        'num_guia' => 816, 'estado' => '1', 'ciudad_destino' => 'BODEGA A2',
    ]);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 817, 'estado' => '1', 'ciudad_destino' => 'BODEGA A2', 'fecha_emision' => now()->subDays(2),
    ]);

    $pdf = app('dompdf.wrapper');
    Pdf::expects('loadView')
        ->with('reportes.varios.pdf.xenvio', Mockery::on(function (array $data) use ($first, $nullAgency, $cityOnly, $idMatch, $otherOrigin): bool {
            return $data['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all() === [
                $first->id_cabecera, $cityOnly->id_cabecera, $nullAgency->id_cabecera, $idMatch->id_cabecera, $otherOrigin->id_cabecera,
            ] && $data['filtros']['ciudad_destino'] === ['AMBATO - BODEGA A2', 'LOJA'];
        }))
        ->andReturnUsing(fn ($view, $data) => $pdf->loadView($view, $data));

    $this->actingAs($user)->post(route('reports.generar'), [
        'tipo_reporte' => 'manifiesto_destino',
        'formato' => 'pdf',
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
        'ubicaciones_origen' => [$city->id_ciudad.':'.$branch->id_sucursal],
        'ubicaciones_destino' => [$ambato->id_ciudad.':'.$agency->id_sucursal, $loja->id_ciudad.':0'],
    ])->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('applies combined city and agency filters to every city report and its pdf', function (string $tipo, string $direccion, string $estado, int $pagoId) {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    [$branch, $reason, , $city, , , $person] = createGuideReferences();
    $cashOnDelivery = FormasPago::query()->create(['descripcion' => 'Al cobro', 'estado' => '1']);
    $invoice = FormasPago::query()->create(['descripcion' => 'Por facturar', 'estado' => '1']);
    $payment = $pagoId === 2 ? $cashOnDelivery : $invoice;
    $otherBranch = $branch->replicate()->fill(['nombre' => 'Otra agencia']);
    $otherBranch->save();
    $emptyCity = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $branchColumn = $direccion === 'origen' ? 'id_sucursal' : 'id_sucursal_destino';
    $cityColumn = 'ciudad_'.$direccion;
    $common = ['estado' => '1', 'estatus_cobro' => $estado];
    $matched = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $common + [
        'num_guia' => 701, $branchColumn => $branch->id_sucursal, $cityColumn => $city->descripcion, 'valor_guia' => 11,
    ]);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, $common + [
        'num_guia' => 702, $branchColumn => $otherBranch->id_sucursal, $cityColumn => $city->descripcion, 'valor_guia' => 90,
    ]);
    $cityOnly = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $common + [
        'num_guia' => 703, $branchColumn => $direccion === 'origen' ? $otherBranch->id_sucursal : null,
        $cityColumn => $emptyCity->descripcion, 'valor_guia' => 7,
    ]);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
        'num_guia' => 704, 'estado' => '1', 'estatus_cobro' => $estado === 'Pendiente' ? 'Cancelado' : 'Pendiente',
        $branchColumn => $branch->id_sucursal, $cityColumn => $city->descripcion,
    ]);
    $selection = [$city->id_ciudad.':'.$branch->id_sucursal, $emptyCity->id_ciudad.':0'];
    $service = app(GuideReportService::class);
    $resolved = $service->resolverUbicaciones($selection, 'ubicaciones_'.$direccion, $service->opcionesUbicaciones());
    $filtros = [
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
        'ubicaciones_resueltas_origen' => $direccion === 'origen' ? $resolved : [],
        'ubicaciones_resueltas_destino' => $direccion === 'destino' ? $resolved : [],
    ];

    $report = $service->obtenerDatos($tipo, $filtros);
    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$matched->id_cabecera, $cityOnly->id_cabecera])
        ->and((float) $report['total_valor'])->toBe(18.0)
        ->and($report['total_guias'])->toBe(2)
        ->and($report['guias']->first()->{$direccion.'_completo'})->toBe($city->descripcion.' - '.$branch->nombre)
        ->and($report['guias']->last()->{$direccion.'_completo'})->toBe('LOJA');

    $this->actingAs($user);
    Livewire::test(ReportesManager::class)
        ->set('tipo_reporte', $tipo)
        ->assertSee("propName: 'ubicaciones_".$direccion."'", false)
        ->assertDontSee("propName: 'ubicaciones_".($direccion === 'origen' ? 'destino' : 'origen')."'", false)
        ->assertSee('Ciudad y agencia de '.$direccion)
        ->set('ubicaciones_'.$direccion, $selection)
        ->assertSee('aria-label="Quitar LOJA de '.$direccion.'"', false)
        ->call($direccion === 'origen' ? 'removeUbicacionOrigen' : 'removeUbicacionDestino', $emptyCity->id_ciudad.':0')
        ->assertSet('ubicaciones_'.$direccion, [$selection[0]])
        ->call($direccion === 'origen' ? 'clearUbicacionesOrigen' : 'clearUbicacionesDestino')
        ->assertSet('ubicaciones_'.$direccion, [])
        ->call('generar', 'pdf')
        ->assertHasErrors(['ubicaciones_'.$direccion => 'required'])
        ->set('ubicaciones_'.$direccion, $selection)
        ->call('generar', 'pdf')
        ->assertHasNoErrors()
        ->assertFileDownloaded();

    $payload = [
        'tipo_reporte' => $tipo,
        'formato' => 'pdf',
        'fecha_inicio' => $filtros['fecha_inicio'],
        'fecha_final' => $filtros['fecha_final'],
        'ubicaciones_'.$direccion => $selection,
    ];
    $this->post(route('reports.generar'), array_replace($payload, [
        'ubicaciones_'.$direccion => [$emptyCity->id_ciudad.':'.$branch->id_sucursal],
    ]))->assertSessionHasErrors('ubicaciones_'.$direccion);
    $pdf = app('dompdf.wrapper');
    Pdf::expects('loadView')
        ->with(Mockery::on(fn (string $view): bool => in_array($view, ['reportes.varios.pdf.xpagar', 'reportes.varios.pdf.pagado', 'reportes.varios.pdf.xfacturarCanceladas', 'reportes.varios.pdf.xfacturarxPagar'], true)), Mockery::on(function (array $data) use ($direccion, $matched, $cityOnly, $city, $branch): bool {
            return $data['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all() === [$matched->id_cabecera, $cityOnly->id_cabecera]
                && (float) $data['total_valor'] === 18.0
                && $data['filtros']['ciudad_'.$direccion] === [$city->descripcion.' - '.$branch->nombre, 'LOJA'];
        }))
        ->andReturnUsing(fn ($view, $data) => $pdf->loadView($view, $data));
    $response = $this->post(route('reports.generar'), $payload);
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
})->with([
    ['cobro_pendiente', 'destino', 'Pendiente', 2],
    ['cobro_pagado', 'destino', 'Cancelado', 2],
    ['sucursal_xfacturar_canceladas', 'origen', 'Cancelado', 3],
    ['sucursal_xfacturar_xpagar', 'origen', 'Pendiente', 3],
]);

it('consolidates pending cash-on-delivery guides across destinations with and without branches', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    [$branch, $reason, , $city, , , $person] = createGuideReferences();
    $payment = FormasPago::query()->create(['descripcion' => 'Al cobro', 'estado' => '1']);
    $other = $branch->replicate()->fill(['nombre' => 'Otra agencia']);
    $other->save();
    $loja = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $base = ['estado' => '1', 'estatus_cobro' => 'Pendiente', 'fecha_emision' => '2026-02-02 12:00:00'];
    $selected = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $base + [
        'num_guia' => 901, 'ciudad_destino' => 'Quito', 'id_sucursal_destino' => $branch->id_sucursal, 'valor_guia' => 10,
    ]);
    $cityNull = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $base + [
        'num_guia' => 902, 'ciudad_destino' => 'LOJA', 'id_sucursal_destino' => null, 'valor_guia' => 20,
    ]);
    $cityZero = createGuideRecord($user, $branch, $reason, $payment, $city, $person, $base + [
        'num_guia' => 903, 'ciudad_destino' => 'LOJA', 'id_sucursal_destino' => null, 'valor_guia' => 30,
    ]);
    $driver = DB::connection()->getDriverName();
    if (in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
        $foreign = $driver === 'sqlite' ? 'PRAGMA defer_foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 0';
        $restore = $driver === 'sqlite' ? 'PRAGMA defer_foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 1';
        DB::statement($foreign);
        try {
            DB::table('cabecera')->where('id_cabecera', $cityZero->id_cabecera)->update(['id_sucursal_destino' => 0]);
        } finally {
            DB::statement($restore);
        }
    }
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, $base + [
        'num_guia' => 904, 'ciudad_destino' => 'LOJA', 'id_sucursal_destino' => $branch->id_sucursal, 'valor_guia' => 400,
    ]);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, $base + [
        'num_guia' => 905, 'ciudad_destino' => 'Quito', 'id_sucursal_destino' => $other->id_sucursal, 'valor_guia' => 500,
    ]);
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, array_replace($base, [
        'num_guia' => 906, 'ciudad_destino' => 'Quito', 'id_sucursal_destino' => $branch->id_sucursal, 'estatus_cobro' => 'Cancelado', 'valor_guia' => 600,
    ]));
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, array_replace($base, [
        'num_guia' => 907, 'ciudad_destino' => 'Quito', 'id_sucursal_destino' => $branch->id_sucursal, 'fecha_emision' => '2026-02-04 00:00:00', 'valor_guia' => 700,
    ]));
    $selection = [$city->id_ciudad.':'.$branch->id_sucursal, $loja->id_ciudad.':0'];
    $service = app(GuideReportService::class);
    $locations = $service->resolverUbicaciones($selection, 'ubicaciones_destino', $service->opcionesUbicaciones());
    $filters = ['fecha_inicio' => '2026-02-02', 'fecha_final' => '2026-02-03', 'ubicaciones_resueltas_origen' => [], 'ubicaciones_resueltas_destino' => $locations];
    $report = $service->obtenerDatos('cobro_pendiente', $filters);

    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$selected->id_cabecera, $cityNull->id_cabecera, $cityZero->id_cabecera])
        ->and((float) $report['total_valor'])->toBe(60.0)
        ->and($report['total_guias'])->toBe(3);

    $this->actingAs($user);
    $pdf = app('dompdf.wrapper');
    Pdf::expects('loadView')
        ->with('reportes.varios.pdf.xpagar', Mockery::on(fn (array $data): bool => $data['total_guias'] === 3 && (float) $data['total_valor'] === 60.0))
        ->andReturnUsing(fn ($view, $data) => $pdf->loadView($view, $data));
    $this->post(route('reports.generar'), [
        'tipo_reporte' => 'cobro_pendiente', 'formato' => 'pdf', 'fecha_inicio' => '2026-02-02',
        'fecha_final' => '2026-02-03', 'ubicaciones_destino' => $selection,
    ])->assertOk()->assertHeader('content-type', 'application/pdf');

    $export = new ReporteGeneralExport($report['guias'], 'Al cobro', ['tipo_reporte' => 'cobro_pendiente'], $report);
    expect($export->collection()->count())->toBe(3)
        ->and((float) $export->collection()->sum('valor_guia'))->toBe(60.0);
});

it('keeps the legacy report filenames and required blocks separate', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    $this->actingAs($user);

    foreach ([
        'cliente_xfacturar' => ['Por-Facturar.pdf', 'nom_remitente'],
        'cliente_xfacturar_canceladas' => ['Por-Facturar-Canceladas.pdf', 'nom_remitente'],
        'cliente_xfacturar_xpagar' => ['Por-Facturar-Por-Pagar.pdf', 'nom_remitente'],
        'cliente_todas_formas_pago' => ['Todas-Formas-Pago.pdf', 'nom_remitente'],
        'cierres_diarios' => ['CierresDiarios.pdf', 'id_users'],
    ] as $type => [$file, $field]) {
        $this->post(route('reports.generar'), [
            'tipo_reporte' => $type, 'formato' => 'pdf', 'fecha_inicio' => '2026-02-02', 'fecha_final' => '2026-02-02',
        ])->assertSessionHasErrors($field);
        expect(app(GuideReportService::class)->definition($type)[1])->toBe($file);
    }
    $this->post(route('reports.generar'), [
        'tipo_reporte' => 'cliente_xfacturar_xpagar_todos', 'formato' => 'pdf', 'fecha_inicio' => '2026-02-02', 'fecha_final' => '2026-02-02',
    ])->assertOk()->assertDownload('Por-Facturar-Por-Pagar-Todos.pdf');
    $this->post(route('reports.generar'), [
        'tipo_reporte' => 'anuladas', 'formato' => 'pdf', 'fecha_inicio' => '2026-02-02', 'fecha_final' => '2026-02-02',
    ])->assertOk()->assertDownload('GuiasAnuladas.pdf');
});

it('filters monthly reports by city only and keeps the legacy Excel names', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $other = $branch->replicate()->fill(['nombre' => 'Otra agencia']);
    $other->save();
    foreach ([$branch, $other] as $i => $destination) {
        createGuideRecord($user, $branch, $reason, $payment, $city, $person, [
            'num_guia' => 940 + $i, 'estado' => '1', 'ciudad_destino' => 'Quito', 'id_sucursal_destino' => $destination->id_sucursal,
        ]);
    }
    $service = app(GuideReportService::class);
    $options = $service->opcionesUbicaciones();
    $selection = $service->resolverUbicaciones([$city->id_ciudad.':'.$branch->id_sucursal], 'ubicaciones_destino', $options);
    $report = $service->obtenerDatos('mensual_envio', [
        'fecha_inicio' => now()->toDateString(), 'fecha_final' => now()->toDateString(),
        'ubicaciones_resueltas_origen' => [], 'ubicaciones_resueltas_destino' => $selection,
    ]);
    expect($report['total_guias'])->toBe(2)
        ->and($service->definition('mensual_envio', 'excel')[1])->toBe('Mensual-Por-Envio.xlsx')
        ->and($service->definition('mensual_ciudad', 'excel')[1])->toBe('Mensual-Por-Envio.xlsx')
        ->and($service->definition('cobro_pendiente', 'excel')[1])->toBe('Por-Pagar.xlsx');
});

it('keeps an arbitrary report date range through Livewire and numbered legacy fields', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    $this->actingAs($user);

    Livewire::test(ReportesManager::class)
        ->set('fecha_final', '2026-12-21')
        ->set('fecha_inicio', '2026-12-01')
        ->set('tipo_reporte', 'anuladas')
        ->assertSet('fecha_inicio', '2026-12-01')
        ->assertSet('fecha_final', '2026-12-21')
        ->call('generar', 'pdf')
        ->assertHasNoErrors()
        ->assertFileDownloaded();

    $pdf = app('dompdf.wrapper');
    Pdf::expects('loadView')
        ->with('reportes.mensual.pdf.anuladas', Mockery::on(fn (array $data): bool => $data['filtros']['fecha_inicio'] === '2026-12-01' && $data['filtros']['fecha_final'] === '2026-12-21'))
        ->andReturnUsing(fn ($view, $data) => $pdf->loadView($view, $data));
    $this->post(route('reports.generar'), [
        'tipo_reporte' => 'anuladas', 'formato' => 'pdf',
        'fecha_inicio' => '2026-12-01', 'fecha_final' => '2026-12-21',
        'fecha_inicio_4' => '2026-12-21', 'fecha_final_4' => '2026-12-22',
    ])->assertOk();
});

it('reconciles legacy manifest text and branch identities without losing or duplicating guides', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $quito, , , $person] = createGuideReferences();
    $tumbaco = $branch->replicate()->fill(['nombre' => 'Agencia Tumbaco']);
    $tumbaco->save();
    $riobamba = Ciudad::query()->create(['descripcion' => 'RIOBAMBA', 'estado' => '1']);
    $riobambaBranch = $branch->replicate()->fill(['id_ciudad' => $riobamba->id_ciudad, 'nombre' => 'Agencia Riobamba']);
    $riobambaBranch->save();
    $riobamba2 = $branch->replicate()->fill(['id_ciudad' => $riobamba->id_ciudad, 'nombre' => 'Agencia Riobamba 2']);
    $riobamba2->save();
    $cuenca = Ciudad::query()->create(['descripcion' => 'CUENCA', 'estado' => '1']);
    $cuencaBranch = $branch->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Agencia Cuenca']);
    $cuencaBranch->save();
    $bodega = $branch->replicate()->fill(['id_ciudad' => $cuenca->id_ciudad, 'nombre' => 'Bodega Cuenca']);
    $bodega->save();
    $loja = Ciudad::query()->create(['descripcion' => 'LOJA', 'estado' => '1']);
    $base = ['estado' => '1', 'fecha_emision' => '2026-12-01 00:00:00', 'valor_guia' => 10];
    $expected = [];
    $add = function (int $number, array $attributes) use ($user, $branch, $reason, $payment, $quito, $person, $base, &$expected): Cabecera {
        $guide = createGuideRecord($user, $branch, $reason, $payment, $quito, $person, array_replace($base, $attributes) + ['num_guia' => $number]);
        $expected[] = $guide->id_cabecera;

        return $guide;
    };
    $first = $add(1501, ['ciudad_origen' => 'TUMBACO', 'id_sucursal' => $tumbaco->id_sucursal, 'ciudad_destino' => 'TUMBACO', 'id_sucursal_destino' => $tumbaco->id_sucursal]);
    $add(1502, ['ciudad_origen' => '  tumbaco  ', 'id_sucursal' => null, 'ciudad_destino' => '  quito - agencia tumbaco  ', 'id_sucursal_destino' => null]);
    $add(1503, ['ciudad_origen' => 'RIOBAMBA', 'id_sucursal' => null, 'ciudad_destino' => 'RIOBAMBA', 'id_sucursal_destino' => null]);
    $add(1504, ['ciudad_origen' => 'RIOBAMBA 2', 'id_sucursal' => $riobamba2->id_sucursal, 'ciudad_destino' => 'RIOBAMBA 2', 'id_sucursal_destino' => $riobamba2->id_sucursal]);
    $add(1505, ['ciudad_origen' => 'CUENCA', 'id_sucursal' => null, 'ciudad_destino' => '  cuenca  ', 'id_sucursal_destino' => null]);
    $add(1506, ['ciudad_origen' => 'BODEGA CUENCA', 'id_sucursal' => $bodega->id_sucursal, 'ciudad_destino' => 'BODEGA CUENCA', 'id_sucursal_destino' => null]);
    $add(1507, ['ciudad_origen' => 'LOJA', 'id_sucursal' => null, 'ciudad_destino' => 'LOJA', 'id_sucursal_destino' => null]);
    $add(1508, ['ciudad_origen' => 'TEXTO DISTINTO', 'id_sucursal' => $tumbaco->id_sucursal, 'ciudad_destino' => 'TEXTO DISTINTO', 'id_sucursal_destino' => $cuencaBranch->id_sucursal, 'fecha_emision' => '2026-12-21 23:59:59']);
    $zero = $add(1509, ['ciudad_origen' => 'CUENCA', 'id_sucursal' => null, 'ciudad_destino' => 'LOJA', 'id_sucursal_destino' => null]);
    $driver = DB::connection()->getDriverName();
    $foreign = $driver === 'sqlite' ? 'PRAGMA defer_foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 0';
    $restore = $driver === 'sqlite' ? 'PRAGMA defer_foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 1';
    DB::statement($foreign);
    try {
        DB::table('cabecera')->where('id_cabecera', $zero->id_cabecera)->update(['id_sucursal' => 0, 'id_sucursal_destino' => 0]);
    } finally {
        DB::statement($restore);
    }
    foreach (range(1, 3) as $i) {
        DB::table('detalle')->insert(['id_cabecera' => $first->id_cabecera, 'cantidad' => $i, 'descripcion' => 'Bulto', 'v_unitario' => 1, 'v_parcial' => $i]);
    }
    $excluded = [
        ['ciudad_origen' => 'RIOBAMBA 2 EXTRA', 'id_sucursal' => null, 'ciudad_destino' => 'AGENCIA RIOBAMBA 2 EXTRA', 'id_sucursal_destino' => null],
        ['ciudad_origen' => 'TUMBACO', 'id_sucursal' => $branch->id_sucursal, 'ciudad_destino' => 'TUMBACO', 'id_sucursal_destino' => $branch->id_sucursal],
        ['ciudad_origen' => 'CUENCA', 'id_sucursal' => $cuencaBranch->id_sucursal, 'ciudad_destino' => 'CUENCA', 'id_sucursal_destino' => $cuencaBranch->id_sucursal, 'estado' => '0'],
        ['ciudad_origen' => 'CUENCA', 'id_sucursal' => $cuencaBranch->id_sucursal, 'ciudad_destino' => 'CUENCA', 'id_sucursal_destino' => $cuencaBranch->id_sucursal],
        ['ciudad_origen' => 'CUENCA', 'id_sucursal' => $cuencaBranch->id_sucursal, 'ciudad_destino' => 'CUENCA', 'id_sucursal_destino' => $cuencaBranch->id_sucursal, 'fecha_emision' => '2026-12-22 00:00:00'],
    ];
    foreach ($excluded as $index => $attributes) {
        $attributes['num_guia'] = 1510 + $index;
        if (isset($attributes['fecha_emision'])) {
            $attributes = array_replace($base, $attributes);
        } else {
            $attributes += $base;
        }
        $guide = createGuideRecord($user, $branch, $reason, $payment, $quito, $person, $attributes);
        if ($index === 3) {
            $guide->delete();
        }
    }
    $service = app(GuideReportService::class);
    $options = $service->opcionesUbicaciones();
    $selection = [$quito->id_ciudad.':'.$tumbaco->id_sucursal, $riobamba->id_ciudad.':'.$riobambaBranch->id_sucursal, $riobamba->id_ciudad.':'.$riobamba2->id_sucursal, $cuenca->id_ciudad.':'.$cuencaBranch->id_sucursal, $cuenca->id_ciudad.':'.$bodega->id_sucursal, $loja->id_ciudad.':0'];
    $filters = ['fecha_inicio' => '2026-12-01', 'fecha_final' => '2026-12-21', 'ubicaciones_resueltas_origen' => [], 'ubicaciones_resueltas_destino' => []];
    $origin = $service->obtenerDatos('manifiesto_origen', array_replace($filters, [
        'ubicaciones_resueltas_origen' => $service->resolverUbicaciones($selection, 'ubicaciones_origen', $options),
    ]));
    $destination = $service->obtenerDatos('manifiesto_destino', array_replace($filters, [
        'ubicaciones_resueltas_destino' => $service->resolverUbicaciones($selection, 'ubicaciones_destino', $options),
    ]));

    expect($origin['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->sort()->values()->all())->toBe($expected)
        ->and($destination['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->sort()->values()->all())->toBe($expected)
        ->and($origin['total_guias'])->toBe(9)
        ->and($destination['total_guias'])->toBe(9)
        ->and($origin['total_bultos'])->toBe(6)
        ->and((float) $origin['total_valor'])->toBe(90.0)
        ->and($origin['guias']->first()->origen_completo)->toBe('Quito - Agencia Tumbaco')
        ->and($origin['guias']->firstWhere('id_cabecera', $zero->id_cabecera)->origen_completo)->toBe('CUENCA - Agencia Cuenca');
});

it('ignores origin filters in a destination manifest when legacy cities are supplied', function () {
    $user = User::factory()->create();
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    $otherBranch = $branch->replicate()->fill(['nombre' => 'Otra agencia']);
    $otherBranch->save();
    $first = createGuideRecord($user, $branch, $reason, $payment, $city, $person, ['num_guia' => 201, 'estado' => '1']);
    $second = createGuideRecord($user, $otherBranch, $reason, $payment, $city, $person, ['num_guia' => 202, 'estado' => '1']);
    $historical = createGuideRecord($user, $otherBranch, $reason, $payment, $city, $person, ['num_guia' => 203, 'ciudad_origen' => 'LOJA', 'estado' => '1']);

    $report = app(GuideReportService::class)->obtenerDatos('manifiesto_destino', [
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
        'ciudad_origen' => [$city->descripcion, 'LOJA'],
        'agencias_origen' => [$branch->id_sucursal],
        'ciudad_destino' => [$city->descripcion],
        'agencias_destino' => [],
    ]);

    expect($report['guias']->pluck('id_cabecera')->map(fn ($id) => (int) $id)->all())
        ->toBe([$first->id_cabecera, $second->id_cabecera, $historical->id_cabecera]);
});

it('rejects manifest agencies outside the selected city and produces a pdf for valid selections', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, ['estado' => '1']);
    $this->actingAs($user);
    $payload = [
        'tipo_reporte' => 'manifiesto_origen',
        'formato' => 'pdf',
        'fecha_inicio' => now()->toDateString(),
        'fecha_final' => now()->toDateString(),
        'ciudad_origen' => ['OTRA'],
        'agencias_origen' => [$branch->id_sucursal],
    ];

    $this->post(route('reports.generar'), $payload)->assertSessionHasErrors('agencias_origen');
    $this->post(route('reports.generar'), array_replace($payload, [
        'ciudad_origen' => ['   '],
        'agencias_origen' => [],
    ]))->assertSessionHasErrors('ciudad_origen.0');
    $payload['ciudad_origen'] = [$city->descripcion];
    $response = $this->post(route('reports.generar'), $payload);
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');

    $report = app(GuideReportService::class)->obtenerDatos('manifiesto_origen', $payload);
    $html = view('reports.pdf.plantilla_maestra', [
        'titulo' => 'Manifiesto',
        'filtros' => $payload + ['agencias_origen_etiquetas' => [$branch->nombre.' - '.$city->descripcion]],
        'tipo' => 'manifiesto_origen',
        ...$report,
    ])->render();
    expect($html)->toContain($branch->nombre.' - '.$city->descripcion);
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
        ->assertViewHas('usuarios', fn ($users): bool => ! collect($users)->contains('id', $inactiveUser->id));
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

it('finds report clients by a short or partial name in the middle', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('reportes.ver', 'web'));
    [$branch, $reason, $payment, $city, , , $person] = createGuideReferences();
    createGuideRecord($user, $branch, $reason, $payment, $city, $person, ['nom_remitente' => 'Empresa Juan Pérez']);
    $this->actingAs($user);

    $this->getJson(route('reports.clientes.buscar', ['term' => 'ju']))
        ->assertOk()
        ->assertJsonPath('results.0.id', 'Empresa Juan Pérez');
    $this->getJson(route('reports.clientes.buscar', ['term' => 'juan']))
        ->assertOk()
        ->assertJsonPath('results.0.text', 'Empresa Juan Pérez');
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

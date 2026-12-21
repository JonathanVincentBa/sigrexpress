<?php

use App\Livewire\Resources\AuditManager;
use App\Models\AuditLog;
use App\Models\Cargo;
use App\Models\Ciudad;
use App\Models\Empresa;
use App\Models\Persona;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function auditRoleUser(string $role = 'Super Admin'): User
{
    return Audit::without(function () use ($role): User {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    });
}

function auditReferences(): array
{
    $company = Empresa::query()->create([
        'razon_social' => 'Empresa auditoría', 'ruc' => '1790000000011', 'direccion' => 'Av. Principal',
        'telefono' => '022000000', 'email' => 'audit@example.test', 'representante' => 'Representante',
        'porcentaje_impuesto' => 15, 'estado' => '1',
    ]);
    $cargo = Cargo::query()->create(['descripcion' => 'Cliente', 'estado' => '1']);

    return [$company, $cargo];
}

it('audits only opted-in tables and excludes technical and secret fields', function () {
    $actor = auditRoleUser();
    [$company, $cargo] = auditReferences();
    $this->actingAs($actor);

    $city = Ciudad::query()->create(['descripcion' => 'QUITO', 'estado' => '1']);
    $branch = Sucursal::query()->create([
        'id_empresa' => $company->id_empresa, 'id_ciudad' => $city->id_ciudad, 'nombre' => 'Agencia',
        'direccion' => 'Centro', 'telefono' => '022000000', 'email' => 'branch@example.test', 'estado' => '1',
    ]);
    $person = Persona::query()->create([
        'id_empresa' => $company->id_empresa, 'id_cargo' => $cargo->id_cargo, 'tipo_persona' => 'C',
        'nombre' => 'Persona', 'direccion' => 'Centro', 'tipo_dni' => 'C', 'num_dni' => '1712345678',
        'telefono' => '0991234567', 'estado' => '1',
    ]);
    $user = User::factory()->create(['remember_token' => 'secret-token']);
    $user->update(['name' => 'Nuevo nombre']);
    $user->update(['password' => 'new-secret']);
    $city->update(['descripcion' => 'AMBATO']);
    DB::table('ciudad')->where('id_ciudad', $city->id_ciudad)->update(['descripcion' => 'SQL DIRECTO']);

    $events = AuditLog::query()->orderBy('id')->get();
    expect($events->pluck('entity')->all())->toBe(['ciudad', 'sucursal', 'persona', 'users', 'users', 'ciudad'])
        ->and($events->pluck('entity_id')->all())->toBe([$city->id_ciudad, $branch->id_sucursal, $person->id_persona, $user->id, $user->id, $city->id_ciudad])
        ->and($events->first()->user_id)->toBe($actor->id)
        ->and($events->first()->actor_name)->toBe($actor->name)
        ->and($events->first()->roles)->toBe(['Super Admin'])
        ->and($events->first()->new_values)->toMatchArray(['descripcion' => 'QUITO'])
        ->and($events->get(3)->new_values)->not->toHaveKeys(['password', 'remember_token', 'created_at', 'updated_at'])
        ->and($events->get(4)->old_values)->toBe(['name' => $events->get(3)->new_values['name']])
        ->and($events->get(4)->new_values)->toBe(['name' => 'Nuevo nombre'])
        ->and($events->last()->old_values)->toBe(['descripcion' => 'QUITO'])
        ->and($events->last()->new_values)->toBe(['descripcion' => 'AMBATO']);
});

it('records deletion and restoration and supports nested pauses and import context', function () {
    $city = Ciudad::query()->create(['descripcion' => 'QUITO', 'estado' => '1']);
    Audit::without(function (): void {
        Ciudad::query()->create(['descripcion' => 'NO AUDITAR', 'estado' => '1']);
        Audit::without(fn () => Ciudad::query()->create(['descripcion' => 'TAMPOCO', 'estado' => '1']));
    });
    Audit::context('import', fn () => Ciudad::query()->create(['descripcion' => 'IMPORTADA', 'estado' => '1']), 'legacy:import');
    $city->delete();
    $city->restore();
    $city->forceDelete();

    $events = AuditLog::query()->where('entity_id', $city->id_ciudad)->orderBy('id')->get();
    expect(AuditLog::query()->count())->toBe(5)
        ->and($events->pluck('action')->all())->toBe(['created', 'deleted', 'restored', 'deleted'])
        ->and($events->get(1)->old_values['deleted_at'])->toBeNull()
        ->and($events->get(1)->new_values['deleted_at'])->not->toBeNull()
        ->and($events->get(2)->old_values['deleted_at'])->not->toBeNull()
        ->and($events->get(2)->new_values)->toBe(['deleted_at' => null])
        ->and($events->last()->new_values)->toBeNull()
        ->and(AuditLog::query()->where('context', 'import')->sole()->command)->toBe('legacy:import');
});

it('can disable auditing globally and identifies Livewire action names without storing parameters', function () {
    config(['audit.enabled' => false]);
    Ciudad::query()->create(['descripcion' => 'DESACTIVADA', 'estado' => '1']);
    config(['audit.enabled' => true]);

    request()->headers->set('referer', 'http://localhost/resources/ciudades?private=value');
    request()->merge(['components' => [[
        'snapshot' => json_encode(['memo' => ['name' => 'resources.ciudad-manager']]),
        'calls' => [['method' => 'save', 'params' => ['private-value']]],
    ]]]);
    Ciudad::query()->create(['descripcion' => 'ACTIVA', 'estado' => '1']);

    $event = AuditLog::query()->sole();
    expect($event->context)->toBe('web')
        ->and($event->route)->toBe('/resources/ciudades')
        ->and($event->action_name)->toBe('resources.ciudad-manager::save')
        ->and(json_encode($event->toArray()))->not->toContain('private');
});

it('filters responsible users and dates and retains actor snapshots when users are deleted', function () {
    $actor = auditRoleUser();
    $target = auditRoleUser('Administrador');
    $this->actingAs($actor);
    $city = Ciudad::query()->create(['descripcion' => 'HOY', 'estado' => '1']);
    $target->delete();
    $this->actingAs($actor);

    $component = Livewire::test(AuditManager::class)
        ->set('entity', 'ciudad')
        ->set('actor', (string) $actor->id)
        ->set('from', today()->toDateString())
        ->set('to', today()->toDateString())
        ->assertSee('#'.$city->id_ciudad);
    $component->call('show', AuditLog::query()->where('entity', 'ciudad')->sole()->id)
        ->assertSee($actor->name);

    $deleted = AuditLog::query()->where('entity', 'users')->where('action', 'deleted')->sole();
    expect($deleted->user_id)->toBe($actor->id)
        ->and($deleted->old_values)->not->toHaveKeys(['password', 'remember_token'])
        ->and(AuditLog::query()->where('entity', 'ciudad')->sole()->entity_id)->toBe($city->id_ciudad);

    $actor->delete();
    expect($deleted->fresh()->user_id)->toBe($actor->id)
        ->and($deleted->fresh()->actor_name)->toBe($actor->name);
});

it('restricts the navigation route and component to the exact super admin role', function () {
    $admin = auditRoleUser('Administrador');
    $this->actingAs($admin);

    expect(Gate::allows('audit.view'))->toBeFalse();
    $this->withoutExceptionHandling();
    expect(fn () => $this->get(route('audit.index')))->toThrow(AuthorizationException::class);
    expect(fn () => app(AuditManager::class)->boot())->toThrow(AuthorizationException::class);
    expect(fn () => app(AuditManager::class)->show(1))->toThrow(AuthorizationException::class);
    $this->withExceptionHandling();

    $super = auditRoleUser();
    $this->actingAs($super);
    expect(Gate::allows('audit.view'))->toBeTrue();
    expect(Route::getRoutes()->getByName('audit.index')->gatherMiddleware())->toContain('can:audit.view');
    Livewire::test(AuditManager::class)->assertSee('Historial de cambios');
});

it('filters events, shows old and new values and confirms exports and retention', function () {
    $super = auditRoleUser();
    $old = Ciudad::query()->create(['descripcion' => 'ANTIGUA', 'estado' => '1']);
    $current = Ciudad::query()->create(['descripcion' => 'ACTUAL', 'estado' => '1']);
    $current->update(['descripcion' => 'MODIFICADA']);
    AuditLog::query()->where('entity_id', $old->id_ciudad)->update(['created_at' => now()->subDays(120)]);
    $this->actingAs($super);

    $component = Livewire::test(AuditManager::class)
        ->set('entity', 'ciudad')
        ->set('action', 'updated')
        ->set('recordId', (string) $current->id_ciudad)
        ->call('show', AuditLog::query()->where('action', 'updated')->sole()->id)
        ->assertSee('ACTUAL')
        ->assertSee('MODIFICADA')
        ->call('closeDetail')
        ->call('openMaintenance', 'export')
        ->set('format', 'json')
        ->call('confirmMaintenance')
        ->assertHasErrors('confirmation')
        ->set('confirmation', 'EXPORTAR')
        ->call('confirmMaintenance')
        ->assertHasNoErrors()
        ->assertFileDownloaded();

    $export = json_decode(base64_decode($component->effects['download']['content']), true, flags: JSON_THROW_ON_ERROR);
    expect($export)->toHaveCount(1)
        ->and($export[0]['old'])->toBe(['descripcion' => 'ACTUAL'])
        ->and($export[0]['new'])->toBe(['descripcion' => 'MODIFICADA']);

    $csv = Livewire::test(AuditManager::class)
        ->set('entity', 'ciudad')
        ->set('action', 'updated')
        ->call('openMaintenance', 'export')
        ->set('format', 'csv')
        ->set('confirmation', 'EXPORTAR')
        ->call('confirmMaintenance')
        ->assertHasNoErrors()
        ->assertFileDownloaded();
    expect(base64_decode($csv->effects['download']['content']))->toContain('tabla,registro_id,accion', 'MODIFICADA');

    Livewire::test(AuditManager::class)
        ->call('openMaintenance', 'purge')
        ->set('cutoff', today()->toDateString())
        ->set('confirmation', 'PURGAR')
        ->call('confirmMaintenance')
        ->assertHasErrors('cutoff')
        ->set('cutoff', today()->subDays(90)->toDateString())
        ->call('confirmMaintenance')
        ->assertHasNoErrors()
        ->assertSee('1 registro(s) purgados.');
    expect(AuditLog::query()->where('entity_id', $old->id_ciudad)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('entity_id', $current->id_ciudad)->exists())->toBeTrue();
});

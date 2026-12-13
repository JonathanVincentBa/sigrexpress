<?php

use App\Livewire\Resources\CabeceraManager;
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

/**
 * @return array{Sucursal, MotivoTraslado, FormasPago, Persona, Ciudad}
 */
function createCabeceraManagerPaymentReferences(string $paymentDescription): array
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
    $payment = FormasPago::query()->create([
        'descripcion' => $paymentDescription,
        'estado' => '1',
    ]);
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
    'other payment methods remain pending' => ['TRANSFERENCIA', 'Pendiente'],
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

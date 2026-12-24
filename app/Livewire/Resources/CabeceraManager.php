<?php

namespace App\Livewire\Resources;

use App\Concerns\NormalizesTextInput;
use App\Concerns\WithSweetAlert;
use App\Models\Cabecera;
use App\Models\Cargo;
use App\Models\Ciudad;
use App\Models\Empresa;
use App\Models\FormasPago;
use App\Models\MotivoTraslado;
use App\Models\Persona;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Guías de Remisión')]
class CabeceraManager extends Component
{
    use NormalizesTextInput, WithPagination, WithSweetAlert;

    public string $search = '';

    /** @var array<string, mixed> */
    public array $formData = [];

    /** @var array<int, array{id_detalle: int|string|null, cantidad: int|string, descripcion: string, v_unitario: int|float|string}> */
    public array $detalles = [];

    public string $clientSearch = '';

    /** @var array<string, mixed> */
    public array $quickCustomer = [];

    public bool $showModal = false;

    public bool $showDeleteModal = false;

    public bool $showDetailDeleteModal = false;

    public bool $showQuickCustomerModal = false;

    public bool $isEditing = false;

    public bool $isViewing = false;

    public ?int $selectedId = null;

    public ?int $deleteId = null;

    public string $deleteLabel = '';

    public ?int $detailDeleteIndex = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFormData(mixed $value, string $key): void
    {
        if (in_array($key, ['fecha_anulacion', 'fecha_cancelacion'], true)) {
            unset($this->formData[$key]);

            return;
        }
        if ($this->isEditing && $this->currentUser()?->isSecretary() && ! in_array($key, ['ciudad_destino', 'id_sucursal_destino'], true)) {
            return;
        }
        if ($key === 'id_sucursal' && ! $this->originIsRestricted()) {
            $this->formData['ciudad_origen'] = $this->branchCity($value);
        }

        if ($key === 'ciudad_destino') {
            $destinationCity = $this->branchCity($this->formData['id_sucursal_destino'] ?? null);
            if ($destinationCity === '' || Str::ascii(Str::upper($destinationCity)) !== Str::ascii(Str::upper((string) $value))) {
                $this->formData['id_sucursal_destino'] = '';
            }
            $branches = Sucursal::activeForCity((string) $value)->limit(2)->get(['id_sucursal']);
            if ($branches->count() === 1 && empty($this->formData['id_sucursal_destino'])) {
                $this->formData['id_sucursal_destino'] = (string) $branches->sole()->id_sucursal;
            }
            $this->resetValidation('formData.id_sucursal_destino');
        }
        if ($key === 'id_sucursal_destino') {
            $this->resetValidation('formData.id_sucursal_destino');
        }

        if ($key === 'id_forma_pago') {
            $this->formData['banco'] = '';
            $this->formData['numero_comprobante'] = '';
        }
    }

    private function branchCity(mixed $branchId): string
    {
        if (! $branchId) {
            return '';
        }

        $branch = Sucursal::withoutGlobalScope(AssignedBranchScope::class)
            ->with('ciudad')
            ->find($branchId);

        return $branch?->ciudad?->descripcion ?? '';
    }

    private function originIsRestricted(): bool
    {
        $user = $this->currentUser();

        return $user !== null && ($user->isBranchRestricted() || (! $user->isAdministrator() && $user->canManageGuidesAcrossBranches()));
    }

    private function requiresBankDetails(?FormasPago $payment): bool
    {
        $description = Str::upper(Str::ascii($payment?->descripcion ?? ''));

        return str_contains($description, 'TRANSFERENCIA') || str_contains($description, 'DEPOSITO') || str_contains($description, 'DPTO');
    }

    private function isConfirmedPayment(?FormasPago $payment): bool
    {
        $description = Str::upper(Str::ascii($payment?->descripcion ?? ''));

        return $this->requiresBankDetails($payment)
            && ! str_contains($description, 'PENDIENTE')
            && ! str_contains($description, 'POR COBRAR');
    }

    public function updatedClientSearch(): void
    {
        if (empty($this->formData['id_persona'])) {
            return;
        }

        $this->formData['id_persona'] = '';
        $this->formData['nom_remitente'] = '';
        $this->formData['dni_remitente'] = '';
        $this->formData['direccion_remitente'] = '';
        $this->formData['fono_remitente'] = '';
    }

    public function create(): void
    {
        abort_if($this->isCajaContext(), 403);
        $this->selectedId = null;
        $this->isEditing = false;
        $this->isViewing = false;
        $this->formData = $this->defaultFormData();
        $this->detalles = [$this->emptyDetail()];
        $this->clientSearch = '';
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        abort_if($this->currentUser()?->isDigitador(), 403);
        if ($this->isCajaContext()) {
            abort_unless($this->currentUser()?->can('cajas.gestionar'), 403);
        }
        $this->loadGuide($id);
        $this->isEditing = true;
        $this->isViewing = false;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function closeGuideForm(): void
    {
        $this->showModal = false;
    }

    protected function isCajaContext(): bool
    {
        return false;
    }

    public function view(int $id): void
    {
        if ($this->isCajaContext()) {
            abort_unless($this->currentUser()?->can('cajas.gestionar'), 403);
        }
        $this->loadGuide($id);
        $this->isEditing = true;
        $this->isViewing = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function addDetail(): void
    {
        abort_if($this->isEditing && $this->currentUser()?->isSecretary(), 403);
        $this->detalles[] = $this->emptyDetail();
    }

    public function prepareRemoveDetail(int $index): void
    {
        abort_if($this->isEditing && $this->currentUser()?->isSecretary(), 403);
        if (array_key_exists($index, $this->detalles)) {
            $this->detailDeleteIndex = $index;
            $this->showDetailDeleteModal = true;
        }
    }

    public function confirmRemoveDetail(): void
    {
        abort_if($this->isEditing && $this->currentUser()?->isSecretary(), 403);
        if ($this->detailDeleteIndex === null || ! array_key_exists($this->detailDeleteIndex, $this->detalles)) {
            $this->alertError('No se pudo quitar la línea', 'Selecciona un detalle válido e inténtalo nuevamente.');

            return;
        }

        unset($this->detalles[$this->detailDeleteIndex]);
        $this->detalles = array_values($this->detalles);
        $this->detailDeleteIndex = null;
        $this->showDetailDeleteModal = false;
    }

    public function selectClient(int $id): void
    {
        abort_if($this->isCajaContext() && $this->currentUser()?->isSecretary(), 403);
        $person = Persona::query()
            ->where('tipo_persona', 'C')
            ->where('estado', '1')
            ->findOrFail($id);
        $this->formData['id_persona'] = $person->id_persona;
        $this->clientSearch = "{$person->nombre} · {$person->num_dni}";
        $this->formData['nom_remitente'] = mb_substr($person->nombre, 0, 50);
        $this->formData['dni_remitente'] = $person->num_dni;
        $this->formData['direccion_remitente'] = mb_substr($person->direccion, 0, 100);
        $this->formData['fono_remitente'] = $person->telefono;
    }

    public function clearClient(): void
    {
        abort_if($this->isCajaContext() && $this->currentUser()?->isSecretary(), 403);
        $this->formData['id_persona'] = '';
        $this->formData['nom_remitente'] = '';
        $this->formData['dni_remitente'] = '';
        $this->formData['direccion_remitente'] = '';
        $this->formData['fono_remitente'] = '';
        $this->clientSearch = '';
    }

    public function openQuickCustomerModal(?string $search = null): void
    {
        abort_if($this->isCajaContext() && $this->currentUser()?->isSecretary(), 403);
        $search = trim($search ?? $this->clientSearch);
        $this->clearClient();
        $this->clientSearch = $search;
        $isIdentification = preg_match('/^\d+$/', $search) === 1;
        $this->quickCustomer = [
            'id_empresa' => (string) (Empresa::query()->where('estado', '1')->value('id_empresa') ?? ''),
            'id_cargo' => (string) (Cargo::query()->where('estado', '1')->value('id_cargo') ?? ''),
            'nombre' => $isIdentification ? '' : $search,
            'tipo_dni' => strlen($search) >= 13 ? 'R' : 'C',
            'num_dni' => $isIdentification ? $search : '',
            'direccion' => '',
            'telefono' => '',
        ];
        $this->resetValidation();
        $this->showQuickCustomerModal = true;
    }

    public function saveQuickCustomer(): void
    {
        abort_if($this->isCajaContext() && $this->currentUser()?->isSecretary(), 403);
        $this->quickCustomer = $this->normalizeTextValues($this->quickCustomer);

        $validated = $this->validate([
            'quickCustomer.id_empresa' => ['required', 'exists:empresa,id_empresa'],
            'quickCustomer.id_cargo' => ['required', 'exists:cargo,id_cargo'],
            'quickCustomer.nombre' => ['required', 'string', 'max:100'],
            'quickCustomer.tipo_dni' => ['required', 'in:C,R,P'],
            'quickCustomer.num_dni' => ['required', 'string', 'max:20', Rule::unique('persona', 'num_dni')],
            'quickCustomer.direccion' => ['required', 'string', 'max:500'],
            'quickCustomer.telefono' => ['required', 'string', 'max:20'],
        ]);

        $customer = Persona::query()->create([
            ...$validated['quickCustomer'],
            'tipo_persona' => 'C',
            'estado' => '1',
        ]);

        $this->selectClient($customer->id_persona);
        $this->showQuickCustomerModal = false;
        $this->alertToast('Cliente creado y seleccionado en la guía.');
    }

    public function save(): void
    {
        $currentUser = $this->currentUser();
        if ($this->isCajaContext()) {
            abort_unless($currentUser?->can('cajas.gestionar'), 403);
        }
        abort_if($currentUser?->isDigitador() && ($this->isEditing || $this->selectedId !== null), 403);
        abort_if($this->isViewing, 403);
        unset($this->formData['fecha_anulacion'], $this->formData['fecha_cancelacion']);
        $currentUserId = Auth::id();
        $guide = $this->isEditing ? Cabecera::query()->forGuideManagement($currentUser)->findOrFail($this->selectedId) : null;
        if ($this->isCajaContext() && $guide) {
            $this->formData['nom_destinatario'] = $guide->nom_destinatario;
        }
        if ($guide && $currentUser?->isSecretary()) {
            $this->saveSecretaryChanges($guide);

            return;
        }

        $destinationCity = trim((string) ($this->formData['ciudad_destino'] ?? ''));
        $this->formData = $this->normalizeTextValues($this->formData);
        $this->formData['ciudad_destino'] = $destinationCity;
        $this->detalles = $this->normalizeTextValues($this->detalles);

        if ($this->originIsRestricted()) {
            $submittedBranch = (int) ($this->formData['id_sucursal'] ?? 0);
            $originBranch = $guide?->id_sucursal ?? $currentUser->id_sucursal;
            abort_if($submittedBranch && $submittedBranch !== (int) $originBranch, 403);
            $this->formData['id_sucursal'] = $originBranch;
        }

        $originBranch = $this->formData['id_sucursal'] ?? null;
        $this->formData['ciudad_origen'] = $this->branchCity($originBranch);
        if ($guide && empty($guide->id_sucursal) && empty($originBranch)) {
            $this->formData['id_sucursal'] = null;
            $this->formData['ciudad_origen'] = $guide->ciudad_origen;
        }
        if ($guide && empty($guide->id_persona) && empty($this->formData['id_persona'])) {
            $this->formData['id_persona'] = null;
        }
        $this->formData['id_sucursal_destino'] = ($this->formData['id_sucursal_destino'] ?? null) ?: null;
        $paymentMethod = FormasPago::withTrashed()->find($this->formData['id_forma_pago'] ?? null);
        $requiresBankDetails = $this->requiresBankDetails($paymentMethod);

        if (! $requiresBankDetails) {
            unset($this->formData['banco'], $this->formData['numero_comprobante']);
        }

        if (trim((string) ($this->formData['num_guia_trans'] ?? '')) === '') {
            $this->formData['num_guia_trans'] = null;
        }

        $validated = $this->validate([
            'formData.id_sucursal' => [$guide && empty($guide->id_sucursal) ? 'nullable' : 'required', 'exists:sucursal,id_sucursal'],
            'formData.id_sucursal_destino' => ['nullable', 'exists:sucursal,id_sucursal'],
            'formData.banco' => [Rule::excludeUnless($requiresBankDetails), 'required', 'string', 'max:100'],
            'formData.numero_comprobante' => [Rule::excludeUnless($requiresBankDetails), 'required', 'string', 'max:100'],
            'formData.id_motivo_traslado' => ['required', 'exists:motivo_traslado,id_motivo_traslado'],
            'formData.id_forma_pago' => ['required', 'exists:formas_pago,id_formas_pago'],
            'formData.id_persona' => [
                $guide && empty($guide->id_persona) ? 'nullable' : 'required',
                Rule::exists('persona', 'id_persona')->where(fn ($query) => $query->where('tipo_persona', 'C')),
            ],
            'formData.ciudad_origen' => ['required', 'string', 'max:50'],
            'formData.ciudad_destino' => ['required', 'string', 'max:50'],
            'formData.nom_remitente' => ['required', 'string', 'max:50'],
            'formData.dni_remitente' => ['required', 'string', 'max:20'],
            'formData.direccion_remitente' => ['required', 'string', 'max:100'],
            'formData.fono_remitente' => ['required', 'string', 'max:20'],
            'formData.nom_destinatario' => ['required', 'string', 'max:50'],
            'formData.dni_destinatario' => ['nullable', 'string', 'max:20'],
            'formData.direccion_destinatario' => ['nullable', 'string', 'max:100'],
            'formData.fono_destinatario' => ['nullable', 'string', 'max:20'],
            'formData.num_guia' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('cabecera', 'num_guia')->ignore($this->selectedId, 'id_cabecera'),
            ],
            'formData.num_guia_trans' => ['nullable', 'integer', 'min:0'],
            'formData.fecha_emision' => ['required', 'date'],
            'formData.fecha_recepcion' => ['nullable', 'date'],
            'formData.guia_rem_cliente' => ['nullable', 'string', 'max:45'],
            'formData.factura_cliente' => ['nullable', 'string', 'max:45'],
            'formData.recargo' => ['nullable', 'numeric', 'min:0'],
            'formData.prima' => ['nullable', 'numeric', 'min:0'],
            'formData.nombre_recibe' => ['nullable', 'string', 'max:45'],
            'formData.dni_recibe' => ['nullable', 'string', 'max:45'],
            'formData.estatus_entrega' => ['nullable', 'string', 'max:1'],
            'formData.estado' => ['required', 'in:0,1'],
            'formData.nota' => ['nullable', 'string'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.id_detalle' => ['nullable', 'integer'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1'],
            'detalles.*.descripcion' => ['required', 'string', 'max:100'],
            'detalles.*.v_unitario' => ['required', 'numeric', 'min:0'],
        ]);
        $validated['formData']['id_sucursal_destino'] = $this->validateDestinationAgency(
            $validated['formData']['ciudad_destino'],
            $validated['formData']['id_sucursal_destino'],
            'formData.id_sucursal_destino',
        );

        DB::transaction(function () use ($validated, $currentUser, $currentUserId, $requiresBankDetails, $paymentMethod, $guide): void {
            $guideData = $validated['formData'];
            if (! $requiresBankDetails) {
                unset($guideData['banco'], $guideData['numero_comprobante']);
            }
            if ($this->isCajaContext() && $guide) {
                $guideData['nom_destinatario'] = $guide->nom_destinatario;
            }
            $guideData['ciudad_origen'] = mb_strtoupper($guideData['ciudad_origen']);
            if (! $this->isCajaContext()) {
                $guideData['ciudad_destino'] = mb_strtoupper($guideData['ciudad_destino']);
            }

            $rawTrans = trim((string) ($guideData['num_guia_trans'] ?? ''));
            $guideData['num_guia_trans'] = $rawTrans !== '' ? (int) $rawTrans : null;

            $calculatedFlete = round(
                collect($validated['detalles'])->sum(
                    fn ($line) => round(
                        (int) ($line['cantidad'] ?? 0) * round((float) ($line['v_unitario'] ?? 0), 2),
                        2,
                    ),
                ),
                2,
            );

            $recargo = ($guideData['recargo'] !== '' && $guideData['recargo'] !== null) ? (float) $guideData['recargo'] : 0.0;
            $prima = ($guideData['prima'] !== '' && $guideData['prima'] !== null) ? (float) $guideData['prima'] : 0.0;

            $guideData['flete'] = $calculatedFlete;
            $guideData['recargo'] = round($recargo, 2);
            $guideData['prima'] = round($prima, 2);
            $samePayment = $guide !== null && (string) $guide->id_forma_pago === (string) $guideData['id_forma_pago'];
            $guideData['estatus_cobro'] = $samePayment && $guide->estatus_cobro !== null && $guide->estatus_cobro !== ''
                ? $guide->estatus_cobro
                : ($this->isConfirmedPayment($paymentMethod) || str_contains(
                    mb_strtoupper(trim($paymentMethod->descripcion)),
                    'EFECTIVO',
                ) ? 'Cancelado' : 'Pendiente');

            if ($guide === null && $guideData['estatus_cobro'] === 'Cancelado') {
                $guideData['fecha_cancelacion'] = now('America/Guayaquil');
            } elseif ($guide !== null && $guide->estatus_cobro !== $guideData['estatus_cobro']) {
                $guideData['fecha_cancelacion'] = $guideData['estatus_cobro'] === 'Cancelado'
                    ? now('America/Guayaquil')
                    : null;
            }

            $guideData['fecha_recepcion'] = $guideData['fecha_recepcion'] ?: null;
            $guideData['valor_guia'] = round(
                $calculatedFlete + $recargo + $prima,
                2,
            );
            if (! $this->isEditing) {
                $guideData['id_users'] = $currentUserId;
            }
            $guideData['id_users_update'] = $this->isEditing
                ? ($guide?->estatus_cobro === 'Cancelado' && $guideData['estatus_cobro'] === 'Cancelado'
                    ? $guide->id_users_update
                    : $currentUserId)
                : null;

            if ($this->isEditing) {
                $guide = $guide ?? Cabecera::query()->forGuideManagement($currentUser)->findOrFail($this->selectedId);
            } else {
                $guide = new Cabecera;
            }

            $guide->fill($guideData);
            if (! $this->isEditing && in_array((int) $guide->id_forma_pago, [1, 4], true)) {
                $guide->created_at = $guide->freshTimestamp();
                $guide->fecha_cancelacion = $guide->created_at;
            }
            $guide->save();

            $retainedDetailIds = [];

            foreach ($validated['detalles'] as $line) {
                $unitValue = round((float) $line['v_unitario'], 2);

                $detailData = [
                    'cantidad' => (int) $line['cantidad'],
                    'descripcion' => $line['descripcion'],
                    'v_unitario' => $unitValue,
                    'v_parcial' => round((int) $line['cantidad'] * $unitValue, 2),
                ];

                if (! empty($line['id_detalle'])) {
                    $detail = $guide->detalles()->forGuideManagement($currentUser)->whereKey($line['id_detalle'])->firstOrFail();
                    $detail->update($detailData);
                    $retainedDetailIds[] = $detail->id_detalle;

                    continue;
                }

                $detail = $guide->detalles()->create($detailData);
                $retainedDetailIds[] = $detail->id_detalle;
            }

            $guide->detalles()->forGuideManagement($currentUser)->whereNotIn('id_detalle', $retainedDetailIds)->delete();
        });

        $this->showModal = false;
        $this->alertSuccess();
    }

    private function saveSecretaryChanges(Cabecera $guide): void
    {
        $destination = trim((string) ($this->formData['ciudad_destino'] ?? ''));
        $branch = $this->formData['id_sucursal_destino'] ?? null;
        $branch = $branch === '' ? null : $branch;
        $lines = $this->detalles;
        $originalDetails = $guide->detalles()->forGuideManagement($this->currentUser())->get()->keyBy('id_detalle');
        $ids = [];
        foreach ($lines as $line) {
            $id = (int) ($line['id_detalle'] ?? 0);
            if (! $originalDetails->has($id) || in_array($id, $ids, true)) {
                abort(403, 'No puedes agregar ni quitar líneas de la guía.');
            }
            $ids[] = $id;
            $original = $originalDetails->get($id);
            if ((string) ($line['descripcion'] ?? '') !== (string) $original->descripcion) {
                abort(403, 'No puedes modificar la descripción de las líneas.');
            }
        }
        if (count($ids) !== $originalDetails->count()) {
            abort(403, 'No puedes quitar líneas de la guía.');
        }
        $branch = $this->validateDestinationAgency($destination, $branch, 'formData.id_sucursal_destino');
        $this->formData['ciudad_destino'] = $destination;
        $this->formData['id_sucursal_destino'] = $branch;
        $data = $this->validate([
            'formData.ciudad_destino' => ['required', 'string', 'max:50'],
            'formData.id_sucursal_destino' => ['nullable', 'integer', 'exists:sucursal,id_sucursal'],
            'detalles' => ['array'],
            'detalles.*.id_detalle' => ['required', 'integer'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1'],
            'detalles.*.v_unitario' => ['required', 'numeric', 'min:0'],
        ]);
        DB::transaction(function () use ($guide, $data, $originalDetails): void {
            $guide->update(['ciudad_destino' => $data['formData']['ciudad_destino'], 'id_sucursal_destino' => $data['formData']['id_sucursal_destino']]);
            $flete = 0.0;
            foreach ($data['detalles'] as $line) {
                $original = $originalDetails->get((int) $line['id_detalle']);
                $unit = round((float) $line['v_unitario'], 2);
                $total = round((int) $line['cantidad'] * $unit, 2);
                $original->update(['cantidad' => (int) $line['cantidad'], 'v_unitario' => $unit, 'v_parcial' => $total]);
                $flete += $total;
            }
            $guide->update([
                'flete' => round($flete, 2),
                'valor_guia' => round($flete + (float) ($guide->recargo ?? 0) + (float) ($guide->prima ?? 0), 2),
            ]);
        });
        $this->showModal = false;
        $this->alertSuccess();
    }

    protected function validateDestinationAgency(?string $city, mixed $branch, string $field): ?int
    {
        $branches = Sucursal::activeForCity($city)->pluck('id_sucursal');
        $branch = $branch === '' || $branch === null ? null : $branch;
        if ($branch !== null && (! ctype_digit((string) $branch) || ! $branches->contains(fn ($id): bool => (string) $id === (string) $branch))) {
            throw ValidationException::withMessages([$field => 'La agencia debe estar activa y pertenecer a la ciudad de destino seleccionada.']);
        }
        if ($branch === null && $branches->isNotEmpty()) {
            throw ValidationException::withMessages([$field => 'Selecciona una agencia de destino; esta ciudad tiene agencias activas.']);
        }

        return $branch === null ? null : (int) $branch;
    }

    public function prepareDelete(int $id): void
    {
        abort_if($this->currentUser()?->isDigitador(), 403);
        $currentUser = $this->currentUser();
        $guide = Cabecera::query()->findOrFail($id);

        if ($currentUser?->isBranchRestricted() && (int) $guide->id_sucursal !== (int) $currentUser->id_sucursal) {
            abort(403, 'No tienes autorización para eliminar guías de otra sucursal.');
        }

        $this->deleteId = $id;
        $this->deleteLabel = (string) $guide->num_guia;
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        abort_if($this->currentUser()?->isDigitador(), 403);
        if ($this->deleteId === null) {
            $this->alertError('No se pudo eliminar', 'Selecciona una guía válida e inténtalo nuevamente.');

            return;
        }

        $currentUser = $this->currentUser();
        $guide = Cabecera::query()->findOrFail($this->deleteId);

        if ($currentUser?->isBranchRestricted() && (int) $guide->id_sucursal !== (int) $currentUser->id_sucursal) {
            abort(403, 'No tienes autorización para eliminar guías de otra sucursal.');
        }

        $guide->delete();
        $this->showDeleteModal = false;
        $this->deleteId = null;
        $this->deleteLabel = '';
        $this->alertToast('Guía eliminada correctamente.');
    }

    public function render()
    {
        $search = trim($this->search);

        return view('livewire.resources.cabecera-manager', [
            ...$this->guideFormViewData(),
            'guides' => Cabecera::query()
                ->forGuideManagement($this->currentUser())
                ->with(['persona', 'sucursal' => fn ($query) => $query->withoutGlobalScope(AssignedBranchScope::class)->with('ciudad'), 'sucursalDestino' => fn ($query) => $query->withoutGlobalScope(AssignedBranchScope::class)->with('ciudad')])
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('num_guia', 'like', "%{$search}%")
                            ->orWhere('nom_remitente', 'like', "%{$search}%")
                            ->orWhere('nom_destinatario', 'like', "%{$search}%")
                            ->orWhereHas('persona', fn ($personQuery) => $personQuery->where('nombre', 'like', "%{$search}%")->orWhere('num_dni', 'like', "%{$search}%"));
                    });
                })
                ->latest('id_cabecera')
                ->paginate(10),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function guideFormViewData(): array
    {
        $clientSearchTerm = trim($this->clientSearch);
        $shouldSearchClients = $this->showModal
            && ! $this->isViewing
            && ! $this->showQuickCustomerModal
            && empty($this->formData['id_persona'])
            && mb_strlen($clientSearchTerm) >= 2;
        $clientResults = collect();
        $destinationCity = trim((string) ($this->formData['ciudad_destino'] ?? ''));

        if ($shouldSearchClients) {
            $clientResults = Persona::query()
                ->select(['id_persona', 'nombre', 'num_dni'])
                ->where('tipo_persona', 'C')
                ->where('estado', '1')
                ->where(function ($query) use ($clientSearchTerm): void {
                    $query->where('nombre', 'like', "%{$clientSearchTerm}%")
                        ->orWhere('num_dni', 'like', "%{$clientSearchTerm}%");
                })
                ->orderBy('nombre')
                ->limit(20)
                ->get();
        }

        return [
            'clientResults' => $clientResults,
            'showNoClientResults' => $shouldSearchClients && $clientResults->isEmpty(),
            'sucursales' => Sucursal::query()
                ->when($this->currentUser()?->canManageGuidesAcrossBranches() && ! $this->currentUser()?->isAdministrator(), function ($query): void {
                    $query->withoutGlobalScope(AssignedBranchScope::class)
                        ->where(fn ($query) => $query->where('id_sucursal', $this->currentUser()?->id_sucursal)
                            ->orWhere('id_sucursal', $this->formData['id_sucursal'] ?? 0));
                })
                ->with([
                    'empresa' => fn ($query) => $query->withTrashed(),
                    'ciudad' => fn ($query) => $query->withTrashed(),
                ])
                ->orderBy('id_sucursal')
                ->get(),
            'sucursalesDestino' => $destinationCity === ''
                ? collect()
                : Sucursal::activeForCity($destinationCity)
                    ->with('ciudad')
                    ->orderBy('nombre')
                    ->get(),
            'cajaContext' => $this->isCajaContext(),
            'requiresBankDetails' => $this->requiresBankDetails(FormasPago::withTrashed()->find($this->formData['id_forma_pago'] ?? null)),
            'motivos' => MotivoTraslado::query()->orderBy('descripcion')->get(),
            'formasPago' => FormasPago::query()->orderBy('descripcion')->get(),
            'ciudades' => Ciudad::query()->orderBy('descripcion')->get(),
            'empresas' => $this->showQuickCustomerModal
                ? Empresa::query()->where('estado', '1')->orderBy('razon_social')->get()
                : collect(),
            'cargos' => $this->showQuickCustomerModal
                ? Cargo::query()->where('estado', '1')->orderBy('descripcion')->get()
                : collect(),
        ];
    }

    protected function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultFormData(): array
    {
        $currentUser = $this->currentUser();
        $defaultBranchId = $this->originIsRestricted()
            ? (string) $currentUser->id_sucursal
            : '';

        return [
            'id_sucursal' => $defaultBranchId,
            'id_sucursal_destino' => '',
            'banco' => '',
            'numero_comprobante' => '',
            'id_motivo_traslado' => '',
            'id_forma_pago' => '',
            'id_persona' => '',
            'ciudad_origen' => $this->branchCity($defaultBranchId),
            'ciudad_destino' => '',
            'nom_remitente' => '',
            'dni_remitente' => '',
            'direccion_remitente' => '',
            'fono_remitente' => '',
            'nom_destinatario' => '',
            'dni_destinatario' => '',
            'direccion_destinatario' => '',
            'fono_destinatario' => '',
            'num_guia' => '',
            'num_guia_trans' => '',
            'fecha_emision' => now()->format('Y-m-d\TH:i'),
            'fecha_recepcion' => '',
            'guia_rem_cliente' => '',
            'factura_cliente' => '',
            'recargo' => '0.00',
            'prima' => '0.00',
            'nombre_recibe' => '',
            'dni_recibe' => '',
            'estatus_entrega' => '',
            'estatus_cobro' => '',
            'estado' => '1',
            'nota' => '',
        ];
    }

    /**
     * @return array{id_detalle: null, cantidad: int|string, descripcion: string, v_unitario: int|float|string}
     */
    private function emptyDetail(): array
    {
        return [
            'id_detalle' => null,
            'cantidad' => '',
            'descripcion' => '',
            'v_unitario' => '',
        ];
    }

    private function loadGuide(int $id): void
    {
        $currentUser = $this->currentUser();
        $guide = Cabecera::query()
            ->forGuideManagement($currentUser)
            ->with(['persona' => fn ($query) => $query->withTrashed(), 'sucursalDestino.ciudad', 'formaPago', 'detalles' => fn ($query) => $query->forGuideManagement($currentUser)])
            ->findOrFail($id);

        $this->selectedId = $guide->id_cabecera;
        $this->formData = $guide->only(array_keys($this->defaultFormData()));
        if (! $this->requiresBankDetails($guide->formaPago)) {
            $this->formData['banco'] = '';
            $this->formData['numero_comprobante'] = '';
        }
        foreach (['ciudad_origen', 'ciudad_destino'] as $field) {
            $storedCity = mb_strtoupper((string) $this->formData[$field]);
            $this->formData[$field] = Ciudad::query()->get(['descripcion'])
                ->first(fn (Ciudad $city): bool => mb_strtoupper($city->descripcion) === $storedCity)?->descripcion
                ?? $this->formData[$field];
        }
        if ($guide->sucursalDestino?->ciudad && Str::ascii(Str::upper($guide->sucursalDestino->ciudad->descripcion)) !== Str::ascii(Str::upper((string) $this->formData['ciudad_destino']))) {
            $this->formData['ciudad_destino'] = $guide->sucursalDestino->ciudad->descripcion;
        }
        if ($guide->id_sucursal_destino && ! Sucursal::activeForCity((string) $this->formData['ciudad_destino'])->whereKey($guide->id_sucursal_destino)->exists()) {
            $this->formData['id_sucursal_destino'] = '';
        }
        if (empty($this->formData['id_sucursal_destino'])) {
            $branches = Sucursal::activeForCity((string) $this->formData['ciudad_destino'])->limit(2)->get(['id_sucursal']);
            if ($branches->count() === 1) {
                $this->formData['id_sucursal_destino'] = (string) $branches->sole()->id_sucursal;
            }
        }
        $this->formData['fecha_emision'] = $guide->fecha_emision->format('Y-m-d\TH:i');
        $this->formData['fecha_recepcion'] = $guide->fecha_recepcion?->format('Y-m-d\TH:i') ?? '';
        $this->clientSearch = $guide->persona ? "{$guide->persona->nombre} · {$guide->persona->num_dni}" : (string) $guide->nom_remitente;
        $this->detalles = $guide->detalles->map(fn ($detail) => [
            'id_detalle' => $detail->id_detalle,
            'cantidad' => $detail->cantidad,
            'descripcion' => $detail->descripcion,
            'v_unitario' => $detail->v_unitario,
        ])->all();

        if ($this->detalles === []) {
            $this->detalles = [$this->emptyDetail()];
        }
    }
}

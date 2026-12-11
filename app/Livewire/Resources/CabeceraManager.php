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
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    public function updatedClientSearch(): void
    {
        if ($this->clientSearch !== '') {
            $this->formData['id_persona'] = '';
        }
    }

    public function create(): void
    {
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
        $this->loadGuide($id);
        $this->isEditing = true;
        $this->isViewing = false;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function view(int $id): void
    {
        $this->loadGuide($id);
        $this->isEditing = true;
        $this->isViewing = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function addDetail(): void
    {
        $this->detalles[] = $this->emptyDetail();
    }

    public function prepareRemoveDetail(int $index): void
    {
        if (array_key_exists($index, $this->detalles)) {
            $this->detailDeleteIndex = $index;
            $this->showDetailDeleteModal = true;
        }
    }

    public function confirmRemoveDetail(): void
    {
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
        $person = Persona::query()
            ->where('tipo_persona', 'C')
            ->findOrFail($id);
        $this->formData['id_persona'] = $person->id_persona;
        $this->clientSearch = "{$person->nombre} · {$person->num_dni}";
        $this->formData['nom_remitente'] = mb_substr($person->nombre, 0, 50);
        $this->formData['dni_remitente'] = $person->num_dni;
        $this->formData['direccion_remitente'] = mb_substr($person->direccion, 0, 100);
        $this->formData['fono_remitente'] = $person->telefono;
    }

    public function openQuickCustomerModal(): void
    {
        if (trim($this->clientSearch) === '') {
            $this->alertWarning('Falta el dato de búsqueda', 'Escribe un nombre o identificación para iniciar el registro rápido.');

            return;
        }

        $search = trim($this->clientSearch);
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
        $currentUserId = Auth::id();

        $this->formData = $this->normalizeTextValues($this->formData);
        $this->detalles = $this->normalizeTextValues($this->detalles);

        if (trim((string) ($this->formData['num_guia_trans'] ?? '')) === '') {
            $this->formData['num_guia_trans'] = null;
        }

        $validated = $this->validate([
            'formData.id_sucursal' => ['required', 'exists:sucursal,id_sucursal'],
            'formData.id_motivo_traslado' => ['required', 'exists:motivo_traslado,id_motivo_traslado'],
            'formData.id_forma_pago' => ['required', 'exists:formas_pago,id_formas_pago'],
            'formData.id_persona' => [
                'required',
                Rule::exists('persona', 'id_persona')->where(fn($query) => $query->where('tipo_persona', 'C')),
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
<<<<<<< HEAD
            'formData.num_guia_trans' => ['nullable', 'integer', 'min:0'],
=======
            'formData.num_guia_trans' => ['nullable', 'string', 'max:50'],
>>>>>>> 97e2d4eba8fe5bf7f7ac73606914961f3d489531
            'formData.fecha_emision' => ['required', 'date'],
            'formData.fecha_recepcion' => ['nullable', 'date'],
            'formData.fecha_cancelacion' => ['nullable', 'date'],
            'formData.guia_rem_cliente' => ['nullable', 'string', 'max:45'],
            'formData.factura_cliente' => ['nullable', 'string', 'max:45'],
<<<<<<< HEAD
=======
            'formData.flete' => ['nullable', 'numeric', 'min:0'],
>>>>>>> 97e2d4eba8fe5bf7f7ac73606914961f3d489531
            'formData.recargo' => ['nullable', 'numeric', 'min:0'],
            'formData.prima' => ['nullable', 'numeric', 'min:0'],
            'formData.nombre_recibe' => ['nullable', 'string', 'max:45'],
            'formData.dni_recibe' => ['nullable', 'string', 'max:45'],
            'formData.estatus_entrega' => ['nullable', 'string', 'max:1'],
            'formData.estatus_cobro' => ['nullable', 'string', 'max:20'],
            'formData.estado' => ['required', 'in:0,1'],
            'formData.nota' => ['nullable', 'string'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.id_detalle' => ['nullable', 'integer'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1'],
            'detalles.*.descripcion' => ['required', 'string', 'max:100'],
            'detalles.*.v_unitario' => ['required', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($validated, $currentUser, $currentUserId): void {
            $guideData = $validated['formData'];

            $rawTrans = trim((string) ($guideData['num_guia_trans'] ?? ''));
            $guideData['num_guia_trans'] = $rawTrans !== '' ? $rawTrans : '0';

            $calculatedFlete = round(
                collect($validated['detalles'])->sum(
                    fn($line) => (int) ($line['cantidad'] ?? 0) * (float) ($line['v_unitario'] ?? 0),
                ),
                2,
            );

            $recargo = ($guideData['recargo'] !== '' && $guideData['recargo'] !== null) ? (float) $guideData['recargo'] : 0.0;
            $prima = ($guideData['prima'] !== '' && $guideData['prima'] !== null) ? (float) $guideData['prima'] : 0.0;

            $guideData['flete'] = $calculatedFlete;
            $guideData['recargo'] = round($recargo, 2);
            $guideData['prima'] = round($prima, 2);

            if ($currentUser?->isBranchRestricted()) {
                $assignedBranch = (int) $currentUser->id_sucursal;
                $submittedBranch = ! empty($guideData['id_sucursal']) ? (int) $guideData['id_sucursal'] : null;

                if ($submittedBranch !== null && $submittedBranch !== $assignedBranch) {
                    abort(403, 'No tienes autorización para operar en una sucursal distinta a la asignada.');
                }

                $guideData['id_sucursal'] = $assignedBranch;
            }

            foreach (['fecha_recepcion', 'fecha_cancelacion'] as $dateField) {
                $guideData[$dateField] = $guideData[$dateField] ?: null;
            }
<<<<<<< HEAD
            $guideData['flete'] = round(
                collect($validated['detalles'])->sum(
                    fn ($detail) => round(
                        (int) $detail['cantidad'] * round((float) $detail['v_unitario'], 2),
                        2,
                    ),
                ),
                2,
            );
=======

>>>>>>> 97e2d4eba8fe5bf7f7ac73606914961f3d489531
            $guideData['valor_guia'] = round(
                $calculatedFlete + $recargo + $prima,
                2,
            );
            $guideData['id_users'] = $currentUserId;
            $guideData['id_users_update'] = $this->isEditing ? $currentUserId : null;

            if ($this->isEditing) {
                $guide = Cabecera::query()->findOrFail($this->selectedId);

                if ($currentUser?->isBranchRestricted() && (int) $guide->id_sucursal !== (int) $currentUser->id_sucursal) {
                    abort(403, 'No tienes autorización para modificar guías de otra sucursal.');
                }
            } else {
                $guide = new Cabecera;
            }

            $guide->fill($guideData);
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
                    $detail = $guide->detalles()->whereKey($line['id_detalle'])->firstOrFail();
                    $detail->update($detailData);
                    $retainedDetailIds[] = $detail->id_detalle;

                    continue;
                }

                $detail = $guide->detalles()->create($detailData);
                $retainedDetailIds[] = $detail->id_detalle;
            }

            $guide->detalles()->whereNotIn('id_detalle', $retainedDetailIds)->delete();
        });

        $this->showModal = false;
        $this->alertSuccess();
    }

    public function prepareDelete(int $id): void
    {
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
            'guides' => Cabecera::query()
                ->with(['persona', 'sucursal.ciudad'])
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('num_guia', 'like', "%{$search}%")
                            ->orWhere('nom_remitente', 'like', "%{$search}%")
                            ->orWhere('nom_destinatario', 'like', "%{$search}%")
                            ->orWhereHas('persona', fn($personQuery) => $personQuery->where('nombre', 'like', "%{$search}%")->orWhere('num_dni', 'like', "%{$search}%"));
                    });
                })
                ->latest('id_cabecera')
                ->paginate(10),
            'sucursales' => Sucursal::query()
                ->with([
                    'empresa' => fn($query) => $query->withTrashed(),
                    'ciudad' => fn($query) => $query->withTrashed(),
                ])
                ->orderBy('id_sucursal')
                ->get(),
            'motivos' => MotivoTraslado::query()->orderBy('descripcion')->get(),
            'formasPago' => FormasPago::query()->orderBy('descripcion')->get(),
            'ciudades' => Ciudad::query()->orderBy('descripcion')->get(),
            'clientes' => $this->clientSearchResults(),
            'empresas' => $this->showQuickCustomerModal
                ? Empresa::query()->where('estado', '1')->orderBy('razon_social')->get()
                : collect(),
            'cargos' => $this->showQuickCustomerModal
                ? Cargo::query()->where('estado', '1')->orderBy('descripcion')->get()
                : collect(),
        ]);
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultFormData(): array
    {
<<<<<<< HEAD
        $defaultBranchId = auth()->user()?->isBranchRestricted()
            ? (string) auth()->user()->id_sucursal
=======
        $currentUser = $this->currentUser();
        $defaultBranchId = $currentUser?->isBranchRestricted()
            ? (string) $currentUser->id_sucursal
>>>>>>> 97e2d4eba8fe5bf7f7ac73606914961f3d489531
            : '';

        return [
            'id_sucursal' => $defaultBranchId,
            'id_motivo_traslado' => '',
            'id_forma_pago' => '',
            'id_persona' => '',
            'ciudad_origen' => '',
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
            'fecha_cancelacion' => '',
            'guia_rem_cliente' => '',
            'factura_cliente' => '',
<<<<<<< HEAD
            'recargo' => '0.00',
            'prima' => '0.00',
=======
            'flete' => '',
            'recargo' => '',
            'prima' => '',
>>>>>>> 97e2d4eba8fe5bf7f7ac73606914961f3d489531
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
            ->with(['persona' => fn($query) => $query->withTrashed(), 'detalles'])
            ->findOrFail($id);

        if ($currentUser?->isBranchRestricted() && (int) $guide->id_sucursal !== (int) $currentUser->id_sucursal) {
            abort(403, 'No tienes autorización para acceder a una guía de otra sucursal.');
        }

        $this->selectedId = $guide->id_cabecera;
        $this->formData = $guide->only(array_keys($this->defaultFormData()));
        $this->formData['fecha_emision'] = $guide->fecha_emision->format('Y-m-d\TH:i');
        $this->formData['fecha_recepcion'] = $guide->fecha_recepcion?->format('Y-m-d\TH:i') ?? '';
        $this->formData['fecha_cancelacion'] = $guide->fecha_cancelacion?->format('Y-m-d\TH:i') ?? '';
        $this->clientSearch = "{$guide->persona->nombre} · {$guide->persona->num_dni}";
        $this->detalles = $guide->detalles->map(fn($detail) => [
            'id_detalle' => $detail->id_detalle,
            'cantidad' => $detail->cantidad,
            'descripcion' => $detail->descripcion,
            'v_unitario' => $detail->v_unitario,
        ])->all();

        if ($this->detalles === []) {
            $this->detalles = [$this->emptyDetail()];
        }
    }

    /**
     * @return Collection<int, Persona>
     */
    private function clientSearchResults(): Collection
    {
        $search = trim($this->clientSearch);

        if (
            ! $this->showModal
            || $this->isViewing
            || $this->showQuickCustomerModal
            || ! empty($this->formData['id_persona'])
            || mb_strlen($search) < 2
        ) {
            return new Collection;
        }

        $supportsFullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        $searchByDni = $supportsFullText && ctype_digit($search);

        $query = Persona::query()
            ->select(['id_persona', 'nombre', 'tipo_dni', 'num_dni'])
            ->where('tipo_persona', 'C')
            ->where('estado', '1');

        if (! $supportsFullText) {
            $query->where(function ($query) use ($search): void {
                $query->where('nombre', 'like', "%{$search}%")
                    ->orWhere('num_dni', 'like', "%{$search}%");
            });
        } elseif ($searchByDni) {
            $query->where('num_dni', 'like', "{$search}%");
        } else {
            $searchTerms = preg_split('/[^\p{L}\p{N}]+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $fullTextSearch = collect($searchTerms)
                ->filter(fn (string $term): bool => mb_strlen($term) >= 3)
                ->map(fn (string $term): string => "+{$term}*")
                ->implode(' ');

            if ($fullTextSearch === '') {
                $query->where('nombre', 'like', "{$search}%");
            } else {
                $query->whereFullText('nombre', $fullTextSearch, ['mode' => 'boolean']);
            }
        }

        return $query->orderBy($searchByDni ? 'num_dni' : 'nombre')->limit(8)->get();
    }
}

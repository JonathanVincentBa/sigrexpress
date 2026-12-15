<?php

namespace App\Livewire\Resources;

use App\Http\Controllers\ReportesController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

#[Layout('components.layouts.app')]
#[Title('Reportes Gerenciales')]
class ReportesManager extends Component
{
    public int|string|null $sucursalSecretariaId = null;

    public string $sucursalSecretariaNombre = '';

    public string $ciudadSecretaria = '';

    public bool $isSecretaria = false;

    public bool $generandoReporte = false;

    public string $reportCategoryTab = 'todos';

    public string $userSearch = '';

    public string $tipo_reporte = '';

    public string $fecha_inicio = '';

    public string $fecha_final = '';

    public string $nom_remitente = '';

    /** @var list<string> */
    public array $ciudad_origen = [];

    public string $originCitySearch = '';

    /** @var list<string> */
    public array $ciudad_destino = [];

    public string $destinationCitySearch = '';

    public string $id_users = '';

    /** @var array<string, array{label: string, bloque: string}> */
    public array $reportMeta = [
        'cliente_xfacturar' => ['label' => 'Guías por facturar (por cliente)', 'bloque' => 'cliente'],
        'cliente_xfacturar_canceladas' => ['label' => 'Guías por facturar canceladas (por cliente)', 'bloque' => 'cliente'],
        'cliente_xfacturar_xpagar' => ['label' => 'Guías por facturar pendientes de pago (por cliente)', 'bloque' => 'cliente'],
        'cliente_xfacturar_xpagar_todos' => ['label' => 'Guías por facturar pendientes (Todos los clientes)', 'bloque' => 'ninguno'],
        'cliente_todas_formas_pago' => ['label' => 'Historial completo (Todas las formas de pago)', 'bloque' => 'cliente'],
        'manifiesto_destino' => ['label' => 'Manifiesto por ciudades de destino', 'bloque' => 'destino'],
        'manifiesto_origen' => ['label' => 'Manifiesto por sucursal de origen', 'bloque' => 'origen'],
        'cobro_pendiente' => ['label' => 'Guías pendientes de pago (Al cobro)', 'bloque' => 'destino'],
        'cobro_pagado' => ['label' => 'Guías pagadas (Al cobro)', 'bloque' => 'destino'],
        'cierres_diarios' => ['label' => 'Cierre de caja diario por usuario', 'bloque' => 'usuario'],
        'sucursal_xfacturar_canceladas' => ['label' => 'Guías por facturar canceladas (por sucursal origen)', 'bloque' => 'origen'],
        'sucursal_xfacturar_xpagar' => ['label' => 'Guías por facturar pendientes (por sucursal origen)', 'bloque' => 'origen'],
        'anuladas' => ['label' => 'Reporte de guías anuladas', 'bloque' => 'ninguno'],
    ];

    public function mount(): void
    {
        $this->fecha_inicio = now()->startOfMonth()->toDateString();
        $this->fecha_final = now()->toDateString();

        $this->resolverRestriccionSecretaria();
    }

    protected function resolverRestriccionSecretaria(): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        $tieneRolSecretaria = false;
        if (method_exists($user, 'hasAnyRole')) {
            $tieneRolSecretaria = $user->hasAnyRole(['secretaria', 'Secretaria', 'SECRETARIA']);
        } elseif (method_exists($user, 'hasRole')) {
            $tieneRolSecretaria = $user->hasRole(['secretaria', 'Secretaria', 'SECRETARIA']);
        }

        $restringidoPorSucursal = method_exists($user, 'isBranchRestricted')
            ? $user->isBranchRestricted()
            : (! empty($user->id_sucursal));

        if (! ($tieneRolSecretaria || $restringidoPorSucursal) || empty($user->id_sucursal)) {
            $this->isSecretaria = false;
            $this->ciudadSecretaria = '';
            $this->sucursalSecretariaNombre = '';
            $this->sucursalSecretariaId = null;

            return;
        }

        $sucursalData = DB::table('sucursal as s')
            ->leftJoin('ciudad as c', 's.id_ciudad', '=', 'c.id_ciudad')
            ->where('s.id_sucursal', $user->id_sucursal)
            ->select('s.id_sucursal', 's.nombre as sucursal_nombre', 'c.descripcion as ciudad_nombre')
            ->first();

        $ciudadNombre = trim((string) ($sucursalData->ciudad_nombre ?? ''));
        $sucursalNombre = trim((string) ($sucursalData->sucursal_nombre ?? ''));

        if ($sucursalNombre !== '' || $ciudadNombre !== '') {
            $this->isSecretaria = true;
            $this->sucursalSecretariaId = $sucursalData->id_sucursal ?? $user->id_sucursal;
            $this->sucursalSecretariaNombre = $sucursalNombre !== '' ? $sucursalNombre : $ciudadNombre;
            $this->ciudadSecretaria = $ciudadNombre !== '' ? $ciudadNombre : $sucursalNombre;
            $this->aplicarCiudadFijaSecretaria();
        }
    }

    protected function aplicarCiudadFijaSecretaria(): void
    {
        if (! $this->isSecretaria || $this->ciudadSecretaria === '') {
            return;
        }

        $bloque = $this->activeFilterType();

        // Su ciudad base solo se sugiere al inicio; puede agregar o quitar cualquier ciudad.
        if ($bloque === 'origen' && $this->ciudad_origen === []) {
            $this->ciudad_origen = [$this->ciudadSecretaria];
            $this->originCitySearch = '';
        }

        if ($bloque === 'destino' && $this->ciudad_destino === []) {
            $this->ciudad_destino = [$this->ciudadSecretaria];
            $this->destinationCitySearch = '';
        }
    }

    public function updatedTipoReporte(): void
    {
        $bloque = $this->activeFilterType();

        if ($bloque !== 'cliente') {
            $this->nom_remitente = '';
        }

        if ($bloque !== 'origen') {
            $this->ciudad_origen = [];
            $this->originCitySearch = '';
        }

        if ($bloque !== 'destino') {
            $this->ciudad_destino = [];
            $this->destinationCitySearch = '';
        }

        if ($bloque !== 'usuario') {
            $this->id_users = '';
            $this->userSearch = '';
        }

        $this->aplicarCiudadFijaSecretaria();
    }

    public function updatedFechaInicio(): void
    {
        if ($this->fecha_inicio !== '' && $this->fecha_final !== '' && $this->fecha_final < $this->fecha_inicio) {
            $this->fecha_final = $this->fecha_inicio;
        }
    }

    public function clearCliente(): void
    {
        $this->nom_remitente = '';
    }

    public function selectCliente(string $customerName): void
    {
        $this->nom_remitente = trim($customerName);
    }

    public function toggleCiudadDestino(string $ciudad): void
    {
        $this->ciudad_destino = $this->toggleCiudad($this->ciudad_destino, $ciudad);
    }

    public function removeCiudadDestino(string $ciudad): void
    {
        $this->ciudad_destino = array_values(array_diff($this->ciudad_destino, [trim($ciudad)]));
    }

    public function clearCiudadesDestino(): void
    {
        $this->ciudad_destino = [];
        $this->destinationCitySearch = '';
    }

    public function toggleCiudadOrigen(string $ciudad): void
    {
        $this->ciudad_origen = $this->toggleCiudad($this->ciudad_origen, $ciudad);
    }

    public function removeCiudadOrigen(string $ciudad): void
    {
        $this->ciudad_origen = array_values(array_diff($this->ciudad_origen, [trim($ciudad)]));
    }

    public function clearCiudadesOrigen(): void
    {
        $this->ciudad_origen = [];
        $this->originCitySearch = '';
    }

    /**
     * @param  list<string>  $selected
     * @return list<string>
     */
    private function toggleCiudad(array $selected, string $ciudad): array
    {
        $ciudad = trim($ciudad);
        if ($ciudad === '') {
            return $selected;
        }

        if (in_array($ciudad, $selected, true)) {
            return array_values(array_diff($selected, [$ciudad]));
        }

        $selected[] = $ciudad;

        return $selected;
    }

    public function activeFilterType(): string
    {
        return $this->reportMeta[$this->tipo_reporte]['bloque'] ?? 'ninguno';
    }

    private function extraerNombreArchivo(Response $response, string $fallback): string
    {
        $disposition = (string) $response->headers->get('content-disposition', '');
        if ($disposition !== '' && preg_match("/filename\\*=UTF-8''([^;]+)|filename=\"?([^\";]+)\"?/i", $disposition, $m)) {
            $raw = $m[1] !== '' ? urldecode($m[1]) : $m[2];
            $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($raw));
            if ($clean !== '') {
                return $clean;
            }
        }

        return $fallback;
    }

    public function generar(string $formato)
    {
        if ($this->generandoReporte) {
            return null;
        }
        $this->generandoReporte = true;

        try {
            $bloque = $this->activeFilterType();

            $rules = [
                'tipo_reporte' => ['required', 'string'],
                'fecha_inicio' => ['required', 'date'],
                'fecha_final' => ['required', 'date', 'after_or_equal:fecha_inicio'],
                'formato' => ['required', 'in:pdf,excel'],
            ];

            $payload = [
                'tipo_reporte' => $this->tipo_reporte,
                'fecha_inicio' => $this->fecha_inicio,
                'fecha_final' => $this->fecha_final,
                'formato' => $formato,
            ];

            if ($bloque === 'cliente') {
                $rules['nom_remitente'] = ['required', 'string', 'max:150'];
                $payload['nom_remitente'] = $this->nom_remitente;
            } elseif ($bloque === 'origen') {
                $rules['ciudad_origen'] = ['required', 'array', 'min:1'];
                $rules['ciudad_origen.*'] = ['string', 'max:100'];
                $payload['ciudad_origen'] = $this->ciudad_origen;
            } elseif ($bloque === 'destino') {
                $rules['ciudad_destino'] = ['required', 'array', 'min:1'];
                $payload['ciudad_destino'] = $this->ciudad_destino;
            } elseif ($bloque === 'usuario') {
                $rules['id_users'] = ['required'];
                $payload['id_users'] = $this->id_users;
            }

            $validated = validator($payload, $rules)->validate();

            $request = request()->merge($validated);
            $response = app(ReportesController::class)->generar($request);

            $ext = $formato === 'excel' ? 'xlsx' : 'pdf';
            $fallbackName = ($payload['tipo_reporte'] ?? 'reporte').'_'.now()->format('Ymd_His').'.'.$ext;
            $filename = $this->extraerNombreArchivo($response, $fallbackName);

            if ($response instanceof BinaryFileResponse) {
                $mime = $formato === 'excel'
                    ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                    : 'application/pdf';

                return response()->download($response->getFile()->getPathname(), $filename, [
                    'Content-Type' => $mime,
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }

            $content = $response->getContent();
            $contentType = $formato === 'excel'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : $response->headers->get('content-type', 'application/pdf');

            return response()->streamDownload(function () use ($content) {
                echo $content;
            }, $filename, [
                'Content-Type' => $contentType,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } finally {
            $this->generandoReporte = false;
        }
    }

    public function render()
    {
        $sucursales = Cache::remember('reportes.sucursales.nombres.v1', now()->addMinutes(10), function () {
            return DB::table('sucursal')
                ->where('estado', '1')
                ->whereNull('deleted_at')
                ->whereNotNull('nombre')
                ->where('nombre', '!=', '')
                ->orderBy('nombre', 'asc')
                ->pluck('nombre')
                ->toArray();
        });

        $ciudades = Cache::remember('reportes.ciudades.list', now()->addMinutes(10), function () {
            return DB::table('ciudad')
                ->where('estado', '1')
                ->orderBy('descripcion', 'asc')
                ->pluck('descripcion')
                ->toArray();
        });

        $isAdministrator = Auth::user()?->isAdministrator() ?? false;
        $userCacheKey = $isAdministrator ? 'reportes.usuarios.v3.all' : 'reportes.usuarios.v3.active';
        $usuarios = Cache::remember($userCacheKey, now()->addMinutes(10), function () use ($isAdministrator) {
            $query = DB::table('users');
            if (! $isAdministrator) {
                $query->where('estado', '1');
            }

            return $query
                ->orderBy('name', 'asc')
                ->select('id', 'name', 'estado')
                ->get()
                ->map(fn ($user) => [
                    'id' => (int) $user->id,
                    'name' => (string) $user->name,
                    'estado' => (string) $user->estado,
                ])
                ->toArray();
        });

        $filterCities = fn (string $search) => collect($ciudades)->filter(function ($city) use ($search) {
            $q = trim($search);

            return $q === '' || str_contains(mb_strtolower((string) $city), mb_strtolower($q));
        })->values();

        $filteredCiudades = $filterCities($this->destinationCitySearch);
        $filteredCiudadesOrigen = $filterCities($this->originCitySearch);

        return view('livewire.resources.reportes-manager', [
            'isSecretaria' => $this->isSecretaria,
            'ciudadSecretaria' => $this->ciudadSecretaria,
            'sucursalSecretariaNombre' => $this->sucursalSecretariaNombre,
            'reportCategoryTab' => $this->reportCategoryTab,
            'originCitySearch' => $this->originCitySearch,
            'userSearch' => $this->userSearch,
            'tipo_reporte' => $this->tipo_reporte,
            'reportMeta' => $this->reportMeta,
            'fecha_inicio' => $this->fecha_inicio,
            'fecha_final' => $this->fecha_final,
            'nom_remitente' => $this->nom_remitente,
            'ciudad_origen' => $this->ciudad_origen,
            'ciudad_destino' => $this->ciudad_destino,
            'destinationCitySearch' => $this->destinationCitySearch,
            'id_users' => $this->id_users,
            'activeFilter' => $this->activeFilterType(),
            'sucursales' => $sucursales,
            'usuarios' => $usuarios,
            'filteredCiudades' => $filteredCiudades,
            'filteredCiudadesOrigen' => $filteredCiudadesOrigen,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Exports\ClienteXFacturarExport;
use App\Exports\MensualXCiudadExport;
use App\Exports\MensualXEnvioExport;
use App\Exports\ReporteGeneralExport;
use App\Exports\VariosExport;
use App\Models\User;
use App\Services\GuideReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class ReportesController extends Controller
{
    public function __construct(protected GuideReportService $reportService) {}

    public function index()
    {
        $selectedRemitente = old('nom_remitente');
        $personas = $selectedRemitente
            ? collect([(object) ['nom_remitente' => $selectedRemitente]])
            : collect();

        $opcionesUbicaciones = $this->reportService->opcionesUbicaciones();

        $usuarios = DB::table('users')
            ->where('estado', '1')
            ->orderBy('name', 'asc')
            ->get();

        return view('reports.index', compact('personas', 'opcionesUbicaciones', 'usuarios'));
    }

    public function buscarClientes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'term' => ['nullable', 'string', 'max:150'],
        ]);
        $term = mb_strtolower(trim((string) ($validated['term'] ?? '')));

        if (mb_strlen($term) < 2) {
            return response()->json([
                'results' => [],
                'pagination' => ['more' => false],
            ]);
        }

        $supportsFullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        $searchTerms = preg_split('/[^\p{L}\p{N}]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $fullTextSearch = collect($searchTerms)
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3)
            ->map(fn (string $word): string => "+{$word}*")
            ->implode(' ');

        $query = DB::table('cabecera')
            ->whereNull('deleted_at')
            ->whereNotNull('nom_remitente')
            ->where('nom_remitente', '!=', '');

        if ($supportsFullText && $fullTextSearch !== '' && mb_strlen($term) >= 4) {
            $query->whereFullText('nom_remitente', $fullTextSearch, ['mode' => 'boolean']);
        } else {
            $query->whereRaw('LOWER(nom_remitente) LIKE ?', ['%'.$term.'%']);
        }

        $matches = $query
            ->select('nom_remitente')
            ->distinct()
            ->orderBy('nom_remitente')
            ->limit(31)
            ->pluck('nom_remitente')
            ->map(fn ($name) => (string) $name)
            ->values();

        return response()->json([
            'results' => $matches->take(30)
                ->map(fn (string $name) => ['id' => $name, 'text' => $name])
                ->values(),
            'pagination' => ['more' => $matches->count() > 30],
        ]);
    }

    /**
     * Endpoint único que genera PDF o Excel según el botón presionado.
     */
    public function generar(Request $request)
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(180);

        $esSeleccionCombinada = $request->exists('ubicaciones_origen') || $request->exists('ubicaciones_destino');
        $tipoEntrada = (string) $request->input('tipo_reporte', '');
        $definicionEntrada = GuideReportService::LEGACY_REPORTS[$tipoEntrada] ?? null;
        $alias = match ($tipoEntrada) {
            'cliente_xfacturar' => $request->input('formato') === 'excel' ? '1' : '',
            'cliente_xfacturar_canceladas' => '2',
            'cliente_xfacturar_xpagar' => '3',
            'cliente_todas_formas_pago' => '4',
            'cliente_xfacturar_xpagar_todos' => '5',
            'mensual_envio' => '3',
            'mensual_ciudad' => '2',
            'anuladas' => '4',
            'manifiesto_destino' => '3',
            'manifiesto_origen' => '2',
            'cobro_pendiente' => $request->input('formato') === 'excel' || $tipoEntrada === 'cobro_pendiente_excel' ? '9' : '4',
            'cobro_pendiente_excel' => '9',
            'cobro_pagado' => '5',
            'cierres_diarios' => '6',
            'sucursal_xfacturar_canceladas' => '7',
            'sucursal_xfacturar_xpagar' => '8',
            default => '',
        };
        if ($alias !== '') {
            foreach (['fecha_inicio', 'fecha_final'] as $campo) {
                $valor = $request->input($campo);
                $valorAlias = $request->input($campo.'_'.$alias);
                if (($valor === null || $valor === '') && $valorAlias !== null && $valorAlias !== '') {
                    $request->merge([$campo => $valorAlias]);
                }
            }
        }
        $validated = $request->validate([
            'tipo_reporte' => 'required|string',
            'formato' => 'required|in:pdf,excel',
            'fecha_inicio' => 'required|date',
            'fecha_final' => 'required|date|after_or_equal:fecha_inicio',
            'nom_remitente' => 'nullable|string|max:150',
            'ciudad_origen' => $request->input('tipo_reporte') === 'cierres_diarios'
                ? 'nullable|string|max:50'
                : ($esSeleccionCombinada ? 'nullable' : 'required_if:tipo_reporte,manifiesto_origen|nullable'),
            'ciudad_origen.*' => 'string|max:100',
            'ciudad_destino' => $esSeleccionCombinada ? 'nullable|array' : 'required_if:tipo_reporte,manifiesto_destino|nullable|array',
            'ciudad_destino.*' => 'string|max:100',
            'agencias_origen' => 'nullable|array',
            'agencias_origen.*' => 'integer|distinct',
            'agencias_destino' => 'nullable|array',
            'agencias_destino.*' => 'integer|distinct',
            'ubicaciones_origen' => 'nullable|array',
            'ubicaciones_origen.*' => 'required|string|distinct|max:40',
            'ubicaciones_destino' => 'nullable|array',
            'ubicaciones_destino.*' => 'required|string|distinct|max:40',
            'id_users' => 'nullable|integer',
            'id_sucursal' => 'nullable|integer',
            'criterio' => 'nullable|in:canceladas,emitidas',
            'ciudad' => 'nullable',
        ], [
            'fecha_final.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        ]);

        $tipo = $validated['tipo_reporte'];
        if (isset($validated['ciudad']) && ! isset($validated['ciudad_origen'])) {
            $validated['ciudad_origen'] = $validated['ciudad'];
        }
        if ($definicionEntrada !== null) {
            $bloque = $definicionEntrada[0];
            if ($bloque === 'cliente' && empty($validated['nom_remitente'])) {
                throw ValidationException::withMessages(['nom_remitente' => 'Selecciona un cliente.']);
            }
            if ($bloque === 'usuario' && empty($validated['id_users'])) {
                throw ValidationException::withMessages(['id_users' => 'Selecciona un usuario.']);
            }
            if (in_array($bloque, ['origen', 'destino'], true) && ! $esSeleccionCombinada) {
                $campo = $bloque === 'origen' ? 'ciudad_origen' : 'ciudad_destino';
                $ciudades = $request->input($campo, $request->input('ciudad'));
                if (empty($ciudades)) {
                    throw ValidationException::withMessages([$campo => 'Selecciona al menos una ciudad.']);
                }
                $validated[$campo] = $this->normalizarLista($ciudades);
            }
        }
        $validated['origen_legacy'] = isset($validated['ciudad_origen']) && ! is_array($validated['ciudad_origen']);
        $origenCierre = $tipo === 'cierres_diarios' ? ($validated['ciudad_origen'] ?? null) : null;
        $validated['ciudad_origen'] = $this->normalizarLista($validated['ciudad_origen'] ?? []);
        $validated['ciudad_destino'] = $this->normalizarLista($validated['ciudad_destino'] ?? []);
        $direccionCiudad = $this->reportService->direccionCiudad($tipo);
        if (in_array($tipo, ['manifiesto_origen', 'manifiesto_destino'], true)) {
            $direccionIgnorada = $direccionCiudad === 'origen' ? 'destino' : 'origen';
            $validated['ubicaciones_'.$direccionIgnorada] = [];
            $validated['ciudad_'.$direccionIgnorada] = [];
            $validated['agencias_'.$direccionIgnorada] = [];
        }
        if ($direccionCiudad !== null && $esSeleccionCombinada) {
            $campoObligatorio = 'ubicaciones_'.$direccionCiudad;
            if (empty($validated[$campoObligatorio])) {
                throw ValidationException::withMessages([$campoObligatorio => 'Selecciona al menos una ciudad o agencia.']);
            }

            $opciones = $this->reportService->opcionesUbicaciones();
            foreach (['origen', 'destino'] as $direccion) {
                $campo = 'ubicaciones_'.$direccion;
                $resueltas = $this->reportService->resolverUbicaciones($validated[$campo] ?? [], $campo, $opciones);
                $validated['ubicaciones_resueltas_'.$direccion] = $resueltas;
                $validated['ciudad_'.$direccion] = array_column($resueltas, 'etiqueta');
            }
        } elseif (in_array($tipo, ['manifiesto_origen', 'manifiesto_destino'], true)) {
            $campoObligatorio = $tipo === 'manifiesto_origen' ? 'ciudad_origen' : 'ciudad_destino';
            if ($validated[$campoObligatorio] === []) {
                throw ValidationException::withMessages([$campoObligatorio => 'Selecciona al menos una ciudad.']);
            }

            $ids = array_merge($validated['agencias_origen'] ?? [], $validated['agencias_destino'] ?? []);
            $agencias = DB::table('sucursal as s')
                ->join('ciudad as c', 'c.id_ciudad', '=', 's.id_ciudad')
                ->whereIn('s.id_sucursal', $ids)
                ->where('s.estado', '1')
                ->whereNull('s.deleted_at')
                ->get(['s.id_sucursal', 's.nombre', 'c.descripcion'])
                ->keyBy('id_sucursal');

            foreach (['origen', 'destino'] as $direccion) {
                $campo = 'agencias_'.$direccion;
                $ciudades = $validated['ciudad_'.$direccion];
                $seleccionadas = collect($validated[$campo] ?? [])->map(function ($id) use ($agencias, $ciudades, $campo) {
                    $agencia = $agencias->get($id);
                    if (! $agencia || ! in_array($agencia->descripcion, $ciudades, true)) {
                        throw ValidationException::withMessages([$campo => 'La agencia debe pertenecer a una ciudad seleccionada.']);
                    }

                    return $agencia;
                });
                $validated[$campo.'_etiquetas'] = $seleccionadas
                    ->map(fn ($agencia) => $agencia->nombre.' - '.$agencia->descripcion)
                    ->all();
            }
        }
        $actor = Auth::user();
        if ($tipo === 'cierres_diarios' && $actor instanceof User && $actor->isBranchRestricted() && ! $actor->canManageGuidesAcrossBranches()) {
            $validated['id_sucursal'] = $actor->id_sucursal;
        }

        $formato = $validated['formato'];
        if ($tipo === 'cierres_diarios') {
            $validated['ciudad_origen'] = $origenCierre;
            $validated['criterio'] = 'emitidas';
        }
        if ($this->reportService->esMensual($tipo) && $esSeleccionCombinada) {
            $direccion = $this->reportService->direccionCiudad($tipo);
            $opciones = $this->reportService->opcionesUbicaciones();
            $seleccion = $this->reportService->resolverUbicaciones($validated['ubicaciones_'.$direccion] ?? [], 'ubicaciones_'.$direccion, $opciones);
            $validated['ciudad_'.$direccion] = array_values(array_unique(array_column($seleccion, 'ciudad')));
        }
        $datos = $this->reportService->obtenerDatos($tipo, $validated);

        // Construimos el título dinámico incluyendo el cliente, ciudad, sucursal o usuario
        $tituloReporte = $this->construirTituloDinamico($tipo, $validated);

        // Generamos un nombre de archivo limpio (sin caracteres raros) para evitar bloqueos del navegador
        $baseNombre = Str::slug(
            $tituloReporte.'_'.$validated['fecha_inicio'].'_al_'.$validated['fecha_final'],
            '_'
        );
        $definicion = $this->reportService->definition($tipo, $formato);
        if ($definicion !== null) {
            $baseNombre = pathinfo($definicion[1], PATHINFO_FILENAME);
        }
        if (in_array($tipo, ['mensual_envio', 'mensual_ciudad'], true) && $formato !== 'excel') {
            throw ValidationException::withMessages(['formato' => 'Este reporte solo está disponible en Excel.']);
        }
        if ($definicion !== null && $definicion[0] === 'cliente' && empty($validated['nom_remitente'])) {
            throw ValidationException::withMessages(['nom_remitente' => 'Selecciona un cliente.']);
        }

        if ($formato === 'excel') {
            $export = match ($tipo) {
                'mensual_envio' => MensualXEnvioExport::class,
                'mensual_ciudad' => MensualXCiudadExport::class,
                'cobro_pendiente', 'cobro_pendiente_excel' => VariosExport::class,
                'cliente_xfacturar' => ClienteXFacturarExport::class,
                default => ReporteGeneralExport::class,
            };

            return Excel::download(
                new $export($datos['guias'], $tituloReporte, $validated, $datos),
                $baseNombre.'.xlsx',
                \Maatwebsite\Excel\Excel::XLSX,
                [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'X-Content-Type-Options' => 'nosniff',
                ]
            );
        }

        $pdfFilters = $validated;
        if ($tipo === 'cierres_diarios') {
            $pdfFilters['ciudad_origen'] = $this->normalizarLista($validated['ciudad_origen'] ?? []);
        }
        $pdf = Pdf::loadView($definicion !== null && $formato === 'pdf' ? $definicion[2] : 'reports.pdf.plantilla_maestra', [
            'titulo' => $tituloReporte,
            'filtros' => $pdfFilters,
            'guias' => $datos['guias'],
            'total_valor' => $datos['total_valor'],
            'total_bultos' => $datos['total_bultos'],
            'total_guias' => $datos['total_guias'],
            'resumenRutas' => $datos['resumenRutas'],
            'guiasXciudad' => $datos['guiasXciudad'],
            'sumaXciudad' => $datos['sumaXciudad'],
            'suma' => $datos['suma'],
            'contarXciudad' => $datos['contarXciudad'],
            'guiasXenvio' => $datos['guiasXenvio'],
            'guiasAnuladas' => $datos['guiasAnuladas'],
            'tipo' => $tipo,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($baseNombre.'.pdf');
    }

    /**
     * Reporte rápido de cierre de caja del usuario autenticado (Cierre del día)
     */
    public function cierreCajaUsuario()
    {
        $usuario = Auth::user();
        $usuarioId = $usuario->id;
        $hoy = now('America/Guayaquil')->toDateString();

        $datos = $this->reportService->obtenerCierreDiarioUsuario(
            $usuarioId,
            $hoy,
            $hoy,
            $usuario instanceof User && $usuario->isBranchRestricted() && ! $usuario->canManageGuidesAcrossBranches()
                ? $usuario->id_sucursal
                : null,
        );

        $pdf = Pdf::loadView('reports.pdf.cierre_usuario', [
            'usuario' => $usuario,
            'fecha' => $hoy,
            'guias' => $datos['guias'],
            'total' => $datos['total_valor'],
        ]);

        $nombreCierre = Str::slug('CierreCaja_'.($usuario->name ?? 'Usuario').'_'.$hoy, '_');

        return $pdf->download("{$nombreCierre}.pdf");
    }

    /**
     * Agrega el detalle específico (Cliente, Ciudad, Sucursal o Usuario) al título del reporte.
     */
    private function construirTituloDinamico(string $tipo, array $filtros): string
    {
        $titulos = $this->catalogoTitulos();
        $base = $titulos[$tipo] ?? 'Reporte Gerencial';

        // 1. Reportes por Cliente / Remitente
        if (! empty($filtros['nom_remitente'])) {
            return $base.' - '.mb_strtoupper(trim($filtros['nom_remitente']));
        }

        // 2. Reportes por Ciudades / Sucursal de Origen
        if (! empty($filtros['ciudad_origen'])) {
            $origenes = array_map(function (string $origen): string {
                if (is_numeric($origen)) {
                    return (string) (DB::table('sucursal')->where('id_sucursal', (int) $origen)->value('nombre') ?: $origen);
                }

                return $origen;
            }, (array) $filtros['ciudad_origen']);

            return $base.' - '.$this->describirCiudades($origenes);
        }

        // 3. Reportes por Ciudades de Destino
        if (! empty($filtros['ciudad_destino'])) {
            return $base.' - '.$this->describirCiudades((array) $filtros['ciudad_destino']);
        }

        // 4. Reportes por Usuario de Caja
        if (! empty($filtros['id_users'])) {
            $usuarioNombre = DB::table('users')->where('id', (int) $filtros['id_users'])->value('name');
            if ($usuarioNombre) {
                return $base.' - '.mb_strtoupper(trim($usuarioNombre));
            }
        }

        return $base;
    }

    /**
     * @param  list<string>  $ciudades
     */
    private function describirCiudades(array $ciudades): string
    {
        $ciudades = array_values($ciudades);

        return count($ciudades) > 3
            ? 'VARIAS CIUDADES ('.count($ciudades).')'
            : mb_strtoupper(implode(', ', $ciudades));
    }

    /**
     * @return list<string>
     */
    private function normalizarLista(mixed $valores): array
    {
        return collect(is_array($valores) ? $valores : [$valores])
            ->map(fn ($valor) => trim((string) $valor))
            ->filter(fn (string $valor) => $valor !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function catalogoTitulos(): array
    {
        return [
            'cliente_xfacturar' => 'Guías Por Facturar por Cliente',
            'cliente_xfacturar_canceladas' => 'Guías Por Facturar Canceladas por Cliente',
            'cliente_xfacturar_xpagar' => 'Guías Por Facturar Pendientes por Cliente',
            'cliente_xfacturar_xpagar_todos' => 'Guías Por Facturar Pendientes Todos los Clientes',
            'cliente_todas_formas_pago' => 'Historial Completo por Cliente',
            'manifiesto_destino' => 'Manifiesto por Ciudades de Destino',
            'manifiesto_origen' => 'Manifiesto por Sucursal de Origen',
            'cobro_pendiente' => 'Guías Pendientes de Pago Al Cobro',
            'cobro_pagado' => 'Guías Pagadas Al Cobro',
            'cierres_diarios' => 'Cierre de Caja Diario por Usuario',
            'sucursal_xfacturar_canceladas' => 'Guías Por Facturar Canceladas por Sucursal de Origen',
            'sucursal_xfacturar_xpagar' => 'Guías Por Facturar Pendientes por Sucursal de Origen',
            'anuladas' => 'Reporte de Guías Anuladas',
        ];
    }
}

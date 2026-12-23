<?php

namespace App\Services;

use App\Models\Cabecera;
use App\Models\Ciudad;
use App\Models\Scopes\AssignedBranchScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GuideReportService
{
    public const LEGACY_REPORTS = [
        'cliente_xfacturar' => ['cliente', 'Por-Facturar.pdf', 'reportes.clientes.pdf.xfacturar'],
        'cliente_xfacturar_canceladas' => ['cliente', 'Por-Facturar-Canceladas.pdf', 'reportes.clientes.pdf.xfacturarCanceladas'],
        'cliente_xfacturar_xpagar' => ['cliente', 'Por-Facturar-Por-Pagar.pdf', 'reportes.clientes.pdf.xfacturarxPagar'],
        'cliente_xfacturar_xpagar_todos' => ['ninguno', 'Por-Facturar-Por-Pagar-Todos.pdf', 'reportes.clientes.pdf.xfacturarxPagarTodos'],
        'cliente_todas_formas_pago' => ['cliente', 'Todas-Formas-Pago.pdf', 'reportes.clientes.pdf.xTodasFormasPago'],
        'mensual_envio' => ['destino', 'Mensual-Por-Envio.xlsx', 'MensualXEnvioExport'],
        'mensual_ciudad' => ['origen', 'Mensual-Por-Envio.xlsx', 'MensualXCiudadExport'],
        'anuladas' => ['ninguno', 'GuiasAnuladas.pdf', 'reportes.mensual.pdf.anuladas'],
        'manifiesto_destino' => ['destino', 'ManifiestoXciudadesDestino.pdf', 'reportes.varios.pdf.xenvio'],
        'manifiesto_origen' => ['origen', 'ManifiestoXciudadesOrigen.pdf', 'reportes.varios.pdf.xciudad'],
        'cobro_pendiente' => ['destino', 'ManifiestoXpagarAlCobro.pdf', 'reportes.varios.pdf.xpagar'],
        'cobro_pendiente_excel' => ['destino', 'Por-Pagar.xlsx', 'VariosExport'],
        'cobro_pagado' => ['destino', 'ManifiestoPagadoAlCobro.pdf', 'reportes.varios.pdf.pagado'],
        'cierres_diarios' => ['usuario', 'CierresDiarios.pdf', 'reportes.varios.pdf.cierreDiarios'],
        'sucursal_xfacturar_canceladas' => ['origen', 'XFacturarCanceladas.pdf', 'reportes.varios.pdf.xfacturarCanceladas'],
        'sucursal_xfacturar_xpagar' => ['origen', 'XFacturarxPagar.pdf', 'reportes.varios.pdf.xfacturarxPagar'],
    ];

    public function tipoReporte(string $tipo, string $formato = 'pdf'): string
    {
        return match ($tipo) {
            'mensual_envio', 'mensual_ciudad' => $tipo,
            'cobro_pendiente_excel' => 'cobro_pendiente',
            default => $tipo,
        };
    }

    public function definition(string $tipo, string $formato = 'pdf'): ?array
    {
        if ($tipo === 'cliente_xfacturar' && $formato === 'excel') {
            return ['cliente', 'Por-Facturar.xlsx', 'ClienteXFacturarExport'];
        }
        if ($tipo === 'cobro_pendiente' && $formato === 'excel') {
            return ['destino', 'Por-Pagar.xlsx', 'VariosExport'];
        }

        return self::LEGACY_REPORTS[$tipo] ?? null;
    }

    public function direccionCiudad(string $tipo): ?string
    {
        return match ($tipo) {
            'manifiesto_origen', 'sucursal_xfacturar_canceladas', 'sucursal_xfacturar_xpagar' => 'origen',
            'manifiesto_destino', 'cobro_pendiente', 'cobro_pagado' => 'destino',
            'mensual_envio' => 'destino',
            'mensual_ciudad' => 'origen',
            default => null,
        };
    }

    public function esMensual(string $tipo): bool
    {
        return in_array($tipo, ['mensual_envio', 'mensual_ciudad'], true);
    }

    /**
     * @return Collection<string, array{ciudad: string, sucursal_id: int|null, agencia: string|null, etiqueta: string}>
     */
    public function opcionesUbicaciones(): Collection
    {
        return Ciudad::query()
            ->where('estado', '1')
            ->with(['sucursales' => fn ($query) => $query
                ->withoutGlobalScope(AssignedBranchScope::class)
                ->orderBy('nombre')])
            ->orderBy('descripcion')
            ->get()
            ->flatMap(function (Ciudad $ciudad): array {
                if ($ciudad->sucursales->isEmpty()) {
                    return [$ciudad->id_ciudad.':0' => [
                        'ciudad' => $ciudad->descripcion,
                        'sucursal_id' => null,
                        'agencia' => null,
                        'etiqueta' => $ciudad->descripcion,
                    ]];
                }

                return $ciudad->sucursales->mapWithKeys(fn ($sucursal): array => [
                    $ciudad->id_ciudad.':'.$sucursal->id_sucursal => [
                        'ciudad' => $ciudad->descripcion,
                        'sucursal_id' => $sucursal->id_sucursal,
                        'agencia' => $sucursal->nombre,
                        'etiqueta' => $ciudad->descripcion.' - '.$sucursal->nombre,
                    ],
                ])->all();
            });
    }

    /**
     * @param  list<string>  $seleccion
     * @return list<array{ciudad: string, sucursal_id: int|null, agencia: string|null, etiqueta: string}>
     */
    public function resolverUbicaciones(array $seleccion, string $campo, Collection $opciones): array
    {
        return collect($seleccion)->map(function (string $valor) use ($campo, $opciones): array {
            $opcion = $opciones->get($valor);
            if ($opcion === null) {
                throw ValidationException::withMessages([$campo => 'Selecciona una ciudad y agencia válidas.']);
            }

            return $opcion;
        })->all();
    }

    /**
     * Obtiene los datos exactos según el tipo de reporte solicitado.
     */
    public function obtenerDatos(string $tipo, array $filtros): array
    {
        $tipo = $this->tipoReporte($tipo, $filtros['formato'] ?? 'pdf');
        $filtros['ciudad_origen'] = $filtros['ciudad_origen'] ?? $filtros['ciudad'] ?? null;
        if ($tipo === 'cierres_diarios') {
            return $this->obtenerCierreDiarioUsuario(
                (int) ($filtros['id_users'] ?? 0),
                $filtros['fecha_inicio'],
                $filtros['fecha_final'],
                isset($filtros['id_sucursal']) ? (int) $filtros['id_sucursal'] : null,
                $filtros['criterio'] ?? 'emitidas',
                $filtros['ciudad_origen'] ?? null,
            );
        }

        return $this->consultarDatos($tipo, $filtros);
    }

    public function obtenerCierreDiarioUsuario(
        int $usuarioId,
        string $fechaInicio,
        string $fechaFinal,
        ?int $sucursalId = null,
        string $criterio = 'canceladas',
        string|array|null $ciudadOrigen = null,
    ): array {
        if (! in_array($criterio, ['canceladas', 'emitidas', 'actualizado'], true)) {
            throw ValidationException::withMessages(['criterio' => 'Selecciona un criterio de cierre válido.']);
        }

        return $this->consultarDatos('cierres_diarios', [
            'id_users' => $usuarioId,
            'fecha_inicio' => $fechaInicio,
            'fecha_final' => $fechaFinal,
            'id_sucursal' => $sucursalId,
            'criterio' => $criterio,
            'ciudad_origen' => $ciudadOrigen,
        ]);
    }

    private function consultarDatos(string $tipo, array $filtros): array
    {
        $desde = $filtros['fecha_inicio'];
        $hasta = $filtros['fecha_final'];
        $remitente = $filtros['nom_remitente'] ?? null;
        $sucursalId = $filtros['id_sucursal'] ?? null;
        $origenes = array_values(array_filter(
            array_map(fn ($origen) => trim((string) $origen), (array) ($filtros['ciudad_origen'] ?? [])),
            fn (string $origen) => $origen !== '',
        ));
        $ciudadesDestino = $filtros['ciudad_destino'] ?? [];
        $usuarioId = $filtros['id_users'] ?? null;
        $usaUbicaciones = $this->direccionCiudad($tipo) !== null && array_key_exists('ubicaciones_resueltas_origen', $filtros);
        $criterioCierre = $filtros['criterio'] ?? 'canceladas';
        $esManifiesto = in_array($tipo, ['manifiesto_origen', 'manifiesto_destino'], true);

        // Base Query segura con relación a sucursal y ciudad de origen
        $query = DB::table('cabecera as c')
            ->leftJoin('sucursal as s', 'c.id_sucursal', '=', 's.id_sucursal')
            ->leftJoin('ciudad as cs', 's.id_ciudad', '=', 'cs.id_ciudad')
            ->leftJoin('sucursal as sd', 'c.id_sucursal_destino', '=', 'sd.id_sucursal')
            ->leftJoin('ciudad as csd', 'sd.id_ciudad', '=', 'csd.id_ciudad')
            ->leftJoin('detalle as d', function ($join) {
                $join->on('c.id_cabecera', '=', 'd.id_cabecera')
                    ->whereNull('d.deleted_at');
            })
            ->leftJoin('users as u', 'c.id_users', '=', 'u.id');
        if ($esManifiesto) {
            $query->leftJoin('formas_pago as f', 'c.id_forma_pago', '=', 'f.id_formas_pago');
        } else {
            $query->join('formas_pago as f', 'c.id_forma_pago', '=', 'f.id_formas_pago');
        }

        if ($tipo === 'cierres_diarios') {
            $fechaCierre = match ($criterioCierre) {
                'emitidas' => 'c.fecha_emision',
                'actualizado' => 'c.updated_at',
                default => 'c.fecha_cancelacion',
            };
            $query->whereNull('c.deleted_at')
                ->whereNotNull($fechaCierre)
                ->where($fechaCierre, '>=', CarbonImmutable::parse($desde)->toDateString().' 00:00:00')
                ->where($fechaCierre, '<', CarbonImmutable::parse($hasta)->addDay()->toDateString().' 00:00:00');
        } else {
            $query->where('c.fecha_emision', '>=', CarbonImmutable::parse($desde)->toDateString().' 00:00:00')
                ->where('c.fecha_emision', '<', CarbonImmutable::parse($hasta)->addDay()->toDateString().' 00:00:00');
        }

        // Filtra por la sucursal indicada o por una o varias ciudades/agencias de origen
        $applySucursalFilter = function ($q) use ($sucursalId, $origenes) {
            if ($sucursalId !== null && $sucursalId !== '') {
                $q->where('c.id_sucursal', (int) $sucursalId);

                return;
            }

            if ($origenes === []) {
                return;
            }

            $q->whereIn('c.ciudad_origen', $origenes);
        };

        if ($esManifiesto && ! array_key_exists('ubicaciones_resueltas_origen', $filtros)) {
            $idsAgencias = array_merge($filtros['agencias_origen'] ?? [], $filtros['agencias_destino'] ?? []);
            $agenciasPorCiudad = DB::table('sucursal as s')
                ->join('ciudad as ciudad', 'ciudad.id_ciudad', '=', 's.id_ciudad')
                ->whereIn('s.id_sucursal', $idsAgencias)
                ->get(['s.id_sucursal', 's.nombre', 'ciudad.descripcion'])
                ->groupBy('descripcion');

            $filtrarCiudades = function ($query, array $ciudades, array $agencias, string $direccion) use ($agenciasPorCiudad): void {
                if ($ciudades === []) {
                    return;
                }

                $query->where(function ($query) use ($ciudades, $agencias, $direccion, $agenciasPorCiudad): void {
                    $ciudadesSinRestriccion = [];
                    foreach ($ciudades as $ciudad) {
                        $opciones = $agenciasPorCiudad->get($ciudad, collect())
                            ->filter(fn (object $agencia): bool => in_array($agencia->id_sucursal, $agencias))
                            ->map(fn (object $agencia): array => [
                                'ciudad' => $ciudad,
                                'sucursal_id' => $agencia->id_sucursal,
                                'agencia' => $agencia->nombre,
                                'etiqueta' => $ciudad.' - '.$agencia->nombre,
                            ])
                            ->values()
                            ->all();
                        if ($opciones === []) {
                            $ciudadesSinRestriccion[] = $ciudad;

                            continue;
                        }
                        $this->filtrarUbicaciones($query, $opciones, $direccion, true, true);
                    }
                    if ($ciudadesSinRestriccion !== []) {
                        $query->orWhereIn('c.ciudad_'.$direccion, $ciudadesSinRestriccion);
                    }
                });
            };
        }

        // Filtro de estado (solo anuladas usa estado = 0)
        if ($tipo === 'anuladas') {
            $query->where('c.estado', '0');
        } else {
            $query->where('c.estado', '1');
        }
        $query->whereNull('c.deleted_at');

        if ($usaUbicaciones) {
            foreach (['origen', 'destino'] as $direccion) {
                $ubicaciones = $filtros['ubicaciones_resueltas_'.$direccion] ?? [];
                if ($this->esMensual($tipo) || ($esManifiesto && $direccion !== $this->direccionCiudad($tipo))) {
                    continue;
                }
                $this->filtrarUbicaciones($query, $ubicaciones, $direccion, $esManifiesto);
            }
        }

        // Aplicar reglas específicas de cada reporte
        switch ($tipo) {
            // --- BLOQUE CLIENTES ---
            case 'cliente_xfacturar':
                $query->where('c.nom_remitente', $remitente)
                    ->where('c.id_forma_pago', 3);
                break;

            case 'cliente_xfacturar_canceladas':
                $query->where('c.nom_remitente', $remitente)
                    ->where('c.id_forma_pago', 3)
                    ->where('c.estatus_cobro', 'Cancelado');
                break;

            case 'cliente_xfacturar_xpagar':
                $query->where('c.nom_remitente', $remitente)
                    ->where('c.id_forma_pago', 3)
                    ->where('c.estatus_cobro', 'Pendiente');
                break;

            case 'cliente_xfacturar_xpagar_todos':
                $query->where('c.id_forma_pago', 3)
                    ->where('c.estatus_cobro', 'Pendiente');
                break;

            case 'cliente_todas_formas_pago':
                $query->where('c.nom_remitente', $remitente);
                break;

            case 'mensual_envio':
                $ciudades = $usaUbicaciones
                    ? array_unique(array_column($filtros['ubicaciones_resueltas_destino'] ?? [], 'ciudad'))
                    : (array) $ciudadesDestino;
                $query->whereIn('c.ciudad_destino', $ciudades);
                break;

            case 'mensual_ciudad':
                $ciudades = $usaUbicaciones
                    ? array_unique(array_column($filtros['ubicaciones_resueltas_origen'] ?? [], 'ciudad'))
                    : $origenes;
                $query->whereIn('c.ciudad_origen', $ciudades);
                break;

                // --- BLOQUE MANIFIESTOS Y VARIOS ---
            case 'manifiesto_destino':
            case 'manifiesto_origen':
                if ($usaUbicaciones) {
                    break;
                }
                if ($tipo === 'manifiesto_destino') {
                    $filtrarCiudades($query, (array) $ciudadesDestino, $filtros['agencias_destino'] ?? [], 'destino');
                } elseif (($filtros['origen_legacy'] ?? false) && empty($filtros['agencias_origen'])) {
                    $applySucursalFilter($query);
                } else {
                    $filtrarCiudades($query, $origenes, $filtros['agencias_origen'] ?? [], 'origen');
                }
                break;

            case 'cobro_pendiente':
                if (! $usaUbicaciones) {
                    $query->whereIn('c.ciudad_destino', (array) $ciudadesDestino);
                }
                $query->where('c.id_forma_pago', 2)
                    ->where('c.estatus_cobro', 'Pendiente');
                break;

            case 'cobro_pagado':
                if (! $usaUbicaciones) {
                    $query->whereIn('c.ciudad_destino', (array) $ciudadesDestino);
                }
                $query->where('c.id_forma_pago', 2)
                    ->where('c.estatus_cobro', 'Cancelado');
                break;

            case 'cierres_diarios':
                $applySucursalFilter($query);
                if ($sucursalId !== null && $sucursalId !== '' && $origenes !== []) {
                    $query->whereIn('c.ciudad_origen', $origenes);
                }
                if ($criterioCierre === 'actualizado') {
                    $query->where('c.id_users_update', $usuarioId);
                } elseif ($criterioCierre === 'emitidas') {
                    $query->where('c.id_users', $usuarioId)->where('c.id_forma_pago', 1);
                } else {
                    $query->where('c.id_users_update', $usuarioId)->where('c.estatus_cobro', 'Cancelado');
                }
                break;

            case 'sucursal_xfacturar_canceladas':
                if (! $usaUbicaciones) {
                    $applySucursalFilter($query);
                }
                $query->where('c.id_forma_pago', 3)
                    ->where('c.estatus_cobro', 'Cancelado');
                break;

            case 'sucursal_xfacturar_xpagar':
                if (! $usaUbicaciones) {
                    $applySucursalFilter($query);
                }
                $query->where('c.id_forma_pago', 3)
                    ->where('c.estatus_cobro', 'Pendiente');
                break;

            case 'anuladas':
                // Ya filtró estado = '0' arriba
                break;
        }

        // Selección agrupada compatible con MySQL 8+ (ONLY_FULL_GROUP_BY)
        $guias = $query->select([
            'c.id_cabecera',
            'c.num_guia',
            'c.fecha_emision',
            'c.fecha_cancelacion',
            'c.updated_at',
            'c.ciudad_origen',
            'c.id_sucursal as sucursal_origen_id',
            's.nombre as agencia_origen',
            'cs.descripcion as ciudad_agencia',
            DB::raw("COALESCE(NULLIF(s.nombre, ''), c.ciudad_origen) as origen_reporte"),
            'c.ciudad_destino',
            'c.id_sucursal_destino as sucursal_destino_id',
            'sd.nombre as agencia_destino',
            'csd.descripcion as ciudad_agencia_destino',
            'c.nom_remitente',
            'c.nom_destinatario',
            'c.valor_guia',
            'c.estatus_cobro',
            'c.nota',
            'c.estado',
            'f.descripcion as forma_pago',
            'u.name as usuario_nombre',
            DB::raw('COALESCE(SUM(d.cantidad), 0) as cantidad'),
        ])
            ->groupBy([
                'c.id_cabecera',
                'c.num_guia',
                'c.fecha_emision',
                'c.fecha_cancelacion',
                'c.updated_at',
                'c.ciudad_origen',
                'c.id_sucursal',
                's.nombre',
                'cs.descripcion',
                'c.ciudad_destino',
                'c.id_sucursal_destino',
                'sd.nombre',
                'csd.descripcion',
                'c.nom_remitente',
                'c.nom_destinatario',
                'c.valor_guia',
                'c.estatus_cobro',
                'c.nota',
                'c.estado',
                'f.descripcion',
                'u.name',
            ])
            ->orderBy($tipo === 'cierres_diarios' && $criterioCierre === 'actualizado' ? 'c.updated_at' : ($tipo === 'cierres_diarios' && $criterioCierre !== 'emitidas' ? 'c.fecha_cancelacion' : 'c.fecha_emision'), 'asc')
            ->orderBy('c.id_cabecera', 'asc')
            ->get()
            ->each(function (object $guia) use ($tipo, $usaUbicaciones, $filtros): void {
                if ($usaUbicaciones || in_array($tipo, ['manifiesto_origen', 'manifiesto_destino'], true)) {
                    $guia->origen_completo = $this->formatearUbicacionManifiesto(
                        $guia->ciudad_origen,
                        $guia->agencia_origen,
                        $guia->ciudad_agencia,
                        $filtros['ubicaciones_resueltas_origen'] ?? [],
                        $guia->sucursal_origen_id,
                    );
                    $guia->destino_completo = $this->formatearUbicacionManifiesto(
                        $guia->ciudad_destino,
                        $guia->agencia_destino,
                        $guia->ciudad_agencia_destino,
                        $filtros['ubicaciones_resueltas_destino'] ?? [],
                        $guia->sucursal_destino_id,
                    );

                    return;
                }
                $guia->origen_completo = Cabecera::formatearOrigen(
                    $guia->agencia_origen,
                    $guia->ciudad_origen ?: $guia->ciudad_agencia,
                );
                $guia->destino_completo = Cabecera::formatearOrigen(
                    $guia->agencia_destino,
                    $guia->ciudad_destino ?: $guia->ciudad_agencia_destino,
                );
            });

        // Resumen agrupado por ruta (para manifiestos)
        $resumenRutas = $guias->groupBy(fn ($item) => $item->origen_completo.'|'.$item->destino_completo)
            ->map(function (Collection $grupo) {
                return (object) [
                    'ciudad_origen' => $grupo->first()->ciudad_origen,
                    'agencia_origen' => $grupo->first()->agencia_origen,
                    'origen_reporte' => $grupo->first()->origen_reporte,
                    'origen_completo' => $grupo->first()->origen_completo,
                    'ciudad_destino' => $grupo->first()->ciudad_destino,
                    'destino_completo' => $grupo->first()->destino_completo,
                    'total_guias' => $grupo->count(),
                    'total_bultos' => $grupo->sum('cantidad'),
                    'total_valor' => $grupo->sum('valor_guia'),
                ];
            })->values();

        return [
            'guias' => $guias,
            'total_valor' => $guias->sum('valor_guia'),
            'total_bultos' => $guias->sum('cantidad'),
            'total_guias' => $guias->count(),
            'resumenRutas' => $resumenRutas,
            'guiasXciudad' => $guias,
            'sumaXciudad' => $guias->sum('valor_guia'),
            'suma' => $guias->sum('valor_guia'),
            'contarXciudad' => $guias->count(),
            'guiasXenvio' => $guias,
            'guiasAnuladas' => $tipo === 'anuladas' ? $guias : collect(),
        ];
    }

    /**
     * @param  list<array{ciudad: string, sucursal_id: int|null, agencia: string|null, etiqueta: string}>  $ubicaciones
     */
    private function filtrarUbicaciones(Builder $query, array $ubicaciones, string $direccion, bool $manifiesto = false, bool $alternativa = false): void
    {
        if ($ubicaciones === []) {
            return;
        }

        $aplicar = function (Builder $query) use ($ubicaciones, $direccion, $manifiesto): void {
            foreach ($ubicaciones as $ubicacion) {
                if (empty($ubicacion['sucursal_id'])) {
                    $query->orWhere(function (Builder $query) use ($ubicacion, $direccion): void {
                        $query->where('c.ciudad_'.$direccion, $ubicacion['ciudad']);
                        if ($direccion === 'destino') {
                            $query->where(function (Builder $query): void {
                                $query->whereNull('c.id_sucursal_destino')->orWhere('c.id_sucursal_destino', 0);
                            });
                        }
                    });

                    continue;
                }

                $columnaSucursal = $direccion === 'origen' ? 'c.id_sucursal' : 'c.id_sucursal_destino';
                if (! $manifiesto) {
                    $query->orWhere(function (Builder $query) use ($ubicacion, $direccion, $columnaSucursal): void {
                        $query->where('c.ciudad_'.$direccion, $ubicacion['ciudad'])
                            ->where($columnaSucursal, $ubicacion['sucursal_id']);
                    });

                    continue;
                }

                $query->orWhere(function (Builder $query) use ($ubicacion, $direccion, $columnaSucursal): void {
                    $query->where($columnaSucursal, $ubicacion['sucursal_id'])
                        ->orWhere(function (Builder $query) use ($ubicacion, $direccion, $columnaSucursal): void {
                            $query->where(function (Builder $query) use ($columnaSucursal): void {
                                $query->whereNull($columnaSucursal)->orWhere($columnaSucursal, 0);
                            });
                            $columna = $this->columnaUbicacion($query, $direccion);
                            $textos = $this->textosUbicacion($ubicacion);
                            $query->whereIn(DB::raw($columna), $textos);
                        });
                });
            }
        };

        if ($alternativa) {
            $query->orWhere($aplicar);
        } else {
            $query->where($aplicar);
        }
    }

    /**
     * @param  array{ciudad: string, sucursal_id: int|null, agencia: string|null, etiqueta: string}  $ubicacion
     * @return list<string>
     */
    private function textosUbicacion(array $ubicacion): array
    {
        $ciudad = trim((string) $ubicacion['ciudad']);
        $agencia = trim((string) $ubicacion['agencia']);
        if ($agencia === '') {
            return [$this->normalizarTextoUbicacion($ciudad)];
        }

        $textos = [$agencia, $ciudad.' - '.$agencia, $agencia.' - '.$ciudad];
        $sinPrefijo = preg_replace('/^(AGENCIA|BODEGA)\s+/iu', '', $agencia) ?? $agencia;
        if ($this->normalizarTextoUbicacion($sinPrefijo) === $this->normalizarTextoUbicacion($ciudad)
            && preg_match('/^AGENCIA\s+/iu', $agencia) === 1) {
            $textos[] = $ciudad;
        }
        if (preg_match('/^AGENCIA\s+/iu', $agencia) === 1
            && preg_match('/^'.preg_quote($ciudad, '/').'\s+\d+$/iu', $sinPrefijo) === 1) {
            $textos[] = $sinPrefijo;
        }
        foreach (LegacyBranchCityAliases::ALIASES as $alias => $catalogo) {
            if ($catalogo['branch'] !== null && $this->normalizarTextoUbicacion($catalogo['branch']) === $this->normalizarTextoUbicacion($agencia)
                && $this->normalizarTextoUbicacion($catalogo['city']) === $this->normalizarTextoUbicacion($ciudad)) {
                $textos[] = $alias;
                $textos[] = $ciudad.' - '.$alias;
                $textos[] = $alias.' - '.$ciudad;
            }
        }

        return array_values(array_unique(array_map($this->normalizarTextoUbicacion(...), $textos)));
    }

    private function columnaUbicacion(Builder $query, string $direccion): string
    {
        $columna = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(c.ciudad_{$direccion})), '  ', ' '), '  ', ' '), '  ', ' '), ' -', '-'), '- ', '-'), ' - ', '-')";
        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $columna .= ' COLLATE utf8mb4_unicode_ci';
        }

        return $columna;
    }

    private function normalizarTextoUbicacion(string $texto): string
    {
        return Str::of($texto)->trim()->upper()->replaceMatches('/\s+/', ' ')->replaceMatches('/\s*-\s*/', '-')->toString();
    }

    /**
     * @param  list<array{ciudad: string, sucursal_id: int|null, agencia: string|null, etiqueta: string}>  $ubicaciones
     */
    private function formatearUbicacionManifiesto(?string $ciudad, ?string $agencia, ?string $ciudadAgencia, array $ubicaciones = [], int|string|null $sucursalId = null): string
    {
        $ciudad = trim((string) $ciudad);
        $ciudadAgencia = trim((string) $ciudadAgencia);
        $agencia = $agencia !== null ? trim($agencia) : null;
        if ($ciudad !== '' && $ciudadAgencia !== '' && mb_strtolower($ciudad) !== mb_strtolower($ciudadAgencia)) {
            $alias = LegacyBranchCityAliases::ALIASES[mb_strtoupper($ciudad)] ?? null;
            $seleccionada = $sucursalId !== null && collect($ubicaciones)->contains(fn (array $ubicacion): bool => (string) $ubicacion['sucursal_id'] === (string) $sucursalId);
            if ($seleccionada || ($alias !== null && $alias['branch'] !== null && $agencia !== null && $agencia !== ''
                && $this->normalizarTextoUbicacion($alias['branch']) === $this->normalizarTextoUbicacion($agencia)
                && $this->normalizarTextoUbicacion($alias['city']) === $this->normalizarTextoUbicacion($ciudadAgencia))) {
                $ciudad = $ciudadAgencia;
            } else {
                $agencia = null;
            }
        }
        if (($agencia === null || $agencia === '') && $ciudad !== '') {
            $texto = Str::ascii($this->normalizarTextoUbicacion($ciudad));
            $coincidencias = collect($ubicaciones)->filter(fn (array $ubicacion): bool => ! empty($ubicacion['sucursal_id'])
                && in_array($texto, array_map(fn (string $valor): string => Str::ascii($valor), $this->textosUbicacion($ubicacion)), true));
            if ($coincidencias->count() === 1) {
                $ubicacion = $coincidencias->first();
                $ciudad = $ubicacion['ciudad'];
                $agencia = $ubicacion['agencia'];
            }
        }

        return Cabecera::formatearOrigen($ciudad !== '' ? $ciudad : $ciudadAgencia, $agencia);
    }
}

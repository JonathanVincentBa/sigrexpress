<?php

namespace App\Services;

use App\Models\Cabecera;
use App\Models\Ciudad;
use App\Models\Scopes\AssignedBranchScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GuideReportService
{
    public function direccionCiudad(string $tipo): ?string
    {
        return match ($tipo) {
            'manifiesto_origen', 'sucursal_xfacturar_canceladas', 'sucursal_xfacturar_xpagar' => 'origen',
            'manifiesto_destino', 'cobro_pendiente', 'cobro_pagado' => 'destino',
            default => null,
        };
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
        if ($tipo === 'cierres_diarios') {
            return $this->obtenerCierreDiarioUsuario(
                (int) ($filtros['id_users'] ?? 0),
                $filtros['fecha_inicio'],
                $filtros['fecha_final'],
                isset($filtros['id_sucursal']) ? (int) $filtros['id_sucursal'] : null,
                $filtros['criterio'] ?? 'canceladas',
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
        if (! in_array($criterio, ['canceladas', 'emitidas'], true)) {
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

        // Base Query segura con relación a sucursal y ciudad de origen
        $query = DB::table('cabecera as c')
            ->join('formas_pago as f', 'c.id_forma_pago', '=', 'f.id_formas_pago')
            ->leftJoin('sucursal as s', 'c.id_sucursal', '=', 's.id_sucursal')
            ->leftJoin('ciudad as cs', 's.id_ciudad', '=', 'cs.id_ciudad')
            ->leftJoin('sucursal as sd', 'c.id_sucursal_destino', '=', 'sd.id_sucursal')
            ->leftJoin('ciudad as csd', 'sd.id_ciudad', '=', 'csd.id_ciudad')
            ->leftJoin('detalle as d', function ($join) {
                $join->on('c.id_cabecera', '=', 'd.id_cabecera')
                    ->whereNull('d.deleted_at');
            })
            ->leftJoin('users as u', 'c.id_users', '=', 'u.id');

        if ($tipo === 'cierres_diarios') {
            $fechaCierre = $criterioCierre === 'emitidas' ? 'c.fecha_emision' : 'c.fecha_cancelacion';
            $query->whereNull('c.deleted_at')
                ->whereNotNull($fechaCierre)
                ->where($fechaCierre, '>=', CarbonImmutable::parse($desde)->toDateString().' 00:00:00')
                ->where($fechaCierre, '<', CarbonImmutable::parse($hasta)->addDay()->toDateString().' 00:00:00');
        } else {
            $query->whereBetween(DB::raw('DATE(c.fecha_emision)'), [$desde, $hasta]);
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

            $ids = array_map('intval', array_filter($origenes, 'is_numeric'));

            $q->where(function ($origen) use ($origenes, $ids) {
                $origen->whereIn('c.ciudad_origen', $origenes)
                    ->orWhereIn('s.nombre', $origenes);

                if ($ids !== []) {
                    $origen->orWhereIn('c.id_sucursal', $ids);
                }
            });
        };

        if (in_array($tipo, ['manifiesto_origen', 'manifiesto_destino'], true) && ! array_key_exists('ubicaciones_resueltas_origen', $filtros)) {
            $idsAgencias = array_merge($filtros['agencias_origen'] ?? [], $filtros['agencias_destino'] ?? []);
            $agenciasPorCiudad = DB::table('sucursal as s')
                ->join('ciudad as ciudad', 'ciudad.id_ciudad', '=', 's.id_ciudad')
                ->whereIn('s.id_sucursal', $idsAgencias)
                ->get(['s.id_sucursal', 'ciudad.descripcion'])
                ->groupBy('descripcion');

            $filtrarCiudades = function ($query, array $ciudades, array $agencias, string $columnaCiudad, string $columnaSucursal) use ($agenciasPorCiudad): void {
                if ($ciudades === []) {
                    return;
                }

                $query->where(function ($query) use ($ciudades, $agencias, $columnaCiudad, $columnaSucursal, $agenciasPorCiudad): void {
                    $ciudadesSinRestriccion = [];
                    foreach ($ciudades as $ciudad) {
                        $ids = $agenciasPorCiudad->get($ciudad, collect())
                            ->pluck('id_sucursal')
                            ->intersect($agencias)
                            ->values()
                            ->all();
                        if ($ids === []) {
                            $ciudadesSinRestriccion[] = $ciudad;

                            continue;
                        }
                        $query->orWhere(function ($query) use ($ciudad, $ids, $columnaCiudad, $columnaSucursal): void {
                            $query->where($columnaCiudad, $ciudad);
                            $query->whereIn($columnaSucursal, $ids);
                        });
                    }
                    if ($ciudadesSinRestriccion !== []) {
                        $query->orWhereIn($columnaCiudad, $ciudadesSinRestriccion);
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

        if ($usaUbicaciones) {
            foreach (['origen', 'destino'] as $direccion) {
                $ubicaciones = $filtros['ubicaciones_resueltas_'.$direccion] ?? [];
                if ($tipo === 'manifiesto_destino' && $direccion === 'destino') {
                    $this->filtrarDestinoManifiesto($query, $ubicaciones);
                } else {
                    $this->filtrarUbicaciones($query, $ubicaciones, $direccion);
                }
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

                // --- BLOQUE MANIFIESTOS Y VARIOS ---
            case 'manifiesto_destino':
            case 'manifiesto_origen':
                if ($usaUbicaciones) {
                    break;
                }
                if (($filtros['origen_legacy'] ?? false) && empty($filtros['agencias_origen'])) {
                    $applySucursalFilter($query);
                } else {
                    $filtrarCiudades($query, $origenes, $filtros['agencias_origen'] ?? [], 'c.ciudad_origen', 'c.id_sucursal');
                }
                $filtrarCiudades($query, (array) $ciudadesDestino, $filtros['agencias_destino'] ?? [], 'c.ciudad_destino', 'c.id_sucursal_destino');
                break;

            case 'cobro_pendiente':
                if ($usaUbicaciones) {
                    $query->whereNull('c.deleted_at');
                }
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
                if ($criterioCierre === 'emitidas') {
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
            'c.ciudad_origen',
            's.nombre as agencia_origen',
            'cs.descripcion as ciudad_agencia',
            DB::raw("COALESCE(NULLIF(s.nombre, ''), c.ciudad_origen) as origen_reporte"),
            'c.ciudad_destino',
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
                'c.ciudad_origen',
                's.nombre',
                'cs.descripcion',
                'c.ciudad_destino',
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
            ->orderBy($tipo === 'cierres_diarios' && $criterioCierre !== 'emitidas' ? 'c.fecha_cancelacion' : 'c.fecha_emision', 'asc')
            ->orderBy('c.id_cabecera', 'asc')
            ->get()
            ->each(function (object $guia) use ($tipo, $usaUbicaciones): void {
                if ($usaUbicaciones || in_array($tipo, ['manifiesto_origen', 'manifiesto_destino'], true)) {
                    $guia->origen_completo = $this->formatearUbicacionManifiesto(
                        $guia->ciudad_origen,
                        $guia->agencia_origen,
                        $guia->ciudad_agencia,
                    );
                    $guia->destino_completo = $this->formatearUbicacionManifiesto(
                        $guia->ciudad_destino,
                        $guia->agencia_destino,
                        $guia->ciudad_agencia_destino,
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
        ];
    }

    /**
     * @param  list<array{ciudad: string, sucursal_id: int|null, agencia: string|null, etiqueta: string}>  $ubicaciones
     */
    private function filtrarDestinoManifiesto(Builder $query, array $ubicaciones): void
    {
        if ($ubicaciones === []) {
            return;
        }

        $columna = 'UPPER(TRIM(c.ciudad_destino))';
        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $columna .= ' COLLATE utf8mb4_unicode_ci';
        }

        $query->where(function (Builder $query) use ($ubicaciones, $columna): void {
            foreach ($ubicaciones as $ubicacion) {
                if (empty($ubicacion['sucursal_id'])) {
                    $query->orWhere(function (Builder $query) use ($ubicacion): void {
                        $query->where('c.ciudad_destino', $ubicacion['ciudad'])
                            ->where(function (Builder $query): void {
                                $query->whereNull('c.id_sucursal_destino')->orWhere('c.id_sucursal_destino', 0);
                            });
                    });

                    continue;
                }

                $agencia = trim((string) $ubicacion['agencia']);
                if ($agencia === '') {
                    throw ValidationException::withMessages(['ubicaciones_destino' => 'La agencia seleccionada no tiene nombre.']);
                }

                $query->orWhere(function (Builder $query) use ($ubicacion, $columna, $agencia): void {
                    $query->where(function (Builder $query) use ($ubicacion, $columna, $agencia): void {
                        $query->where('c.id_sucursal_destino', $ubicacion['sucursal_id'])
                            ->orWhere(function (Builder $query) use ($columna, $agencia): void {
                                $query->where(function (Builder $query): void {
                                    $query->whereNull('c.id_sucursal_destino')->orWhere('c.id_sucursal_destino', 0);
                                })->whereRaw($columna.' LIKE UPPER(?)', ['%'.$agencia.'%']);
                            });
                    });
                });
            }
        });
    }

    /**
     * @param  list<array{ciudad: string, sucursal_id: int|null, agencia: string|null, etiqueta: string}>  $ubicaciones
     */
    private function filtrarUbicaciones(Builder $query, array $ubicaciones, string $direccion): void
    {
        if ($ubicaciones === []) {
            return;
        }

        $query->where(function ($query) use ($ubicaciones, $direccion): void {
            $sinSucursal = [];
            $conSucursal = [];
            foreach ($ubicaciones as $ubicacion) {
                if (empty($ubicacion['sucursal_id'])) {
                    $sinSucursal[] = $ubicacion['ciudad'];
                } else {
                    $conSucursal[$ubicacion['ciudad']][] = $ubicacion['sucursal_id'];
                }
            }
            if ($sinSucursal !== []) {
                $query->orWhere(function ($query) use ($sinSucursal, $direccion): void {
                    $query->whereIn('c.ciudad_'.$direccion, $sinSucursal);
                    if ($direccion === 'destino') {
                        $query->where(function ($query): void {
                            $query->whereNull('c.id_sucursal_destino')->orWhere('c.id_sucursal_destino', 0);
                        });
                    }
                });
            }
            foreach ($conSucursal as $ciudad => $sucursales) {
                $query->orWhere(function ($query) use ($ciudad, $sucursales, $direccion): void {
                    $columnaSucursal = $direccion === 'origen' ? 'c.id_sucursal' : 'c.id_sucursal_destino';
                    $query->where('c.ciudad_'.$direccion, $ciudad)->whereIn($columnaSucursal, $sucursales);
                });
            }
        });
    }

    private function formatearUbicacionManifiesto(?string $ciudad, ?string $agencia, ?string $ciudadAgencia): string
    {
        $ciudad = trim((string) $ciudad);
        $ciudadAgencia = trim((string) $ciudadAgencia);
        if ($ciudad !== '' && $ciudadAgencia !== '' && mb_strtolower($ciudad) !== mb_strtolower($ciudadAgencia)) {
            $agencia = null;
        }

        return Cabecera::formatearOrigen($ciudad !== '' ? $ciudad : $ciudadAgencia, $agencia);
    }
}

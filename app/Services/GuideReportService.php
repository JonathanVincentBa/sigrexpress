<?php

namespace App\Services;

use App\Models\Cabecera;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GuideReportService
{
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
            );
        }

        return $this->consultarDatos($tipo, $filtros);
    }

    public function obtenerCierreDiarioUsuario(
        int $usuarioId,
        string $fechaInicio,
        string $fechaFinal,
        ?int $sucursalId = null,
    ): array {
        return $this->consultarDatos('cierres_diarios', [
            'id_users' => $usuarioId,
            'fecha_inicio' => $fechaInicio,
            'fecha_final' => $fechaFinal,
            'id_sucursal' => $sucursalId,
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
            ->leftJoin('users as u', 'c.id_users', '=', 'u.id')
            ->whereBetween(DB::raw('DATE(c.fecha_emision)'), [$desde, $hasta]);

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

        // Filtro de estado (solo anuladas usa estado = 0)
        if ($tipo === 'anuladas') {
            $query->where('c.estado', '0');
        } else {
            $query->where('c.estado', '1');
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
                $query->whereIn('c.ciudad_destino', (array) $ciudadesDestino);
                break;

            case 'manifiesto_origen':
                $applySucursalFilter($query);
                break;

            case 'cobro_pendiente':
                $query->whereIn('c.ciudad_destino', (array) $ciudadesDestino)
                    ->where('c.id_forma_pago', 2)
                    ->where('c.estatus_cobro', 'Pendiente');
                break;

            case 'cobro_pagado':
                $query->whereIn('c.ciudad_destino', (array) $ciudadesDestino)
                    ->where('c.id_forma_pago', 2)
                    ->where('c.estatus_cobro', 'Cancelado');
                break;

            case 'cierres_diarios':
                $applySucursalFilter($query);
                $query->where('c.id_users', $usuarioId)
                    ->where('c.id_forma_pago', 1);
                break;

            case 'sucursal_xfacturar_canceladas':
                $applySucursalFilter($query);
                $query->where('c.id_forma_pago', 3)
                    ->where('c.estatus_cobro', 'Cancelado');
                break;

            case 'sucursal_xfacturar_xpagar':
                $applySucursalFilter($query);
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
            ->orderBy('c.fecha_emision', 'asc')
            ->orderBy('c.id_cabecera', 'asc')
            ->get()
            ->each(function (object $guia): void {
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
        ];
    }
}

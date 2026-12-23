-- Ejecutar en jhetro-admin_Sigrexpress, en una única sesión de phpMyAdmin.
-- Ajustar el rango de la discrepancia. Ambas fechas son inclusivas.
SET @desde = '2026-12-01';
SET @hasta = '2026-12-21';

WITH
direcciones (direccion) AS (
    SELECT 'origen' UNION ALL SELECT 'destino'
),
selecciones AS (
    SELECT s.id_sucursal, c.descripcion AS ciudad, s.nombre AS agencia,
           (s.deleted_at IS NULL AND c.deleted_at IS NULL AND c.estado = '1') AS catalogo_disponible,
           CASE WHEN s.id_sucursal = 24 THEN 'TUMBACO'
                WHEN s.nombre = 'Bodega Cuenca' THEN 'BODEGA CUENCA'
                WHEN s.nombre = 'Agencia Riobamba 2' THEN 'RIOBAMBA 2'
                ELSE NULL END AS alias
    FROM sucursal s
    JOIN ciudad c ON c.id_ciudad = s.id_ciudad
    WHERE s.id_sucursal = 24
       OR s.nombre COLLATE utf8mb4_unicode_ci IN
          ('Agencia Riobamba', 'Agencia Riobamba 2', 'Agencia Cuenca', 'Bodega Cuenca')
),
filas AS (
    SELECT x.id_sucursal, x.ciudad, x.agencia, x.alias, x.catalogo_disponible, d.direccion,
           c.id_cabecera, c.num_guia, c.fecha_emision, c.estado, c.deleted_at,
           IF(d.direccion = 'origen', c.id_sucursal, c.id_sucursal_destino) AS sucursal_guia,
           IF(d.direccion = 'origen', c.ciudad_origen, c.ciudad_destino) AS ciudad_guia,
           f.id_formas_pago, det.filas AS filas_detalle, sguia.id_sucursal AS id_catalogo
    FROM selecciones x
    CROSS JOIN direcciones d
    JOIN cabecera c ON (
        (d.direccion = 'origen' AND c.id_sucursal = x.id_sucursal)
        OR (d.direccion = 'destino' AND c.id_sucursal_destino = x.id_sucursal)
        OR (d.direccion = 'origen' AND c.ciudad_origen COLLATE utf8mb4_unicode_ci IN (x.ciudad, x.agencia, x.alias))
        OR (d.direccion = 'destino' AND c.ciudad_destino COLLATE utf8mb4_unicode_ci IN (x.ciudad, x.agencia, x.alias))
        OR (d.direccion = 'origen' AND c.ciudad_origen COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', x.agencia, '%'))
        OR (d.direccion = 'destino' AND c.ciudad_destino COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', x.agencia, '%'))
    )
    LEFT JOIN formas_pago f ON f.id_formas_pago = c.id_forma_pago
    LEFT JOIN sucursal sguia ON sguia.id_sucursal = IF(d.direccion = 'origen', c.id_sucursal, c.id_sucursal_destino)
    LEFT JOIN (SELECT id_cabecera, COUNT(*) AS filas FROM detalle WHERE deleted_at IS NULL GROUP BY id_cabecera) det
        ON det.id_cabecera = c.id_cabecera
    WHERE c.fecha_emision >= CONCAT(@desde, ' 00:00:00')
      AND c.fecha_emision < CONCAT(DATE_ADD(@hasta, INTERVAL 1 DAY), ' 00:00:00')
),
normalizadas AS (
    SELECT *,
           REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(ciudad_guia)), '  ', ' '), '  ', ' '), '  ', ' '), ' -', '-'), '- ', '-'), ' - ', '-') COLLATE utf8mb4_unicode_ci AS texto,
           REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(ciudad)), '  ', ' '), '  ', ' '), '  ', ' '), ' -', '-'), '- ', '-'), ' - ', '-') COLLATE utf8mb4_unicode_ci AS ciudad_catalogo,
           REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(agencia)), '  ', ' '), '  ', ' '), '  ', ' '), ' -', '-'), '- ', '-'), ' - ', '-') COLLATE utf8mb4_unicode_ci AS agencia_catalogo,
           REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(alias)), '  ', ' '), '  ', ' '), '  ', ' '), ' -', '-'), '- ', '-'), ' - ', '-') COLLATE utf8mb4_unicode_ci AS alias_catalogo,
           (id_formas_pago IS NULL) AS sin_forma_pago,
           (filas_detalle IS NULL) AS sin_detalle,
           (filas_detalle > 1) AS detalle_multiple,
           (sucursal_guia IS NOT NULL AND sucursal_guia <> 0 AND id_catalogo IS NULL) AS sin_catalogo
    FROM filas
),
comparadas AS (
    SELECT *,
           COALESCE(sucursal_guia = id_sucursal, 0) AS id_exacto,
           (sucursal_guia IS NULL) AS id_null,
           COALESCE(sucursal_guia = 0, 0) AS id_cero,
           COALESCE(sucursal_guia IS NOT NULL AND sucursal_guia <> 0 AND sucursal_guia <> id_sucursal, 0) AS id_distinto,
           COALESCE(texto = ciudad_catalogo, 0) AS texto_ciudad,
           COALESCE(texto = agencia_catalogo OR texto = CONCAT(ciudad_catalogo, '-', agencia_catalogo)
            OR texto = CONCAT(agencia_catalogo, '-', ciudad_catalogo)
            OR (alias_catalogo IS NOT NULL AND (texto = alias_catalogo OR texto = CONCAT(ciudad_catalogo, '-', alias_catalogo)))
            OR (agencia_catalogo = CONCAT('AGENCIA ', ciudad_catalogo) AND texto = ciudad_catalogo), 0) AS texto_agencia
    FROM normalizadas
),
reglas AS (
    SELECT *, (id_exacto OR ((id_null OR id_cero) AND texto_agencia)) AS entra,
           (id_exacto AND NOT texto_ciudad AND NOT texto_agencia) AS id_sin_texto,
           (id_distinto AND texto_agencia) AS texto_con_id_distinto
    FROM comparadas
)
SELECT direccion, id_sucursal, ciudad, agencia, catalogo_disponible,
       COUNT(DISTINCT id_cabecera) AS candidatos,
       COUNT(DISTINCT CASE WHEN estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS base_activa,
       COUNT(DISTINCT CASE WHEN estado <> '1' OR estado IS NULL THEN id_cabecera END) AS estado_no_activo,
       COUNT(DISTINCT CASE WHEN deleted_at IS NOT NULL THEN id_cabecera END) AS eliminadas,
       COUNT(DISTINCT CASE WHEN id_exacto AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS id_exacto,
       COUNT(DISTINCT CASE WHEN texto_ciudad AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS texto_ciudad,
       COUNT(DISTINCT CASE WHEN texto_agencia AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS texto_agencia,
       COUNT(DISTINCT CASE WHEN id_null AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS id_null,
       COUNT(DISTINCT CASE WHEN id_cero AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS id_cero,
       COUNT(DISTINCT CASE WHEN id_distinto AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS id_distinto,
       COUNT(DISTINCT CASE WHEN sin_catalogo AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS id_sin_catalogo,
       COUNT(DISTINCT CASE WHEN id_sin_texto AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS id_sin_texto,
       COUNT(DISTINCT CASE WHEN texto_con_id_distinto AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS texto_con_id_distinto,
       COUNT(DISTINCT CASE WHEN sin_forma_pago AND entra AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS sin_forma_pago,
       COUNT(DISTINCT CASE WHEN sin_detalle AND entra AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS sin_detalle,
       COUNT(DISTINCT CASE WHEN detalle_multiple AND entra AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS detalle_multiple,
       COUNT(DISTINCT CASE WHEN entra AND estado = '1' AND deleted_at IS NULL THEN id_cabecera END) AS total_reporte
FROM reglas
GROUP BY direccion, id_sucursal, ciudad, agencia, catalogo_disponible
ORDER BY ciudad, agencia, direccion;

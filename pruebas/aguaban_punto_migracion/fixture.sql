USE aguaban_qa;

INSERT INTO adm_usuario VALUES (1);
INSERT INTO com_cliente VALUES (1);
INSERT INTO dp_colonia_postal VALUES (1);
INSERT INTO aguaban_ruta (id, codigo, descripcion, dp_colonia_postal_id, adm_usuario_id)
VALUES (1, 'R-TEST', 'Ruta sintética', 1, 1);

INSERT INTO aguaban_medidor (id, numero_serie, marca)
VALUES (11, 'M-0011', 'Pruebas'), (12, 'M-0012', 'Pruebas'), (19, 'M-0019', 'Pruebas');

INSERT INTO aguaban_cat_anomalia (id, codigo, descripcion)
VALUES (1, 'INC-TEST', 'Anomalía sintética');

INSERT INTO aguaban_toma
    (id, codigo_toma, tipo_punto, com_cliente_id, cliente_nombre, aguaban_medidor_id,
    aguaban_ruta_id, direccion_servicio, latitud, longitud, status)
VALUES
    (21, 'T-021', 'toma', 1, 'Cliente ficticio', 11, 1, 'Dirección sintética 21', 25.002, -103.001, 'activo'),
    (22, 'T-022', 'cisterna', 1, 'Cliente ficticio', 12, 1, 'Dirección sintética 22', NULL, NULL, 'activo'),
    (23, 'T-023', 'pozo', 1, 'Cliente ficticio', NULL, 1, 'Dirección sintética 23', NULL, NULL, 'inactivo');

INSERT INTO aguaban_lectura
    (id, uuid, aguaban_toma_id, adm_usuario_id, aguaban_cat_anomalia_id, periodo_anio,
    periodo_mes, lectura_anterior, lectura_actual, consumo_calculado_m3, fecha_lectura_campo)
VALUES
    (31, '10000000-0000-4000-8000-000000000031', 21, 1, NULL, 2026, 1, 100.000, 120.000, 20.00, '2026-01-20 10:00:00'),
    (32, '10000000-0000-4000-8000-000000000032', 22, 1, 1, 2026, 1, 19.000, NULL, NULL, '2026-01-20 11:00:00'),
    (33, '10000000-0000-4000-8000-000000000033', 23, 1, NULL, 2026, 1, 0.000, 5.000, 5.00, '2026-01-20 12:00:00');

INSERT INTO aguaban_lectura_evidencia
    (id, uuid, aguaban_lectura_id, aguaban_lectura_uuid, sha256_hash, ruta_almacenamiento, tamano_bytes)
VALUES (41, '10000000-0000-4000-8000-000000000041', 31, '10000000-0000-4000-8000-000000000031',
    REPEAT('a', 64), 'prueba/fixture.jpg', 20);

UPDATE aguaban_toma SET status_servicio = 'suspendido' WHERE id = 22;

UPDATE aguaban_toma SET fecha_update = '2026-01-01 00:00:00';
UPDATE aguaban_medidor SET fecha_update = '2026-01-02 00:00:00';
UPDATE aguaban_lectura SET fecha_update = '2026-01-03 00:00:00';

CREATE TABLE fc_emision_operacion_api (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT NOT NULL,
    grupo_id BIGINT NOT NULL,
    factura_id BIGINT NULL,
    operacion VARCHAR(40) NOT NULL,
    clave CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    correlacion VARCHAR(120) NULL,
    version_anterior CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    version_nueva CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ajuste JSON NULL,
    respuesta JSON NULL,
    http_estado SMALLINT UNSIGNED NULL,
    fecha_alta DATETIME(6) NOT NULL,
    UNIQUE KEY emision_api_idempotencia (usuario_id,clave),
    KEY emision_api_historial (factura_id,fecha_alta,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

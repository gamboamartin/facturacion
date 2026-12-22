CREATE TABLE com_cliente_operacion_api (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    interfaz CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    usuario_id BIGINT NOT NULL,
    grupo_id BIGINT NOT NULL,
    cliente_id BIGINT NULL,
    operacion VARCHAR(100) NOT NULL,
    campos JSON NOT NULL,
    clave CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    correlacion VARCHAR(120) NOT NULL,
    http_estado SMALLINT UNSIGNED NULL,
    respuesta JSON NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY cliente_api_idempotencia (interfaz, usuario_id, clave),
    KEY cliente_api_historial (cliente_id, fecha_alta),
    KEY cliente_api_correlacion (correlacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

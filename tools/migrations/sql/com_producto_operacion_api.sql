CREATE TABLE com_producto_operacion_api (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    interfaz CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    usuario_id BIGINT NOT NULL,
    grupo_id BIGINT NOT NULL,
    producto_id BIGINT NULL,
    cliente_id BIGINT NULL,
    operacion VARCHAR(40) NOT NULL,
    recurso VARCHAR(80) NULL,
    clave CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    anterior JSON NULL,
    nuevo JSON NULL,
    http_estado SMALLINT UNSIGNED NULL,
    respuesta JSON NULL,
    fecha_alta DATETIME(6) NOT NULL,
    UNIQUE KEY producto_api_idempotencia (interfaz, usuario_id, clave),
    KEY producto_api_historial (producto_id, fecha_alta, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

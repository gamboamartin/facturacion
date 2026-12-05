-- Auditoría operativa, sin llaves fiscales ni cambios a comprobantes existentes.
-- No se guardan XML, credenciales, respuestas crudas ni datos de clientes.
CREATE TABLE fc_timbrado_historial (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    factura_id BIGINT NOT NULL,
    intento CHAR(32) NOT NULL,
    evento VARCHAR(32) NOT NULL,
    estado VARCHAR(24) NOT NULL,
    uuid VARCHAR(64) NOT NULL DEFAULT '',
    codigo VARCHAR(64) NOT NULL DEFAULT '',
    mensaje VARCHAR(500) NOT NULL DEFAULT '',
    confirmado_no_emitido TINYINT UNSIGNED NOT NULL DEFAULT 0,
    codigo_pac VARCHAR(64) NOT NULL DEFAULT '',
    huella_respuesta CHAR(64) NOT NULL DEFAULT '',
    usuario_id BIGINT NOT NULL DEFAULT 0,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY factura_intento_historial (factura_id,intento,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

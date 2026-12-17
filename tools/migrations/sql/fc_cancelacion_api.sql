CREATE TABLE IF NOT EXISTS fc_cancelacion_api (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    fc_factura_id BIGINT NOT NULL,
    adm_usuario_id BIGINT NOT NULL,
    uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    motivo_id BIGINT NOT NULL,
    motivo CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    uuid_sustitucion CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    estado ENUM('ENVIANDO','PENDIENTE','POR_VERIFICAR','CANCELADA','RECHAZADA') NOT NULL,
    acuse MEDIUMTEXT NULL,
    fecha_alta DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_update DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    consultada_en DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fc_cancelacion_api_factura_uuid (fc_factura_id, uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

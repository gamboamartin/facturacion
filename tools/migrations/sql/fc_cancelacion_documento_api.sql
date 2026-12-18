CREATE TABLE IF NOT EXISTS fc_cancelacion_documento_api (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    seccion ENUM('fc_nota_credito','fc_complemento_pago') NOT NULL,
    documento_id BIGINT NOT NULL,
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
    UNIQUE KEY cancelacion_documento_api_uuid (seccion, documento_id, uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

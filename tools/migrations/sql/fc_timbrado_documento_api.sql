CREATE TABLE IF NOT EXISTS fc_timbrado_documento_api (
    seccion ENUM('fc_nota_credito','fc_complemento_pago') NOT NULL,
    documento_id BIGINT NOT NULL,
    adm_usuario_id BIGINT NOT NULL,
    fecha_envio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (seccion, documento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

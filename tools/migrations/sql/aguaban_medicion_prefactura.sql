CREATE TABLE IF NOT EXISTS aguaban_medicion_prefactura (
    cierre_id BIGINT NOT NULL PRIMARY KEY,
    prefactura_id BIGINT NOT NULL,
    partida INT UNSIGNED NOT NULL,
    solicitud_id BIGINT DEFAULT NULL,
    revision_envio INT DEFAULT NULL,
    usuario_id BIGINT NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_medicion_prefactura_partida (prefactura_id, partida),
    FOREIGN KEY (cierre_id) REFERENCES aguaban_medicion_cierre (id),
    FOREIGN KEY (prefactura_id) REFERENCES fc_prefactura (id),
    FOREIGN KEY (solicitud_id) REFERENCES fc_prefactura_validacion_solicitud (id),
    FOREIGN KEY (usuario_id) REFERENCES adm_usuario (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

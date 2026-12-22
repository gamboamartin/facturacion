CREATE TABLE IF NOT EXISTS aguaban_medicion_cierre (
    id BIGINT NOT NULL AUTO_INCREMENT,
    punto_id BIGINT NOT NULL,
    desde DATE NOT NULL,
    hasta DATE NOT NULL,
    volumen_m3 DECIMAL(16,3) NOT NULL,
    snapshot JSON NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'cerrado',
    usuario_id BIGINT NOT NULL,
    observaciones VARCHAR(500) NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_aguaban_medicion_cierre_periodo (punto_id, desde, hasta),
    CONSTRAINT fk_aguaban_medicion_cierre_punto FOREIGN KEY (punto_id) REFERENCES aguaban_punto_medicion(id),
    CONSTRAINT fk_aguaban_medicion_cierre_usuario FOREIGN KEY (usuario_id) REFERENCES adm_usuario(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aguaban_medicion_lectura_revision (
    id BIGINT NOT NULL AUTO_INCREMENT,
    lectura_id BIGINT NOT NULL,
    usuario_id BIGINT NOT NULL,
    accion VARCHAR(16) NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    valor_anterior DECIMAL(12,3) NULL,
    valor_nuevo DECIMAL(12,3) NULL,
    estado_anterior VARCHAR(20) NOT NULL,
    estado_nuevo VARCHAR(20) NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_aguaban_medicion_revision_lectura (lectura_id, id),
    CONSTRAINT fk_aguaban_medicion_revision_lectura FOREIGN KEY (lectura_id) REFERENCES aguaban_lectura(id),
    CONSTRAINT fk_aguaban_medicion_revision_usuario FOREIGN KEY (usuario_id) REFERENCES adm_usuario(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aguaban_medicion_config (
    punto_id BIGINT NOT NULL,
    tolerancia_m3 DECIMAL(12,3) NOT NULL,
    usuario_id BIGINT NOT NULL,
    fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (punto_id),
    CONSTRAINT fk_aguaban_medicion_config_punto FOREIGN KEY (punto_id) REFERENCES aguaban_punto_medicion(id),
    CONSTRAINT fk_aguaban_medicion_config_usuario FOREIGN KEY (usuario_id) REFERENCES adm_usuario(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aguaban_medicion_intervalo_revision (
    id BIGINT NOT NULL AUTO_INCREMENT,
    punto_id BIGINT NOT NULL,
    fecha DATE NOT NULL,
    modo VARCHAR(16) NOT NULL,
    huella CHAR(64) NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    usuario_id BIGINT NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_aguaban_medicion_intervalo_revision (punto_id, fecha, modo, huella),
    CONSTRAINT fk_aguaban_medicion_intervalo_punto FOREIGN KEY (punto_id) REFERENCES aguaban_punto_medicion(id),
    CONSTRAINT fk_aguaban_medicion_intervalo_usuario FOREIGN KEY (usuario_id) REFERENCES adm_usuario(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aguaban_medicion_sustitucion (
    id BIGINT NOT NULL AUTO_INCREMENT,
    punto_id BIGINT NOT NULL,
    lectura_retiro_id BIGINT NOT NULL,
    lectura_instalacion_id BIGINT NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    usuario_id BIGINT NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_aguaban_medicion_sustitucion_retiro (lectura_retiro_id),
    UNIQUE KEY uq_aguaban_medicion_sustitucion_instalacion (lectura_instalacion_id),
    KEY idx_aguaban_medicion_sustitucion_punto (punto_id),
    CONSTRAINT fk_aguaban_medicion_sustitucion_punto FOREIGN KEY (punto_id) REFERENCES aguaban_punto_medicion(id),
    CONSTRAINT fk_aguaban_medicion_sustitucion_retiro FOREIGN KEY (lectura_retiro_id) REFERENCES aguaban_lectura(id),
    CONSTRAINT fk_aguaban_medicion_sustitucion_inst FOREIGN KEY (lectura_instalacion_id) REFERENCES aguaban_lectura(id),
    CONSTRAINT fk_aguaban_medicion_sustitucion_usuario FOREIGN KEY (usuario_id) REFERENCES adm_usuario(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

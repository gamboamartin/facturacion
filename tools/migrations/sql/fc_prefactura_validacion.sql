-- Opcional por interfaz; sin alteraciones fiscales, sin concesiones de permisos.
CREATE TABLE fc_prefactura_validacion_config (
 id TINYINT NOT NULL PRIMARY KEY,
 exigir_prefactura TINYINT UNSIGNED NOT NULL DEFAULT 0,
 permitir_excepciones TINYINT UNSIGNED NOT NULL DEFAULT 0,
 revision INT NOT NULL DEFAULT 1,
 usuario_update_id BIGINT NOT NULL DEFAULT 0,
 fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO fc_prefactura_validacion_config(id) VALUES(1);
CREATE TABLE fc_prefactura_validacion_proceso (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 codigo VARCHAR(32) NOT NULL,
 version INT NOT NULL,
 revision INT NOT NULL DEFAULT 1,
 activo TINYINT UNSIGNED NOT NULL DEFAULT 0,
 prioridad INT NOT NULL DEFAULT 0,
 configuracion LONGTEXT NOT NULL,
 usuario_alta_id BIGINT NOT NULL,
 fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_pf_validacion_version(codigo,version),
 KEY idx_pf_validacion_activo(activo,prioridad,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE fc_prefactura_validacion_solicitud (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 prefactura_id BIGINT NOT NULL,
 proceso_id BIGINT NOT NULL,
 revision_prefactura INT NOT NULL,
 huella_prefactura CHAR(64) NOT NULL,
 factura_id BIGINT DEFAULT NULL,
 huella_factura CHAR(64) DEFAULT NULL,
 tipo_documento VARCHAR(20) NOT NULL,
 snapshot LONGTEXT NOT NULL,
 estado VARCHAR(20) NOT NULL DEFAULT 'en_revision',
 revision INT NOT NULL DEFAULT 1,
 solicitante_id BIGINT NOT NULL,
 fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_pf_validacion_solicitud(prefactura_id,id),
 KEY idx_pf_validacion_factura(factura_id,id),
 CONSTRAINT fk_pf_validacion_origen FOREIGN KEY(prefactura_id) REFERENCES fc_prefactura(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pf_validacion_proceso FOREIGN KEY(proceso_id) REFERENCES fc_prefactura_validacion_proceso(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE fc_prefactura_validacion_decision (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 solicitud_id BIGINT NOT NULL,
 etapa VARCHAR(32) NOT NULL,
 usuario_id BIGINT NOT NULL,
 decision VARCHAR(20) NOT NULL,
 observacion VARCHAR(500) NOT NULL DEFAULT '',
 fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_pf_validacion_decision(solicitud_id,etapa,usuario_id),
 CONSTRAINT fk_pf_validacion_decision FOREIGN KEY(solicitud_id) REFERENCES fc_prefactura_validacion_solicitud(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE fc_prefactura_validacion_evento (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 solicitud_id BIGINT DEFAULT NULL,
 usuario_id BIGINT NOT NULL,
 tipo VARCHAR(40) NOT NULL,
 datos LONGTEXT NOT NULL,
 fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_pf_validacion_evento(solicitud_id,id),
 CONSTRAINT fk_pf_validacion_evento FOREIGN KEY(solicitud_id) REFERENCES fc_prefactura_validacion_solicitud(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

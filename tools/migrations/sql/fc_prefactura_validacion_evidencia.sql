-- Optativa por interfaz. Adjuntos privados de una revisión; no altera permisos ni decisiones.
CREATE TABLE fc_prefactura_validacion_evidencia (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 solicitud_id BIGINT NOT NULL,
 etapa VARCHAR(32) NOT NULL,
 usuario_id BIGINT NOT NULL,
 nombre_original VARCHAR(200) NOT NULL,
 extension VARCHAR(10) NOT NULL,
 mime VARCHAR(120) NOT NULL,
 tamano BIGINT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 clave CHAR(64) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'activo',
 fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 fecha_retiro TIMESTAMP NULL DEFAULT NULL,
 UNIQUE KEY uq_pf_evidencia_clave(clave),
 KEY idx_pf_evidencia_etapa(solicitud_id,etapa,status,id),
 CONSTRAINT fk_pf_evidencia_solicitud FOREIGN KEY(solicitud_id) REFERENCES fc_prefactura_validacion_solicitud(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

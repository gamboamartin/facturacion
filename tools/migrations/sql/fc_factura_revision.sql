-- Opt-in por interfaz. Conserva prefacturas, decisiones, permisos y documentos fiscales.
CREATE TABLE fc_factura_revision_config (
 id TINYINT NOT NULL PRIMARY KEY,
 politica_origen VARCHAR(20) NOT NULL DEFAULT 'conservar',
 revisar_cambios TINYINT UNSIGNED NOT NULL DEFAULT 1,
 revision INT NOT NULL DEFAULT 1,
 usuario_update_id BIGINT NOT NULL DEFAULT 0,
 fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO fc_factura_revision_config(id) VALUES(1);
CREATE TABLE fc_factura_revision_adenda (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 prefactura_id BIGINT NOT NULL,
 factura_id BIGINT NOT NULL,
 revision_prefactura INT NOT NULL,
 huella_prefactura CHAR(64) NOT NULL,
 huella_cobro CHAR(64) NOT NULL,
 snapshot LONGTEXT NOT NULL,
 motivo VARCHAR(500) NOT NULL,
 usuario_id BIGINT NOT NULL,
 fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_fc_revision_adenda(factura_id,id),
 KEY idx_fc_revision_adenda_pf(prefactura_id),
 CONSTRAINT fk_fc_revision_adenda_pf FOREIGN KEY(prefactura_id) REFERENCES fc_prefactura(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Opt-in por interfaz; conserva todos los folios históricos.
CREATE TABLE fc_prefactura_folio_config (
 id TINYINT NOT NULL PRIMARY KEY,
 prefijo VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 siguiente BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 usuario_update_id BIGINT DEFAULT NULL,
 fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT chk_pf_folio_singleton CHECK (id = 1),
 CONSTRAINT chk_pf_folio_siguiente CHECK (siguiente >= 1 AND siguiente <= 1000000000),
 CONSTRAINT chk_pf_folio_revision CHECK (revision >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

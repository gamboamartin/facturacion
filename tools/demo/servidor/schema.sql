CREATE TABLE demo_recorrido (
    ranura TINYINT NOT NULL PRIMARY KEY,
    sesion_id BIGINT NOT NULL,
    usuario_id BIGINT NOT NULL,
    navegador CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    escenario VARCHAR(40) NOT NULL,
    caso VARCHAR(40) NOT NULL,
    vence BIGINT NOT NULL,
    prefactura_id BIGINT NULL,
    CHECK (ranura=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

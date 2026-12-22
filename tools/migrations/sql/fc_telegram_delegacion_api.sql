CREATE TABLE fc_telegram_config (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    interfaz VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CHECK (id = 1),
    CHECK (interfaz IN ('ivitec','k3'))
) ENGINE=InnoDB;

CREATE TABLE fc_telegram_alcance (
    integrador_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    activo TINYINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (integrador_id,usuario_id),
    CHECK (activo IN (0,1))
) ENGINE=InnoDB;

CREATE TABLE fc_telegram_vinculo (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    integrador_id BIGINT UNSIGNED NOT NULL,
    telegram_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    alta_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    activo TINYINT UNSIGNED NOT NULL,
    fecha_alta DATETIME(6) NOT NULL,
    fecha_update DATETIME(6) NOT NULL,
    telegram_activo VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin
        GENERATED ALWAYS AS (CASE WHEN activo = 1 THEN telegram_id END) STORED,
    UNIQUE KEY telegram_vinculo_alta (integrador_id,telegram_id,alta_id),
    UNIQUE KEY telegram_vinculo_activo (integrador_id,telegram_activo),
    CHECK (activo IN (0,1)),
    CHECK (revision > 0)
) ENGINE=InnoDB;

CREATE TABLE fc_telegram_titular (
    integrador_id BIGINT UNSIGNED NOT NULL,
    telegram_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    vinculo_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (integrador_id,telegram_id),
    CONSTRAINT telegram_vinculo_titular FOREIGN KEY (vinculo_id) REFERENCES fc_telegram_vinculo(id)
) ENGINE=InnoDB;

CREATE TABLE fc_telegram_sesion (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    vinculo_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    expira_en DATETIME(6) NOT NULL,
    integrador_id BIGINT UNSIGNED NOT NULL,
    fecha_alta DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    interfaz VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CHECK (interfaz IN ('ivitec','k3')),
    KEY telegram_sesion_vinculo (vinculo_id,revision),
    KEY telegram_sesion_expiracion (expira_en),
    CONSTRAINT telegram_sesion_vinculo_fk FOREIGN KEY (vinculo_id) REFERENCES fc_telegram_vinculo(id)
) ENGINE=InnoDB;

CREATE TABLE fc_telegram_operacion (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    integrador_id BIGINT UNSIGNED NOT NULL,
    telegram_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    operacion VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    clave_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    solicitud_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    vinculo_anterior_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    revision_anterior BIGINT UNSIGNED NULL,
    usuario_anterior_id BIGINT UNSIGNED NULL,
    vinculo_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    revision BIGINT UNSIGNED NULL,
    usuario_id BIGINT UNSIGNED NULL,
    activo TINYINT UNSIGNED NULL,
    fecha_alta DATETIME(6) NOT NULL,
    respuesta JSON NULL,
    UNIQUE KEY telegram_operacion_clave (integrador_id,clave_hash),
    KEY telegram_operacion_titular (integrador_id,telegram_id,fecha_alta)
) ENGINE=InnoDB;

CREATE TABLE fc_telegram_uso (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    integrador_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    vinculo_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    metodo VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recurso VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    fecha_alta DATETIME(6) NOT NULL,
    http_estado SMALLINT UNSIGNED NULL,
    KEY telegram_uso_usuario (usuario_id,fecha_alta)
) ENGINE=InnoDB;

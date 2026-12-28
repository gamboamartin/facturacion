CREATE TABLE IF NOT EXISTS aguaban_enlace_regla (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    servicio VARCHAR(120) NOT NULL,
    punto_id BIGINT NOT NULL,
    com_cliente_id BIGINT NOT NULL,
    com_producto_id BIGINT NOT NULL,
    precio_m3 DECIMAL(18,6) NOT NULL,
    cabecera JSON NOT NULL,
    vigente_desde DATE NOT NULL,
    vigente_hasta DATE DEFAULT NULL,
    fecha_tarifa VARCHAR(20) NOT NULL DEFAULT 'fin_periodo',
    estado VARCHAR(20) NOT NULL DEFAULT 'activo',
    usuario_id BIGINT NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_enlace_vigencia (punto_id, estado, vigente_desde, vigente_hasta),
    FOREIGN KEY (punto_id) REFERENCES aguaban_punto_medicion(id),
    FOREIGN KEY (com_cliente_id) REFERENCES com_cliente(id),
    FOREIGN KEY (com_producto_id) REFERENCES com_producto(id),
    FOREIGN KEY (usuario_id) REFERENCES adm_usuario(id),
    CHECK (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde),
    CHECK (precio_m3 > 0),
    CHECK (fecha_tarifa IN ('fin_periodo', 'emision')),
    CHECK (estado IN ('activo', 'inactivo'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aguaban_enlace_origen (
    cierre_id BIGINT NOT NULL PRIMARY KEY,
    regla_id BIGINT NOT NULL,
    huella CHAR(64) NOT NULL,
    precio_m3 DECIMAL(18,6) NOT NULL,
    volumen_m3 DECIMAL(18,3) NOT NULL,
    importe_servicio DECIMAL(18,4) NOT NULL,
    fecha_tarifa DATE NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cierre_id) REFERENCES aguaban_medicion_prefactura(cierre_id),
    FOREIGN KEY (regla_id) REFERENCES aguaban_enlace_regla(id),
    CHECK (precio_m3 > 0 AND volumen_m3 > 0 AND importe_servicio > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

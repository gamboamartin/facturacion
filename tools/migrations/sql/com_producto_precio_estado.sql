CREATE TABLE IF NOT EXISTS com_producto_precio_estado (
 tipo VARCHAR(20) NOT NULL,
 precio_id BIGINT NOT NULL,
 com_producto_id BIGINT NOT NULL,
 status VARCHAR(20) NOT NULL,
 usuario_update_id BIGINT NOT NULL,
 fecha_update DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
 PRIMARY KEY (tipo,precio_id),
 KEY idx_producto_precio_estado_producto (com_producto_id),
 CONSTRAINT fk_producto_precio_estado_producto FOREIGN KEY (com_producto_id) REFERENCES com_producto(id) ON DELETE CASCADE,
 CONSTRAINT chk_producto_precio_estado_tipo CHECK (tipo IN ('tipo_cliente','cliente')),
 CONSTRAINT chk_producto_precio_estado_status CHECK (status IN ('activo','inactivo'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

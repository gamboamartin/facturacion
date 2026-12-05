-- Evidencia operativa sin contenido, direcciones, credenciales ni datos fiscales.
-- Sin FK a documentos/usuarios: el historial no desaparece por una baja posterior.
CREATE TABLE fc_correo_intento (
    receptor_id BIGINT NOT NULL PRIMARY KEY,
    mensaje_id BIGINT NOT NULL,
    entidad VARCHAR(32) NOT NULL,
    registro_id BIGINT NOT NULL,
    intento CHAR(32) NOT NULL,
    estado VARCHAR(24) NOT NULL,
    codigo VARCHAR(48) NOT NULL,
    codigo_smtp VARCHAR(3) NOT NULL DEFAULT '',
    usuario_id BIGINT NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY correo_intento (intento),
    KEY correo_documento (entidad,registro_id,estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE fc_correo_evento (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    receptor_id BIGINT NOT NULL,
    intento CHAR(32) NOT NULL,
    estado VARCHAR(24) NOT NULL,
    codigo VARCHAR(48) NOT NULL,
    codigo_smtp VARCHAR(3) NOT NULL DEFAULT '',
    usuario_id BIGINT NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY correo_eventos (receptor_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

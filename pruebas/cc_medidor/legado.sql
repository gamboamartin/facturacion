CREATE TABLE cc_tipo_medidor (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(255) NOT NULL UNIQUE,
    descripcion VARCHAR(255) NOT NULL,
    status VARCHAR(255) NOT NULL DEFAULT 'activo',
    usuario_alta_id INT NOT NULL,
    usuario_update_id INT NOT NULL,
    fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    descripcion_select VARCHAR(255) NOT NULL,
    alias VARCHAR(255) NOT NULL,
    codigo_bis VARCHAR(255) NOT NULL,
    predeterminado VARCHAR(255) NOT NULL DEFAULT 'inactivo'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE cc_medidor LIKE cc_tipo_medidor;
ALTER TABLE cc_medidor
    ADD COLUMN tipo_medidor_id BIGINT NOT NULL,
    ADD INDEX tipo_medidor_id (tipo_medidor_id),
    ADD CONSTRAINT cc_medidor_ibfk_1 FOREIGN KEY (tipo_medidor_id)
        REFERENCES cc_tipo_medidor(id) ON DELETE RESTRICT ON UPDATE RESTRICT;

INSERT INTO cc_tipo_medidor (id, codigo, descripcion, usuario_alta_id, usuario_update_id, descripcion_select, alias, codigo_bis)
VALUES (10, 'T-1', 'Analógico', 1, 1, 'Analógico', 'T-1', 'T-1'),
       (20, 'T-2', 'Digital', 1, 1, 'Digital', 'T-2', 'T-2');
INSERT INTO cc_medidor (id, codigo, descripcion, usuario_alta_id, usuario_update_id, descripcion_select, alias, codigo_bis, tipo_medidor_id)
VALUES (90, 'M-1', 'Histórico', 1, 1, 'Histórico', 'M-1', 'M-1', 10);

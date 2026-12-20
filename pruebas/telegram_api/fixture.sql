USE busqueda_ficticia;
ALTER TABLE adm_usuario ADD descripcion VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE adm_grupo ADD descripcion VARCHAR(80) NOT NULL DEFAULT '',
    ADD root VARCHAR(8) NOT NULL DEFAULT 'inactivo',ADD solo_mi_info VARCHAR(8) NOT NULL DEFAULT 'inactivo';
UPDATE adm_usuario SET descripcion='Consulta Norte' WHERE id=2;
UPDATE adm_grupo SET descripcion='Consulta' WHERE id=2;
INSERT INTO adm_grupo VALUES (7,'activo','Operación','inactivo','inactivo'),(8,'activo','Recuperación','activo','inactivo'),
    (9,'activo','Operaciones de infraestructura','inactivo','inactivo'),(10,'activo','Restringido','inactivo','activo');
INSERT INTO adm_usuario (id,adm_grupo_id,status,descripcion) VALUES
    (7,7,'activo','Operador Sur'),(8,8,'activo','Administrador separado'),
    (9,9,'activo','Infraestructura'),(10,10,'activo','Cuenta con alcance especial');
INSERT INTO adm_session VALUES (CONCAT('api-',REPEAT('9',64)),9,'activo',NOW());
INSERT INTO adm_seccion VALUES (20,'adm_usuario','activo');
INSERT INTO adm_accion VALUES (20,20,'telegram_delega','activo'),(21,1,'cancela_bd','activo'),(22,1,'verifica_cancelacion','activo');
INSERT INTO adm_accion_grupo VALUES (1,20,'activo'),(2,1,'activo'),(7,1,'activo'),(7,4,'activo'),(7,21,'activo'),(7,22,'activo');
-- Presencia de los módulos para calcular capacidades, sin PAC ni datos operativos.
CREATE TABLE fc_timbrado_intento (factura_id BIGINT PRIMARY KEY) ENGINE=InnoDB;

CREATE TABLE fc_emision_operacion_api (id BIGINT PRIMARY KEY) ENGINE=InnoDB;

ALTER TABLE adm_grupo ADD root VARCHAR(20) NOT NULL DEFAULT 'inactivo',
    ADD solo_mi_info VARCHAR(20) NOT NULL DEFAULT 'inactivo';
ALTER TABLE com_cliente ADD com_tipo_cliente_id BIGINT NULL, ADD status VARCHAR(20) NOT NULL DEFAULT 'activo';
INSERT INTO adm_seccion VALUES (5,'com_producto','activo'),(6,'com_cliente','activo');
INSERT INTO adm_accion VALUES (10,5,'lista','activo'),(11,5,'alta_bd','activo'),(12,5,'modifica_bd','activo'),
    (13,5,'elimina_bd','activo'),(14,5,'estado_producto_api','activo'),(15,5,'historial_producto_api','activo'),
    (16,5,'aplicar_precio','activo'),(17,5,'aplicar_precio_bd','activo'),(18,5,'desactivar_precio_bd','activo'),
    (19,6,'lista','activo');
INSERT INTO adm_accion_grupo VALUES (1,10,'activo'),(1,11,'activo'),(1,12,'activo'),(1,13,'activo'),
    (1,14,'activo'),(1,15,'activo'),(1,16,'activo'),(1,17,'activo'),(1,18,'activo'),(1,19,'activo'),(2,10,'activo');

CREATE TABLE com_tipo_producto (
    id BIGINT PRIMARY KEY, codigo VARCHAR(24), descripcion VARCHAR(200), status VARCHAR(20), predeterminado VARCHAR(20)
);
CREATE TABLE cat_sat_cve_prod LIKE com_tipo_producto;
CREATE TABLE cat_sat_producto LIKE com_tipo_producto;
CREATE TABLE cat_sat_unidad LIKE com_tipo_producto;
CREATE TABLE cat_sat_obj_imp LIKE com_tipo_producto;
ALTER TABLE cat_sat_obj_imp ADD exento VARCHAR(20) DEFAULT 'inactivo';
CREATE TABLE cat_sat_conf_imps LIKE com_tipo_producto;
CREATE TABLE cat_sat_tipo_impuesto LIKE com_tipo_producto;
CREATE TABLE cat_sat_tipo_factor LIKE com_tipo_producto;
CREATE TABLE cat_sat_factor LIKE com_tipo_producto;
ALTER TABLE cat_sat_factor ADD factor DECIMAL(12,6) NOT NULL DEFAULT 0, ADD descripcion_select VARCHAR(255);
CREATE TABLE com_tipo_cliente LIKE com_tipo_producto;

INSERT INTO com_tipo_producto VALUES (1,'SRV','Servicio','activo','activo');
INSERT INTO cat_sat_cve_prod VALUES (1,'81111800','Soporte','activo','activo');
INSERT INTO cat_sat_producto VALUES (1,'81111800','Soporte','activo','activo');
INSERT INTO cat_sat_unidad VALUES (1,'E48','Unidad de servicio','activo','activo');
INSERT INTO cat_sat_obj_imp (id,codigo,descripcion,status,predeterminado) VALUES (1,'01','No objeto','activo','activo');
INSERT INTO cat_sat_conf_imps VALUES (1,'SIN','Sin impuestos','activo','activo');
INSERT INTO cat_sat_obj_imp (id,codigo,descripcion,status,predeterminado) VALUES (2,'02','Sí objeto','activo','inactivo');
INSERT INTO cat_sat_conf_imps VALUES (2,'IVA','IVA estándar','activo','inactivo');
INSERT INTO cat_sat_tipo_impuesto VALUES (1,'002','IVA','activo','activo');
INSERT INTO cat_sat_tipo_factor VALUES (1,'Tasa','Tasa','activo','activo');
INSERT INTO cat_sat_factor VALUES (1,'0.160000','Tasa estándar','activo','activo',0.160000,'Tasa estándar');
INSERT INTO com_tipo_cliente VALUES (1,'GEN','General','activo','activo');
UPDATE com_cliente SET com_tipo_cliente_id=1;

CREATE TABLE com_producto (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(100) UNIQUE NOT NULL, descripcion VARCHAR(255) NOT NULL,
    precio DECIMAL(18,2) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'activo', codigo_sat VARCHAR(10),
    cat_sat_cve_prod_id BIGINT, cat_sat_producto_id BIGINT, cat_sat_unidad_id BIGINT, cat_sat_obj_imp_id BIGINT,
    cat_sat_conf_imps_id BIGINT, com_tipo_producto_id BIGINT, es_automatico VARCHAR(20) DEFAULT 'inactivo',
    aplica_predial VARCHAR(20) DEFAULT 'inactivo', fecha_alta DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_update DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT INTO com_producto (codigo,descripcion,precio,status,codigo_sat,cat_sat_cve_prod_id,cat_sat_producto_id,
                          cat_sat_unidad_id,cat_sat_obj_imp_id,cat_sat_conf_imps_id,com_tipo_producto_id)
VALUES ('SERV-001','Servicio de soporte QA',100.50,'activo','81111800',1,1,1,1,1,1),
       ('SERV-002','Servicio sin líneas QA',25.00,'activo','81111800',1,1,1,1,1,1),
       ('SERV-003','Servicio cero QA',0,'inactivo','81111800',1,1,1,1,1,1);
CREATE TABLE com_conf_precio (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, com_producto_id BIGINT NOT NULL, com_tipo_cliente_id BIGINT NOT NULL,
    precio DECIMAL(18,2), status VARCHAR(20), fecha_alta DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_update DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE(com_producto_id,com_tipo_cliente_id)
);
CREATE TABLE com_precio_cliente (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, com_producto_id BIGINT NOT NULL, com_cliente_id BIGINT NOT NULL,
    cat_sat_conf_imps_id BIGINT, precio DECIMAL(18,2), status VARCHAR(20),
    fecha_alta DATETIME DEFAULT CURRENT_TIMESTAMP, fecha_update DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE(com_producto_id,com_cliente_id)
);
CREATE TABLE fc_partida(id BIGINT PRIMARY KEY, com_producto_id BIGINT NOT NULL, fc_factura_id BIGINT);
CREATE TABLE fc_partida_nc(id BIGINT PRIMARY KEY, com_producto_id BIGINT NOT NULL, fc_nota_credito_id BIGINT);
CREATE TABLE fc_partida_cp(id BIGINT PRIMARY KEY, com_producto_id BIGINT NOT NULL, fc_complemento_pago_id BIGINT);
INSERT INTO fc_partida VALUES (1,1,1);
CREATE TABLE fc_conf_traslado(id BIGINT PRIMARY KEY, com_producto_id BIGINT NOT NULL, cat_sat_tipo_impuesto_id BIGINT,
    cat_sat_tipo_factor_id BIGINT, cat_sat_factor_id BIGINT, status VARCHAR(20));
CREATE TABLE fc_conf_retenido LIKE fc_conf_traslado;
CREATE TABLE cat_sat_traslado_conf LIKE fc_conf_traslado;
ALTER TABLE cat_sat_traslado_conf CHANGE com_producto_id cat_sat_conf_imps_id BIGINT NOT NULL;
CREATE TABLE cat_sat_retencion_conf LIKE cat_sat_traslado_conf;
INSERT INTO cat_sat_traslado_conf VALUES (2,2,1,1,1,'activo');
CREATE TABLE fc_conf_aut_producto(id BIGINT PRIMARY KEY, com_producto_id BIGINT NOT NULL, fc_conf_automatico_id BIGINT,
    cantidad DECIMAL(12,4), status VARCHAR(20));
ALTER TABLE adm_usuario MODIFY id BIGINT NOT NULL;
ALTER TABLE com_cliente MODIFY id BIGINT NOT NULL;

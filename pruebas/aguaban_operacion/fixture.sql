ALTER TABLE adm_usuario
    ADD adm_grupo_id BIGINT NOT NULL DEFAULT 1,
    ADD status VARCHAR(20) NOT NULL DEFAULT 'activo',
    ADD descripcion VARCHAR(100) NOT NULL DEFAULT 'Actor ficticio';
CREATE TABLE adm_grupo (id BIGINT PRIMARY KEY, status VARCHAR(20) NOT NULL);
CREATE TABLE adm_menu (id BIGINT PRIMARY KEY, status VARCHAR(20) NOT NULL);
CREATE TABLE adm_seccion (id BIGINT PRIMARY KEY, adm_menu_id BIGINT NOT NULL, descripcion VARCHAR(100) NOT NULL,
    status VARCHAR(20) NOT NULL);
CREATE TABLE adm_accion (id BIGINT AUTO_INCREMENT PRIMARY KEY, adm_seccion_id BIGINT NOT NULL,
    descripcion VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL, seguridad VARCHAR(20) NOT NULL);
CREATE TABLE adm_accion_grupo (adm_grupo_id BIGINT NOT NULL, adm_accion_id BIGINT NOT NULL, status VARCHAR(20) NOT NULL,
    PRIMARY KEY (adm_grupo_id, adm_accion_id));
CREATE TABLE adm_session (name VARCHAR(100) PRIMARY KEY, adm_usuario_id BIGINT NOT NULL, status VARCHAR(20) NOT NULL,
    fecha_alta TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
INSERT INTO adm_grupo VALUES (1, 'activo'), (2, 'activo'), (3, 'activo');
INSERT INTO adm_menu VALUES (1, 'activo');
INSERT INTO adm_seccion VALUES (1, 1, 'aguaban_medicion', 'activo'), (2, 1, 'fc_prefactura', 'activo');
INSERT INTO adm_usuario(id,adm_grupo_id) VALUES (2,2), (3,3);

ALTER TABLE com_cliente ADD status VARCHAR(20) NOT NULL DEFAULT 'activo',
    ADD rfc VARCHAR(13) NOT NULL DEFAULT 'XAXX010101000',
    ADD razon_social VARCHAR(100) NOT NULL DEFAULT 'Receptor ficticio',
    ADD cat_sat_regimen_fiscal_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE dp_colonia_postal ADD dp_cp_id BIGINT NOT NULL DEFAULT 1;
CREATE TABLE dp_cp (id BIGINT PRIMARY KEY, descripcion VARCHAR(20) NOT NULL);
CREATE TABLE dp_calle_pertenece (id BIGINT PRIMARY KEY, dp_colonia_postal_id BIGINT NOT NULL, descripcion VARCHAR(100) NOT NULL);
CREATE TABLE cat_sat_regimen_fiscal (id BIGINT PRIMARY KEY, codigo VARCHAR(3) NOT NULL, descripcion VARCHAR(100) NOT NULL);
CREATE TABLE org_empresa (id BIGINT PRIMARY KEY, status VARCHAR(20) NOT NULL, rfc VARCHAR(13) NOT NULL,
    razon_social VARCHAR(100) NOT NULL, cat_sat_regimen_fiscal_id BIGINT NOT NULL);
CREATE TABLE org_sucursal (id BIGINT PRIMARY KEY, org_empresa_id BIGINT NOT NULL, status VARCHAR(20) NOT NULL);
CREATE TABLE fc_csd (id BIGINT PRIMARY KEY, org_sucursal_id BIGINT NOT NULL, status VARCHAR(20) NOT NULL);
CREATE TABLE com_sucursal (id BIGINT PRIMARY KEY, com_cliente_id BIGINT NOT NULL, dp_calle_pertenece_id BIGINT NOT NULL,
    status VARCHAR(20) NOT NULL);
CREATE TABLE cat_sat_moneda (id BIGINT PRIMARY KEY);
CREATE TABLE fc_factura (id BIGINT PRIMARY KEY);
INSERT INTO com_cliente(id) VALUES (2);
INSERT INTO dp_cp VALUES (1, '00000');
INSERT INTO dp_calle_pertenece VALUES (1, 1, 'Domicilio ficticio');
INSERT INTO cat_sat_regimen_fiscal VALUES (1, '601', 'Régimen ficticio');
INSERT INTO org_empresa VALUES (1,'activo','XAXX010101000','Emisor ficticio',1);
INSERT INTO org_sucursal VALUES (1,1,'activo');
INSERT INTO fc_csd VALUES (1,1,'activo');
INSERT INTO com_sucursal VALUES (1,1,1,'activo'), (2,2,1,'activo');
INSERT INTO cat_sat_moneda VALUES (1);

ALTER TABLE cat_sat_moneda ADD codigo VARCHAR(10) DEFAULT 'MXN', ADD descripcion VARCHAR(100) DEFAULT 'Peso',
    ADD status VARCHAR(20) DEFAULT 'activo';
ALTER TABLE org_sucursal ADD dp_calle_pertenece_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE fc_csd ADD codigo VARCHAR(30) DEFAULT 'QA', ADD descripcion_select VARCHAR(100) DEFAULT 'Certificado ficticio',
    ADD serie VARCHAR(20) DEFAULT 'QA';
ALTER TABLE com_sucursal ADD codigo VARCHAR(20) DEFAULT 'QA', ADD descripcion VARCHAR(100) DEFAULT 'Sucursal ficticia';
ALTER TABLE com_cliente ADD com_tipo_cliente_id BIGINT NOT NULL DEFAULT 1, ADD cat_sat_metodo_pago_id BIGINT NOT NULL DEFAULT 1,
    ADD cat_sat_forma_pago_id BIGINT NOT NULL DEFAULT 1, ADD cat_sat_moneda_id BIGINT NOT NULL DEFAULT 1,
    ADD cat_sat_uso_cfdi_id BIGINT NOT NULL DEFAULT 1;
ALTER TABLE cat_sat_regimen_fiscal ADD status VARCHAR(20) DEFAULT 'activo';
ALTER TABLE dp_calle_pertenece ADD codigo VARCHAR(20) DEFAULT 'QA', ADD descripcion_select VARCHAR(100) DEFAULT 'Domicilio ficticio',
    ADD status VARCHAR(20) DEFAULT 'activo';
CREATE TABLE cat_sat_forma_pago (id BIGINT PRIMARY KEY, codigo VARCHAR(10), descripcion VARCHAR(100), status VARCHAR(20) DEFAULT 'activo');
CREATE TABLE cat_sat_metodo_pago LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_uso_cfdi LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_tipo_de_comprobante LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_obj_imp LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_conf_imps LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_tipo_relacion LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_tipo_factor LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_tipo_impuesto LIKE cat_sat_forma_pago;
CREATE TABLE com_tipo_producto LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_unidad LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_producto LIKE cat_sat_forma_pago;
CREATE TABLE cat_sat_factor (id BIGINT PRIMARY KEY, codigo VARCHAR(10), factor DECIMAL(10,6), status VARCHAR(20) DEFAULT 'activo');
CREATE TABLE cat_sat_traslado_conf (id BIGINT PRIMARY KEY,cat_sat_conf_imps_id BIGINT,cat_sat_tipo_factor_id BIGINT,
    cat_sat_factor_id BIGINT,cat_sat_tipo_impuesto_id BIGINT,status VARCHAR(20) DEFAULT 'activo');
CREATE TABLE cat_sat_retencion_conf LIKE cat_sat_traslado_conf;
CREATE TABLE com_tipo_cambio (id BIGINT PRIMARY KEY,codigo VARCHAR(10),descripcion_select VARCHAR(100),cat_sat_moneda_id BIGINT,
    monto DECIMAL(10,6),fecha DATE,status VARCHAR(20) DEFAULT 'activo');
CREATE TABLE com_producto (id BIGINT PRIMARY KEY,codigo VARCHAR(30),descripcion VARCHAR(100),precio DECIMAL(10,2),
    aplica_predial VARCHAR(20),cat_sat_obj_imp_id BIGINT,cat_sat_conf_imps_id BIGINT,cat_sat_unidad_id BIGINT,
    cat_sat_producto_id BIGINT,codigo_sat VARCHAR(20),status VARCHAR(20) DEFAULT 'activo');
CREATE TABLE com_precio_cliente (id BIGINT PRIMARY KEY,com_producto_id BIGINT,com_cliente_id BIGINT,cat_sat_conf_imps_id BIGINT,
    precio DECIMAL(10,2),status VARCHAR(20) DEFAULT 'activo');
CREATE TABLE com_conf_precio (id BIGINT PRIMARY KEY,com_producto_id BIGINT,com_tipo_cliente_id BIGINT,
    precio DECIMAL(10,2),status VARCHAR(20) DEFAULT 'activo');
INSERT INTO cat_sat_forma_pago(id,codigo,descripcion) VALUES (1,'01','Efectivo');
INSERT INTO cat_sat_metodo_pago(id,codigo,descripcion) VALUES (1,'PUE','Pago en una exhibición');
INSERT INTO cat_sat_uso_cfdi(id,codigo,descripcion) VALUES (1,'G03','Gastos en general');
INSERT INTO cat_sat_tipo_de_comprobante(id,codigo,descripcion) VALUES (1,'I','Ingreso');
INSERT INTO cat_sat_obj_imp(id,codigo,descripcion) VALUES (1,'01','Sin desglose');
INSERT INTO cat_sat_conf_imps(id,codigo,descripcion) VALUES (1,'QA','Sin impuestos');
INSERT INTO cat_sat_unidad(id,codigo,descripcion) VALUES (1,'MTQ','Metro cúbico');
INSERT INTO cat_sat_producto(id,codigo,descripcion) VALUES (1,'99999999','Producto ficticio');
INSERT INTO com_tipo_cambio(id,codigo,descripcion_select,cat_sat_moneda_id,monto,fecha)
VALUES (1,'QA','Tipo de cambio ficticio',1,1,'2026-12-17');
INSERT INTO com_producto(id,codigo,descripcion,precio,aplica_predial,cat_sat_obj_imp_id,cat_sat_conf_imps_id,
    cat_sat_unidad_id,cat_sat_producto_id,codigo_sat)
VALUES (1,'QA-M3','Servicio ficticio en metros cúbicos',25,'inactivo',1,1,1,1,'99999999');

INSERT INTO aguaban_punto_medicion (id,codigo,descripcion,tipo_punto,com_cliente_id,aguaban_ruta_id)
VALUES (901,'QA-OP','Punto ficticio de integración','toma',1,1);
INSERT INTO aguaban_medidor (id,numero_serie,marca,propietario,aguaban_punto_medicion_id)
VALUES (901,'QA-CONTROL','Ficticia','aguaban',901);

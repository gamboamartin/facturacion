USE busqueda_ficticia;
ALTER TABLE cat_sat_moneda ADD descripcion VARCHAR(30), ADD predeterminado VARCHAR(20), ADD status VARCHAR(20);
UPDATE cat_sat_moneda SET descripcion=codigo, predeterminado='inactivo', status='activo';
ALTER TABLE fc_factura
    ADD cat_sat_forma_pago_id BIGINT, ADD cat_sat_metodo_pago_id BIGINT, ADD com_tipo_cambio_id BIGINT,
    ADD cat_sat_uso_cfdi_id BIGINT, ADD cat_sat_regimen_fiscal_id BIGINT, ADD dp_calle_pertenece_id BIGINT,
    ADD exportacion VARCHAR(2), ADD observaciones VARCHAR(255), ADD sub_total_base DECIMAL(18,4),
    ADD total_descuento DECIMAL(18,4);
CREATE TABLE fc_partida(id BIGINT PRIMARY KEY, fc_factura_id BIGINT NOT NULL, INDEX(fc_factura_id));
CREATE TABLE fc_traslado(id BIGINT PRIMARY KEY, fc_partida_id BIGINT NOT NULL, INDEX(fc_partida_id));
CREATE TABLE fc_retenido LIKE fc_traslado;
CREATE TABLE fc_cuenta_predial LIKE fc_traslado;
CREATE TABLE fc_relacion(id BIGINT PRIMARY KEY, fc_factura_id BIGINT NOT NULL, INDEX(fc_factura_id));
CREATE TABLE fc_factura_relacionada(id BIGINT PRIMARY KEY, fc_relacion_id BIGINT NOT NULL, INDEX(fc_relacion_id));
CREATE TABLE fc_uuid(id BIGINT PRIMARY KEY, uuid CHAR(36));
CREATE TABLE fc_uuid_fc(id BIGINT PRIMARY KEY, fc_relacion_id BIGINT NOT NULL, fc_uuid_id BIGINT NOT NULL, INDEX(fc_relacion_id));
INSERT INTO adm_accion VALUES (20,1,'alta_bd','activo'),(21,1,'elimina_bd','activo');
INSERT INTO adm_accion_grupo VALUES (1,4,'activo');
INSERT INTO adm_accion_grupo VALUES (1,20,'activo'),(1,21,'activo');
ALTER TABLE fc_csd ADD status VARCHAR(20), ADD codigo VARCHAR(40), ADD descripcion_select VARCHAR(80), ADD serie VARCHAR(8);
ALTER TABLE org_sucursal ADD status VARCHAR(20), ADD dp_calle_pertenece_id INT;
ALTER TABLE org_empresa ADD status VARCHAR(20), ADD cat_sat_regimen_fiscal_id INT;
CREATE TABLE cat_sat_regimen_fiscal(id INT PRIMARY KEY,status VARCHAR(20));
CREATE TABLE dp_calle_pertenece(id INT PRIMARY KEY,dp_colonia_postal_id INT,descripcion_select VARCHAR(80),status VARCHAR(20));
CREATE TABLE dp_colonia_postal(id INT PRIMARY KEY,dp_cp_id INT,status VARCHAR(20));
CREATE TABLE dp_cp(id INT PRIMARY KEY,descripcion VARCHAR(10),status VARCHAR(20));
CREATE TABLE fc_timbrado_intento(factura_id INT PRIMARY KEY,intento CHAR(32),estado VARCHAR(40),uuid CHAR(36),codigo VARCHAR(40),fecha_update DATETIME);
CREATE TABLE fc_timbrado_historial(id INT PRIMARY KEY,factura_id INT,intento CHAR(32),estado VARCHAR(40),uuid CHAR(36),codigo VARCHAR(40),fecha_alta DATETIME,evento VARCHAR(40));
CREATE TABLE fc_cfdi_sellado(id INT PRIMARY KEY,fc_factura_id INT,uuid CHAR(36),INDEX(fc_factura_id));
INSERT INTO fc_timbrado_intento VALUES (3,REPEAT('9',32),'enviado','','ENVIO_INICIADO',NOW());
ALTER TABLE fc_relacion MODIFY id BIGINT AUTO_INCREMENT, ADD cat_sat_tipo_relacion_id BIGINT, ADD status VARCHAR(20);
ALTER TABLE fc_factura_relacionada MODIFY id BIGINT AUTO_INCREMENT, ADD fc_factura_id BIGINT, ADD status VARCHAR(20);
ALTER TABLE fc_partida ADD com_producto_id BIGINT, ADD codigo VARCHAR(40), ADD descripcion VARCHAR(80),
    ADD cantidad DECIMAL(18,4), ADD valor_unitario DECIMAL(18,4), ADD descuento DECIMAL(18,4),
    ADD sub_total_base DECIMAL(18,4), ADD sub_total DECIMAL(18,4), ADD total_traslados DECIMAL(18,4),
    ADD total_retenciones DECIMAL(18,4), ADD total DECIMAL(18,4);
CREATE TABLE com_producto(id INT PRIMARY KEY,cat_sat_unidad_id INT);
CREATE TABLE cat_sat_unidad(id INT PRIMARY KEY,codigo VARCHAR(10),descripcion VARCHAR(60));
INSERT INTO adm_accion VALUES (22,1,'fc_relacion_alta_bd','activo'),(23,1,'fc_factura_relacionada_alta_bd','activo'),
    (24,1,'historial_emision_api','activo');
INSERT INTO adm_accion_grupo VALUES (1,22,'activo'),(1,23,'activo'),(1,24,'activo');
CREATE TABLE cat_sat_tipo_relacion(id INT PRIMARY KEY,codigo VARCHAR(3),descripcion VARCHAR(40),status VARCHAR(20));
INSERT INTO cat_sat_tipo_relacion VALUES (1,'04','Sustitución ficticia','activo');

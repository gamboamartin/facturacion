ALTER TABLE adm_grupo ADD root VARCHAR(20) NOT NULL DEFAULT 'inactivo',
    ADD solo_mi_info VARCHAR(20) NOT NULL DEFAULT 'inactivo';
UPDATE adm_grupo SET solo_mi_info='activo' WHERE id=2;
INSERT INTO adm_seccion VALUES (5,'com_cliente','activo'), (6,'com_email_cte','activo');
INSERT INTO adm_accion VALUES (10,5,'lista','activo'),(11,5,'alta_bd','activo'),(12,5,'modifica_bd','activo'),
    (13,5,'elimina_bd','activo'),(14,5,'status','activo'),(15,5,'correo','activo'),
    (16,5,'guarda_correo_bd','activo'),(17,6,'elimina_bd','activo'),(18,5,'elimina_correo_api','activo');
INSERT INTO adm_accion_grupo VALUES (1,10,'activo'),(1,11,'activo'),(1,12,'activo'),(1,13,'activo'),
    (1,14,'activo'),(1,15,'activo'),(1,16,'activo'),(1,17,'activo'),(2,10,'activo');
ALTER TABLE com_cliente
    ADD codigo VARCHAR(25), ADD telefono VARCHAR(25), ADD cp VARCHAR(10), ADD calle VARCHAR(150), ADD colonia VARCHAR(150),
    ADD numero_exterior VARCHAR(10),ADD numero_interior VARCHAR(10),
    ADD status VARCHAR(20) NOT NULL DEFAULT 'activo',
    ADD fecha_alta DATETIME DEFAULT CURRENT_TIMESTAMP, ADD fecha_update DATETIME DEFAULT CURRENT_TIMESTAMP,
    ADD dp_municipio_id INT, ADD com_tipo_cliente_id INT, ADD cat_sat_regimen_fiscal_id INT,
    ADD cat_sat_tipo_persona_id INT, ADD cat_sat_uso_cfdi_id INT, ADD cat_sat_moneda_id INT,
    ADD cat_sat_forma_pago_id INT, ADD cat_sat_metodo_pago_id INT, ADD cat_sat_tipo_de_comprobante_id INT,
    ADD INDEX(rfc), ADD INDEX(cp), ADD INDEX(razon_social,id);
UPDATE com_cliente SET codigo=CONCAT('CLI-',id), cp='01000', dp_municipio_id=1, telefono='5512345678'
WHERE id IN (1,2);
INSERT INTO com_cliente (id,codigo,razon_social,rfc,cp,status,dp_municipio_id)
VALUES (3,'CLI-3','Cliente sin referencias','DUM010101AB1','01000','inactivo',1);
INSERT INTO com_cliente (id,codigo,razon_social,rfc,cp,dp_municipio_id)
SELECT n.id,CONCAT('CLI-',n.id),'Cliente de volumen','VOL010101AB1','01234',1
FROM (SELECT d.n + 10*t.n + 100*c.n + 1000*m.n + 100 AS id
    FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) d
    CROSS JOIN (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) t
    CROSS JOIN (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) c
    CROSS JOIN (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4) m) n;
CREATE TABLE com_email_cte (
    id INT PRIMARY KEY, com_cliente_id INT NOT NULL, descripcion VARCHAR(254) NOT NULL,
    status VARCHAR(20) NOT NULL, predeterminado VARCHAR(20) NOT NULL, INDEX (com_cliente_id,status)
);
INSERT INTO com_email_cte VALUES
    (1,1,'contacto@example.test','activo','activo'), (2,1,'alterno@example.test','activo','inactivo');
CREATE TABLE fc_email(id INT PRIMARY KEY, com_email_cte_id INT NOT NULL);
CREATE TABLE fc_email_nc LIKE fc_email;
CREATE TABLE fc_email_cp LIKE fc_email;
CREATE TABLE fc_receptor_email LIKE fc_email;
INSERT INTO fc_email VALUES (1,1);
CREATE TABLE com_contacto(id INT PRIMARY KEY,com_cliente_id INT,correo VARCHAR(254),telefono VARCHAR(20),status VARCHAR(20));
CREATE TABLE com_contacto_user(id INT PRIMARY KEY,com_contacto_id INT,adm_usuario_id INT,status VARCHAR(20));
INSERT INTO com_contacto VALUES (1,1,'contacto@example.test','5512345678','activo');
INSERT INTO com_contacto_user VALUES (1,1,2,'activo');
CREATE TABLE com_cliente_documento(id INT PRIMARY KEY,com_cliente_id INT);
CREATE TABLE com_rel_prospecto_cte(id INT PRIMARY KEY,com_cliente_id INT);
ALTER TABLE cat_sat_moneda ADD descripcion VARCHAR(100) DEFAULT 'Peso ficticio',
    ADD status VARCHAR(20) DEFAULT 'activo', ADD predeterminado VARCHAR(20) DEFAULT 'inactivo';
CREATE TABLE com_tipo_cliente LIKE cat_sat_moneda;
CREATE TABLE cat_sat_regimen_fiscal LIKE cat_sat_moneda;
CREATE TABLE cat_sat_tipo_persona LIKE cat_sat_moneda;
CREATE TABLE cat_sat_uso_cfdi LIKE cat_sat_moneda;
CREATE TABLE cat_sat_forma_pago LIKE cat_sat_moneda;
CREATE TABLE cat_sat_metodo_pago LIKE cat_sat_moneda;
CREATE TABLE cat_sat_tipo_de_comprobante LIKE cat_sat_moneda;
CREATE TABLE dp_pais LIKE cat_sat_moneda;
CREATE TABLE dp_estado LIKE cat_sat_moneda;
ALTER TABLE dp_estado ADD dp_pais_id INT;
CREATE TABLE dp_municipio LIKE cat_sat_moneda;
ALTER TABLE dp_municipio ADD dp_estado_id INT;
CREATE TABLE dp_cp LIKE cat_sat_moneda;
ALTER TABLE dp_cp MODIFY codigo VARCHAR(15), ADD dp_municipio_id INT;
CREATE TABLE dp_colonia LIKE cat_sat_moneda;
CREATE TABLE dp_colonia_postal(id INT PRIMARY KEY,dp_cp_id INT,dp_colonia_id INT,status VARCHAR(20));
INSERT INTO dp_pais VALUES (1,'MEX','México de prueba','activo','inactivo');
INSERT INTO dp_estado VALUES (1,'EST','Estado de prueba','activo','inactivo',1);
INSERT INTO dp_municipio VALUES (1,'MUN','Municipio de prueba','activo','inactivo',1);
INSERT INTO dp_cp VALUES (1,'01000','01000','activo','inactivo',1);
INSERT INTO dp_colonia VALUES (1,'COL','Colonia ficticia','activo','inactivo');
INSERT INTO dp_colonia_postal VALUES (1,1,1,'activo');

CREATE DATABASE busqueda_ficticia CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci;
USE busqueda_ficticia;
CREATE TABLE adm_grupo(id INT PRIMARY KEY,status VARCHAR(20));
CREATE TABLE adm_usuario(id INT PRIMARY KEY,adm_grupo_id INT,status VARCHAR(20));
CREATE TABLE adm_session(name VARCHAR(80) PRIMARY KEY,adm_usuario_id INT,status VARCHAR(20),fecha_alta DATETIME);
CREATE TABLE adm_seccion(id INT PRIMARY KEY,descripcion VARCHAR(50),status VARCHAR(20));
CREATE TABLE adm_accion(id INT PRIMARY KEY,adm_seccion_id INT,descripcion VARCHAR(30),status VARCHAR(20));
CREATE TABLE adm_accion_grupo(adm_grupo_id INT,adm_accion_id INT,status VARCHAR(20));
CREATE TABLE pr_etapa(id INT PRIMARY KEY,descripcion VARCHAR(50),status VARCHAR(20));
CREATE TABLE pr_etapa_proceso(pr_etapa_id INT,adm_accion_id INT,status VARCHAR(20));
CREATE TABLE fc_csd(id INT PRIMARY KEY,org_sucursal_id INT);
CREATE TABLE org_sucursal(id INT PRIMARY KEY,org_empresa_id INT);
CREATE TABLE org_empresa(id INT PRIMARY KEY,razon_social VARCHAR(255),rfc VARCHAR(13));
CREATE TABLE com_cliente(id INT PRIMARY KEY,razon_social VARCHAR(255),rfc VARCHAR(13));
CREATE TABLE com_sucursal(id INT PRIMARY KEY,com_cliente_id INT,INDEX(com_cliente_id));
CREATE TABLE cat_sat_moneda(id INT PRIMARY KEY,codigo VARCHAR(3));
CREATE TABLE fc_factura(
    id INT PRIMARY KEY,fc_csd_id INT,com_sucursal_id INT,cat_sat_moneda_id INT,
    serie VARCHAR(255),folio VARCHAR(255),folio_fiscal VARCHAR(255),fecha DATETIME(6),etapa VARCHAR(255),
    sub_total DOUBLE(100,4),total_traslados DOUBLE(100,4),total_retenciones DOUBLE(100,4),total DOUBLE(100,4),
    es_plantilla VARCHAR(20),status VARCHAR(20),INDEX(com_sucursal_id),INDEX(fc_csd_id),INDEX(cat_sat_moneda_id)
);
CREATE TABLE fc_nota_credito LIKE fc_factura;
CREATE TABLE fc_complemento_pago LIKE fc_factura;
INSERT INTO adm_grupo VALUES (1,'activo'),(2,'activo'),(3,'inactivo'),(4,'activo');
INSERT INTO adm_usuario VALUES (1,1,'activo'),(2,2,'activo'),(3,3,'activo'),(4,1,'inactivo'),(5,4,'activo');
INSERT INTO adm_session VALUES
    (CONCAT('api-',REPEAT('a',64)),1,'activo',NOW()),
    (CONCAT('api-',REPEAT('b',64)),2,'activo',NOW()),
    (CONCAT('api-',REPEAT('c',64)),1,'activo',NOW()-INTERVAL 9 HOUR),
    (CONCAT('api-',REPEAT('d',64)),3,'activo',NOW()),
    (CONCAT('api-',REPEAT('e',64)),4,'activo',NOW()),
    (CONCAT('api-',REPEAT('f',64)),5,'activo',NOW());
INSERT INTO adm_seccion VALUES (1,'fc_factura','activo'),(2,'fc_nota_credito','activo'),(3,'fc_complemento_pago','activo');
INSERT INTO adm_accion VALUES (1,1,'lista','activo'),(2,2,'lista','activo'),(3,3,'lista','activo'),(4,1,'timbra_xml','activo');
INSERT INTO adm_accion_grupo VALUES (1,1,'activo'),(1,2,'activo'),(1,3,'activo'),(2,2,'activo'),(4,1,'inactivo');
INSERT INTO pr_etapa VALUES (1,'ALTA','activo'),(2,'TIMBRADO','activo'),(3,'CANCELADO','activo'),(4,'DESHABILITADO','inactivo');
INSERT INTO pr_etapa_proceso VALUES (1,1,'activo'),(2,4,'activo'),(3,1,'activo'),(4,1,'activo');
INSERT INTO fc_csd VALUES (1,1),(2,2);
INSERT INTO org_sucursal VALUES (1,1),(2,2);
INSERT INTO org_empresa VALUES (1,'Emisor Uno Ficticio','AAA010101AAA'),(2,'Emisor Dos Ficticio','BBB010101BBB');
INSERT INTO com_cliente VALUES (1,'García, Ñúñez & Compañía 100%_A','ABC010101AB1'),(2,'GARCIA CONSTRUCTORA 100XXA','ABX010101AB2');
INSERT INTO com_sucursal VALUES (1,1),(2,2);
INSERT INTO cat_sat_moneda VALUES (1,'MXN'),(2,'USD');
INSERT INTO fc_factura VALUES
    (1,1,1,1,'A','A-000169','00000000-0000-4000-8000-000000000001','2026-12-01 00:00:00','TIMBRADO',5000,800,0,5800,'inactivo','activo'),
    (2,1,1,1,'A','A-001690','00000000-0000-4000-8000-000000000002','2026-12-31 23:59:59.999999','TIMBRADO',5800,0,0,5800.0001,'inactivo','activo'),
    (3,2,2,2,'B','B-000169','SIN UUID','2026-12-31 23:59:59','ALTA',300,0,0,300,NULL,'activo'),
    (4,2,2,2,'B','169','00000000-0000-4000-8000-000000000004','2027-01-01 00:00:00','TIMBRADO',5000,0,0,5800,'inactivo','activo'),
    (5,1,1,1,'A','A-000169-P','00000000-0000-4000-8000-000000000005','2026-12-01 00:00:00','TIMBRADO',5000,800,0,5800,'activo','activo'),
    (6,1,1,1,'A','%_!X','00000000-0000-4000-8000-000000000006','2026-11-30 23:59:59.999999','CANCELADO',100,0,0,100,'inactivo','inactivo');
INSERT INTO fc_factura
SELECT 20+n,1,1,1,'PAG',CONCAT('F',n),'SIN UUID',
    CASE WHEN n<=6 THEN '2026-12-18 12:00:00' ELSE '2026-12-19 12:00:00' END,
    'ALTA',10,0,0,10,'inactivo','activo'
FROM (SELECT 1 n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6
      UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 UNION SELECT 11 UNION SELECT 12) filas;
INSERT INTO fc_nota_credito SELECT * FROM fc_factura WHERE id=1;
INSERT INTO fc_complemento_pago SELECT * FROM fc_factura WHERE id=1;

USE busqueda_ficticia;
INSERT INTO adm_accion VALUES
  (5,1,'genera_pdf','activo'),(6,1,'descarga_xml','activo'),(7,1,'envia_cfdi','activo');
INSERT INTO adm_accion_grupo VALUES
  (1,5,'activo'),(1,6,'activo'),(1,7,'activo'),
  (2,5,'activo'),(2,6,'activo'),(4,1,'activo');
CREATE TABLE com_email_cte(id INT PRIMARY KEY, com_cliente_id INT, descripcion VARCHAR(254), status VARCHAR(20));
CREATE TABLE fc_email(id INT PRIMARY KEY AUTO_INCREMENT, fc_factura_id INT, com_email_cte_id INT, status VARCHAR(20));
INSERT INTO com_email_cte VALUES
  (1,1,'controlado@example.test','activo'),(2,1,'inactivo@example.test','inactivo'),
  (3,1,'incorrecto','activo'),(4,2,'ajeno@example.test','activo'),
  (5,1,'deshabilitado@example.test','activo');
INSERT INTO fc_email(fc_factura_id,com_email_cte_id,status) VALUES
  (1,1,'activo'),(1,2,'activo'),(1,5,'inactivo'),(4,4,'activo'),
  (31,4,'activo'),(32,3,'activo'),(33,1,'activo'),(34,1,'activo'),(35,1,'activo'),(36,1,'activo');
CREATE TABLE not_rel_mensaje(id BIGINT PRIMARY KEY AUTO_INCREMENT, not_mensaje_id BIGINT NOT NULL, not_receptor_id BIGINT NOT NULL);
CREATE TABLE qa_mensaje(id BIGINT PRIMARY KEY AUTO_INCREMENT, asunto TEXT);
CREATE TABLE qa_receptor(id BIGINT PRIMARY KEY, email VARCHAR(254));
INSERT INTO qa_receptor VALUES (1,'controlado@example.test');
CREATE TABLE not_adjunto(id BIGINT PRIMARY KEY AUTO_INCREMENT, not_mensaje_id BIGINT, doc_documento_id BIGINT, huella CHAR(64));
UPDATE fc_factura SET folio_fiscal='00000000-0000-4000-8000-000000000032',etapa='TIMBRADO' WHERE id=32;
CREATE TABLE fc_notificacion(id BIGINT PRIMARY KEY AUTO_INCREMENT, fc_factura_id BIGINT, not_mensaje_id BIGINT, status VARCHAR(20));
CREATE TABLE not_mensaje_etapa(id BIGINT PRIMARY KEY AUTO_INCREMENT, not_mensaje_id BIGINT, pr_etapa_proceso_id BIGINT);
CREATE TABLE not_rel_mensaje_etapa(id BIGINT PRIMARY KEY AUTO_INCREMENT, not_rel_mensaje_id BIGINT, pr_etapa_proceso_id BIGINT);
CREATE TABLE doc_tipo_documento(id INT PRIMARY KEY, descripcion VARCHAR(30));
CREATE TABLE doc_documento(id BIGINT PRIMARY KEY, doc_tipo_documento_id INT, ruta_absoluta VARCHAR(600));
INSERT INTO doc_tipo_documento VALUES (1,'xml_sin_timbrar'),(2,'CFDI PDF');
INSERT INTO pr_etapa VALUES (5,'ENVIADO','activo');
ALTER TABLE pr_etapa_proceso ADD COLUMN id INT AUTO_INCREMENT PRIMARY KEY;
INSERT INTO pr_etapa_proceso(pr_etapa_id,adm_accion_id,status) VALUES (5,7,'activo');
INSERT INTO fc_factura
VALUES (7,1,1,1,'A','QA-7','00000000-0000-4000-8000-000000000007','2026-12-01 00:00:00',
        'TIMBRADO',5000,800,0,5800,'inactivo','activo'),
       (8,1,1,1,'A','QA-8','00000000-0000-4000-8000-000000000008','2026-12-01 00:00:00',
        'TIMBRADO',5000,800,0,5800,'inactivo','activo'),
       (33,1,1,1,'A','QA-33','00000000-0000-4000-8000-000000000033','2026-12-01 00:00:00',
        'TIMBRADO',5000,800,0,5800,'inactivo','activo'),
       (34,1,1,1,'A','QA-34','00000000-0000-4000-8000-000000000034','2026-12-01 00:00:00',
        'TIMBRADO',5000,800,0,5800,'inactivo','activo'),
       (35,1,1,1,'A','QA-35','00000000-0000-4000-8000-000000000035','2026-12-01 00:00:00',
        'TIMBRADO',5000,800,0,5800,'inactivo','activo'),
       (36,1,1,1,'A','QA-36','00000000-0000-4000-8000-000000000036','2026-12-01 00:00:00',
        'TIMBRADO',5000,800,0,5800,'inactivo','activo');

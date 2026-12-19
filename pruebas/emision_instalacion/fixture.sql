CREATE DATABASE emision_ficticia;
USE emision_ficticia;
CREATE TABLE adm_usuario (id INT PRIMARY KEY, adm_grupo_id INT, user VARCHAR(30), status VARCHAR(8));
CREATE TABLE adm_grupo (id INT PRIMARY KEY, root VARCHAR(8), status VARCHAR(8), descripcion VARCHAR(50));
CREATE TABLE adm_seccion (id INT PRIMARY KEY, descripcion VARCHAR(30), status VARCHAR(8));
CREATE TABLE adm_accion (
  id INT PRIMARY KEY AUTO_INCREMENT, adm_seccion_id INT, descripcion VARCHAR(40), status VARCHAR(8),
  codigo VARCHAR(90), codigo_bis VARCHAR(90), etiqueta_label VARCHAR(40), titulo VARCHAR(40),
  descripcion_select VARCHAR(90), alias VARCHAR(40), seguridad VARCHAR(8), visible VARCHAR(8),
  es_view VARCHAR(8), inicio VARCHAR(8), lista VARCHAR(8), es_lista VARCHAR(8), es_modal VARCHAR(8),
  es_status VARCHAR(8), usuario_alta_id INT, usuario_update_id INT,
  UNIQUE(adm_seccion_id, descripcion)
);
CREATE TABLE adm_accion_grupo (
  id INT PRIMARY KEY AUTO_INCREMENT, adm_accion_id INT, adm_grupo_id INT, status VARCHAR(8),
  usuario_alta_id INT, usuario_update_id INT, codigo VARCHAR(40), codigo_bis VARCHAR(40),
  descripcion VARCHAR(90), descripcion_select VARCHAR(90), predeterminado VARCHAR(8),
  UNIQUE(adm_accion_id, adm_grupo_id)
);
INSERT INTO adm_grupo VALUES (1,'activo','activo','Administrador Sistema'), (2,'inactivo','activo','Operación ficticia');
INSERT INTO adm_usuario VALUES (3,1,'admin','activo'), (4,2,'ficticio','activo');
INSERT INTO adm_seccion VALUES (5,'fc_factura','activo');
INSERT INTO adm_accion (id,adm_seccion_id,descripcion,status) VALUES (6,5,'alta_bd','activo');
INSERT INTO adm_accion_grupo (adm_accion_id,adm_grupo_id,status) VALUES (6,2,'activo');

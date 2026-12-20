CREATE DATABASE telegram_ficticia;
USE telegram_ficticia;
CREATE TABLE adm_grupo (id BIGINT PRIMARY KEY, descripcion VARCHAR(40), status VARCHAR(8));
CREATE TABLE adm_usuario (id BIGINT PRIMARY KEY, adm_grupo_id BIGINT, status VARCHAR(8), nombre VARCHAR(40));
CREATE TABLE adm_seccion (id BIGINT PRIMARY KEY, descripcion VARCHAR(40), status VARCHAR(8));
CREATE TABLE adm_accion (id BIGINT PRIMARY KEY, adm_seccion_id BIGINT, descripcion VARCHAR(40), status VARCHAR(8));
CREATE TABLE adm_accion_grupo (adm_accion_id BIGINT, adm_grupo_id BIGINT, status VARCHAR(8),
    PRIMARY KEY (adm_accion_id,adm_grupo_id));
INSERT INTO adm_grupo VALUES (1,'Integración principal','activo'),(2,'Lectura','activo'),(3,'Otro integrador','activo'),(4,'Ventas','activo');
INSERT INTO adm_usuario VALUES (8,1,'activo','Bot ficticio'),(9,3,'activo','Otro bot'),(42,2,'activo','Una persona'),(43,4,'activo','Otra persona');
INSERT INTO adm_seccion VALUES (1,'adm_usuario','activo');
INSERT INTO adm_accion VALUES (1,1,'telegram_delega','activo');
INSERT INTO adm_accion_grupo VALUES (1,1,'activo'),(1,3,'activo');

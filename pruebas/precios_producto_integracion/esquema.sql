CREATE DATABASE qa_precios CHARACTER SET utf8mb4;
USE qa_precios;
CREATE TABLE com_producto(id BIGINT NOT NULL PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB;
CREATE TABLE com_cliente(id BIGINT NOT NULL PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB;
CREATE TABLE adm_usuario(id BIGINT NOT NULL PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB;
INSERT INTO com_cliente VALUES(1,'activo'),(2,'activo'),(3,'inactivo');
INSERT INTO adm_usuario VALUES(1,'activo'),(2,'inactivo');
INSERT INTO com_producto VALUES(1,'activo'),(2,'activo'),(3,'activo'),(4,'activo'),(5,'activo'),(6,'activo'),(7,'activo'),(8,'activo'),(9,'activo'),(10,'activo'),(11,'activo'),(12,'activo'),(13,'activo'),(14,'activo'),(15,'inactivo'),(40,'activo'),(41,'activo'),(42,'activo');

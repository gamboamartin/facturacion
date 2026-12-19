USE busqueda_ficticia;

INSERT INTO adm_accion VALUES (47,1,'cancela_bd','activo'),(48,1,'verifica_cancelacion','activo');
INSERT INTO adm_accion_grupo VALUES (1,47,'activo'),(1,48,'activo'),(2,47,'activo');
DELETE FROM adm_accion_grupo WHERE adm_grupo_id=1 AND adm_accion_id IN (2,3);

CREATE TABLE cat_sat_motivo_cancelacion (
    id INT PRIMARY KEY, codigo CHAR(2) NOT NULL UNIQUE, descripcion VARCHAR(120), status VARCHAR(20)
);
INSERT INTO cat_sat_motivo_cancelacion VALUES
    (1,'01','Con relación','activo'),(2,'02','Sin relación','activo'),(3,'03','No se llevó a cabo','activo');

CREATE TABLE fc_cfdi_sellado (id INT PRIMARY KEY, fc_factura_id INT NOT NULL, uuid CHAR(36), INDEX(fc_factura_id));
INSERT INTO fc_cfdi_sellado
    SELECT id,id,folio_fiscal FROM fc_factura WHERE id IN (1,2,4,5);

CREATE TABLE fc_cancelacion (
    id INT AUTO_INCREMENT PRIMARY KEY,fc_factura_id INT NOT NULL,cat_sat_motivo_cancelacion_id INT,
    codigo_bis VARCHAR(48), fecha_alta DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(fc_factura_id)
);
CREATE TABLE qa_envio_cancelacion (id CHAR(36) PRIMARY KEY, llamadas INT NOT NULL);

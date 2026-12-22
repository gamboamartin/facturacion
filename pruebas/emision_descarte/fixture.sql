USE busqueda_ficticia;
CREATE TABLE fc_prefactura (id BIGINT PRIMARY KEY) ENGINE=InnoDB;
CREATE TABLE fc_prefactura_factura (
    id BIGINT PRIMARY KEY,
    factura_id INT NOT NULL,
    prefactura_id BIGINT NOT NULL,
    UNIQUE KEY (factura_id),
    FOREIGN KEY (prefactura_id) REFERENCES fc_prefactura (id)
) ENGINE=InnoDB;
INSERT INTO fc_prefactura VALUES (231);
INSERT INTO fc_prefactura_factura VALUES (1,23,231);
INSERT INTO adm_accion VALUES (31,1,'elimina_relacion_api','activo');
INSERT INTO adm_accion_grupo VALUES (1,31,'activo');

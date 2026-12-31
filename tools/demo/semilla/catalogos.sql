-- Solo para el entorno de documentación aislado. Sin datos de clientes, certificados ni usuarios de la demo general.
START TRANSACTION;
INSERT INTO adm_grupo (id,descripcion,descripcion_select,codigo,codigo_bis,alias,status,root,solo_mi_info,usuario_alta_id,usuario_update_id)
VALUES (1,'Documentación','Documentación','DOC','DOC','DOC','activo','inactivo','activo',1,1);
INSERT INTO adm_accion_grupo (adm_accion_id,adm_grupo_id,status,usuario_alta_id,usuario_update_id,codigo,codigo_bis,descripcion_select,descripcion)
SELECT a.id,1,'activo',1,1,CONCAT('DOC-',a.id),CONCAT('DOC-',a.id),a.descripcion,a.descripcion
FROM adm_accion a JOIN adm_seccion s ON s.id=a.adm_seccion_id
WHERE a.seguridad='activo' AND a.status='activo'
AND ((s.descripcion='fc_prefactura' AND a.descripcion IN ('consulta','modifica','modifica_bd','alta','plantilla_pedido','importar_pedido'))
    OR (s.descripcion='adm_session' AND a.descripcion IN ('inicio','logout','login','loguea')));
INSERT INTO fc_prefactura_validacion_config(id,exigir_prefactura,permitir_excepciones,usuario_update_id)
VALUES (1,0,0,1);
INSERT INTO fc_prefactura_folio_config(id,prefijo,siguiente,usuario_update_id) VALUES (1,'DEMO-',1,1);
INSERT INTO dp_calle (status,id,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id)
VALUES ('activo',1,'DEMO','Calle de prueba','DEMO','DEMO','Calle de prueba',1,1);
INSERT INTO dp_colonia_postal (status,id,dp_cp_id,dp_colonia_id,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id)
SELECT 'activo',1,cp.id,col.id,'DEMO','Colonia de prueba','DEMO','DEMO','Colonia de prueba',1,1
FROM dp_cp cp JOIN dp_colonia col ON col.status='activo' WHERE cp.descripcion='01000' LIMIT 1;
INSERT INTO dp_calle_pertenece (status,id,dp_calle_id,dp_colonia_postal_id,georeferencia,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id)
VALUES ('activo',1,1,1,'0,0','DEMO','Calle de prueba 1','DEMO','DEMO','Calle de prueba 1',1,1);
INSERT INTO org_empresa (status,id,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id,
    nombre_comercial,fecha_inicio_operaciones,fecha_ultimo_cambio_sat,email_sat,telefono_1,rfc,razon_social,
    cat_sat_regimen_fiscal_id,dp_calle_pertenece_id,exterior,org_tipo_empresa_id,cat_sat_tipo_persona_id)
VALUES ('activo',1,'DEMO','Emisor de ejemplo','DEMO','DEMO','Emisor de ejemplo',1,1,
    'Emisor de ejemplo',CURRENT_DATE,CURRENT_DATE,'emisor@demo.invalid','0000000000','AAA010101AAA','Emisor de ejemplo',
    (SELECT id FROM cat_sat_regimen_fiscal WHERE codigo='601'),1,'1',
    (SELECT MIN(id) FROM org_tipo_empresa),(SELECT id FROM cat_sat_tipo_persona WHERE codigo='PM'));
INSERT INTO org_sucursal (status,id,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id,
    org_empresa_id,org_tipo_sucursal_id,fecha_inicio_operaciones,exterior,telefono_1,serie,dp_calle_pertenece_id)
VALUES ('activo',1,'DEMO','Matriz de prueba','DEMO','DEMO','Matriz de prueba',1,1,1,
    (SELECT MIN(id) FROM org_tipo_sucursal),CURRENT_DATE,'1','0000000000','DEMO',1);
-- Referencia de emisor para el editor. No contiene certificados, claves ni contraseña.
INSERT INTO fc_csd (id,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id,org_sucursal_id,serie,status)
VALUES (1,'DEMO','Emisor de ejemplo','DEMO','DEMO','Emisor de ejemplo',1,1,1,'DEMO','activo');
INSERT INTO com_cliente (status,id,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id,
    razon_social,rfc,numero_exterior,numero_interior,telefono,cat_sat_regimen_fiscal_id,cat_sat_moneda_id,
    cat_sat_forma_pago_id,cat_sat_metodo_pago_id,cat_sat_uso_cfdi_id,cat_sat_tipo_de_comprobante_id,com_tipo_cliente_id,
    pais,estado,municipio,colonia,calle,cp,porcentaje_comision,dp_municipio_id)
VALUES ('activo',1,'Cliente de ejemplo','DEMO','DEMO','Cliente de ejemplo',1,1,'Cliente de ejemplo','BBB010101BBB',
    '1','','0000000000',(SELECT id FROM cat_sat_regimen_fiscal WHERE codigo='601'),
    (SELECT id FROM cat_sat_moneda WHERE codigo='MXN'),(SELECT id FROM cat_sat_forma_pago WHERE codigo='03'),
    (SELECT id FROM cat_sat_metodo_pago WHERE codigo='PUE'),(SELECT id FROM cat_sat_uso_cfdi WHERE codigo='G03'),
    (SELECT id FROM cat_sat_tipo_de_comprobante WHERE codigo='I'),(SELECT MIN(id) FROM com_tipo_cliente),
    'México','Ciudad de México','Álvaro Obregón','Colonia de prueba','Calle de prueba','01000',0,
    (SELECT dp_municipio_id FROM dp_cp WHERE descripcion='01000'));
INSERT INTO com_sucursal (status,id,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id,
    com_cliente_id,com_tipo_sucursal_id,dp_calle_pertenece_id,pais,estado,municipio,colonia,calle,cp,dp_municipio_id)
VALUES ('activo',1,'DEMO','Matriz de ejemplo','DEMO','DEMO','Matriz de ejemplo',1,1,1,(SELECT MIN(id) FROM com_tipo_sucursal),1,
    'México','Ciudad de México','Álvaro Obregón','Colonia de prueba','Calle de prueba','01000',
    (SELECT dp_municipio_id FROM dp_cp WHERE descripcion='01000'));
INSERT INTO com_producto (status,codigo,descripcion,alias,codigo_bis,descripcion_select,usuario_alta_id,usuario_update_id,
    precio,cat_sat_producto_id,cat_sat_unidad_id,cat_sat_obj_imp_id,com_tipo_producto_id,cat_sat_conf_imps_id,aplica_predial,codigo_sat)
SELECT 'activo',codigo,concepto,codigo,codigo,concepto,1,1,precio,(SELECT MIN(id) FROM cat_sat_producto),
    (SELECT id FROM cat_sat_unidad WHERE codigo='E48'),(SELECT id FROM cat_sat_obj_imp WHERE codigo='01'),
    (SELECT MIN(id) FROM com_tipo_producto),(SELECT MIN(id) FROM cat_sat_conf_imps),'inactivo','01010101'
FROM (SELECT 'DEMO-ARREGLO' codigo,'Arreglo' concepto,600 precio UNION ALL
      SELECT 'DEMO-MATERIAL','Material',300 UNION ALL SELECT 'DEMO-ENVIO','Envío',80 UNION ALL
      SELECT 'DEMO-MANO-OBRA','Mano de obra',200) productos;
COMMIT;

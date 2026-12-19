<?php
declare(strict_types=1);

namespace config {
    final class pac
    {
        public string $pac_prov = 'simulado';
    }
}

namespace gamboamartin\facturacion\models {
    use PDO;
    use RuntimeException;

    class fc_factura
    {
        public function __construct(private readonly PDO $link)
        {
        }

        public function alta_registro(array $registro): object
        {
            if (!$this->link->inTransaction()) {
                throw new RuntimeException('La factura de prueba requiere transacción.');
            }
            $serie = $this->link->prepare('SELECT serie FROM fc_csd WHERE id=?');
            $serie->execute([$registro['fc_csd_id']]);
            $serie = $serie->fetchColumn();
            $folio = $this->link->prepare('SELECT COUNT(*)+1 FROM fc_factura WHERE fc_csd_id=?');
            $folio->execute([$registro['fc_csd_id']]);
            $folio = $serie . '-' . str_pad((string)$folio->fetchColumn(),6,'0',STR_PAD_LEFT);
            $q = $this->link->prepare("INSERT INTO fc_factura
                (fc_csd_id,com_sucursal_id,cat_sat_moneda_id,serie,folio,folio_fiscal,fecha,etapa,status,es_plantilla,
                cat_sat_forma_pago_id,cat_sat_metodo_pago_id,com_tipo_cambio_id,cat_sat_uso_cfdi_id,cat_sat_regimen_fiscal_id,
                dp_calle_pertenece_id,exportacion,observaciones)
                VALUES(?,?,?,?,?,'SIN UUID',?,'ALTA','activo','inactivo',?,?,?,?,?,?,?,?)");
            $q->execute([$registro['fc_csd_id'],$registro['com_sucursal_id'],$registro['cat_sat_moneda_id'],$serie,$folio,$registro['fecha'],
                $registro['cat_sat_forma_pago_id'],$registro['cat_sat_metodo_pago_id'],$registro['com_tipo_cambio_id'],
                $registro['cat_sat_uso_cfdi_id'],1,1,$registro['exportacion'],$registro['observaciones'] ?? null]);
            return (object)['registro_id'=>(int)$this->link->lastInsertId()];
        }

        public function get_factura(...$argumentos): array
        {
            return ['id'=>$argumentos['registro_id'],'datos_fiscales'=>'prueba aislada'];
        }

        protected function data_factura(array $datos): array|\stdClass
        {
            return (object)$datos;
        }

        protected function antes_timbrar_pac(int $id): void
        {
            $this->link->exec("UPDATE fc_timbrado_intento SET estado='enviado' WHERE factura_id=$id");
        }

        public function timbra_xml(...$argumentos): array
        {
            $id = $argumentos['registro_id'];
            $intento = str_repeat('8',32);
            $uuid = '00000000-0000-4000-8000-00000000f001';
            $q = $this->link->prepare("INSERT INTO fc_timbrado_intento (factura_id,intento,estado,uuid,codigo,fecha_update)
                VALUES (?,?, 'preparando','','PREPARANDO',NOW())");
            $q->execute([$id,$intento]);
            $datos = $this->get_factura(...$argumentos);
            if (($_SERVER['HTTP_X_QA_RESULTADO_PAC'] ?? '') === 'contenido-distinto') {
                $datos['datos_fiscales'] = 'receptor ficticio distinto';
            }
            $this->data_factura($datos);
            try {
                $this->antes_timbrar_pac($id);
            } catch (_cliente_error_api) {
                $this->link->exec("UPDATE fc_timbrado_intento SET codigo='FALLO_PREVIO' WHERE factura_id=$id");
                return [];
            }
            $this->link->exec("INSERT INTO emision_pac_simulado (factura_id) VALUES ($id)");
            if (($_SERVER['HTTP_X_QA_RESULTADO_PAC'] ?? '') === 'incierto') {
                $this->link->exec("UPDATE fc_timbrado_intento SET estado='revision_requerida' WHERE factura_id=$id");
                return [];
            }
            $q = $this->link->prepare("UPDATE fc_factura SET folio_fiscal=?,etapa='TIMBRADO' WHERE id=?");
            $q->execute([$uuid,$id]);
            $q = $this->link->prepare("INSERT INTO fc_cfdi_sellado (id,fc_factura_id,uuid) VALUES (?,?,?)");
            $q->execute([$id,$id,$uuid]);
            $q = $this->link->prepare("UPDATE fc_timbrado_intento SET estado='completo',uuid=? WHERE factura_id=?");
            $q->execute([$uuid,$id]);
            return [];
        }
    }

    class EmisionModeloDoble
    {
        public function __construct(PDO $link)
        {
        }
    }

    foreach (['fc_factura_documento','fc_factura_etapa','fc_partida','fc_cuenta_predial',
        'fc_retenido','fc_cfdi_sellado','fc_traslado','fc_uuid_fc'] as $modelo) {
        class_alias(EmisionModeloDoble::class,__NAMESPACE__ . '\\' . $modelo);
    }

    /** El laboratorio comprueba transacción, persistencia y repetición en la frontera ORM. */
    final class fc_relacion
    {
        public function __construct(private readonly PDO $link)
        {
        }

        public function alta_registro(array $datos): object
        {
            if (!$this->link->inTransaction()) {
                throw new RuntimeException('Falta la transacción de la prueba.');
            }
            $q = $this->link->prepare("INSERT INTO fc_relacion (fc_factura_id,cat_sat_tipo_relacion_id,status) VALUES (?,?,'activo')");
            $q->execute([$datos['fc_factura_id'],$datos['cat_sat_tipo_relacion_id']]);
            return (object)['registro_id'=>(int)$this->link->lastInsertId()];
        }
    }

    final class fc_factura_relacionada
    {
        public function __construct(private readonly PDO $link)
        {
        }

        public function alta_registro(array $datos): object
        {
            if (!$this->link->inTransaction()) {
                throw new RuntimeException('Falta la transacción de la prueba.');
            }
            $q = $this->link->prepare("INSERT INTO fc_factura_relacionada (fc_relacion_id,fc_factura_id,status) VALUES (?,?,'activo')");
            $q->execute([$datos['fc_relacion_id'],$datos['fc_factura_id']]);
            return (object)['registro_id'=>(int)$this->link->lastInsertId()];
        }
    }
}

namespace {
    if (PHP_SAPI === 'cli-server' && is_file(sys_get_temp_dir().'/qa-clientes-api')) {
        $dir = sys_get_temp_dir().'/archivos';
        if (!is_dir($dir)) {
            mkdir($dir,0700);
        }
        $ruta = $dir.'/emision.pem';
        if (!is_file($ruta)) {
            $llave = openssl_pkey_new(['private_key_bits'=>2048]);
            $solicitud = openssl_csr_new(['commonName'=>'Emision ficticia'], $llave, ['digest_alg'=>'sha256']);
            $certificado = openssl_csr_sign($solicitud, null, $llave, 1, ['digest_alg'=>'sha256']);
            openssl_x509_export($certificado,$certificadoPublico);
            file_put_contents($ruta,$certificadoPublico,LOCK_EX);
        }
    }
    require dirname(__DIR__).'/clientes_api/router.php';
}

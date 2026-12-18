<?php
declare(strict_types=1);

namespace gamboamartin\errores {
    class errores
    {
        public static bool $error = false;

        public function error(string $mensaje, mixed ...$datos): array
        {
            self::$error = true;
            return ['error' => true, 'mensaje' => $mensaje];
        }
    }
}

namespace gamboamartin\validacion {
    class validacion
    {
        public function valida_existencia_keys(array $keys, array|object $registro): bool
        {
            foreach ($keys as $key) {
                if (!array_key_exists($key, (array)$registro)) {
                    (new \gamboamartin\errores\errores())->error('Falta dato ficticio');
                    return false;
                }
            }
            return true;
        }
    }
}

namespace gamboamartin\facturacion\models {
    use PDO;
    use RuntimeException;

    class _transacciones_fc
    {
        public string $tabla = 'fc_factura';
        public string $key_filtro_id = 'fc_factura.id';

        public function __construct(public PDO $link)
        {
        }

        public function filtro_and(array $filtro, mixed ...$argumentos): object
        {
            $id = $filtro['fc_factura.id'] ?? 0;
            $consulta = $this->link->prepare(
                "SELECT f.*,f.id AS fc_factura_id,f.folio AS fc_factura_folio,
                 f.folio_fiscal AS fc_factura_folio_fiscal,f.etapa AS fc_factura_etapa,
                 f.folio_fiscal AS fc_factura_uuid,f.total AS fc_factura_total,c.com_cliente_id,
                 'Emisor QA' AS org_empresa_razon_social,'AAA010101AAA' AS org_empresa_rfc
                 FROM fc_factura f JOIN com_sucursal c ON c.id=f.com_sucursal_id
                 WHERE f.id=? AND (f.id<>4 OR ?<>1)"
            );
            $consulta->execute([$id, (int)($_SESSION['grupo_id'] ?? 0)]);
            return self::resultado($consulta->fetchAll(PDO::FETCH_ASSOC));
        }

        public function registro(int $registro_id, bool $retorno_obj = false, mixed ...$opciones): mixed
        {
            $fila = $this->filtro_and(['fc_factura.id' => $registro_id])->registros[0] ?? [];
            return $retorno_obj ? (object)$fila : $fila;
        }

        public function envia_factura(_notificacion $modelo_notificacion, int $registro_id): object
        {
            $q = $this->link->prepare('SELECT r.id,r.not_mensaje_id,r.not_receptor_id FROM not_rel_mensaje r
                JOIN fc_notificacion n ON n.not_mensaje_id=r.not_mensaje_id WHERE n.fc_factura_id=?');
            $q->execute([$registro_id]);
            $receptor = $q->fetch(PDO::FETCH_ASSOC);
            if (!$receptor || (int)$receptor['not_receptor_id'] !== 1) {
                throw new RuntimeException('La entrega no corresponde al destinatario controlado');
            }
            $id = (int)$receptor['id'];
            $mensaje = (int)$receptor['not_mensaje_id'];
            $guardia = new _correo_guardia($this->link);
            $guardia->iniciar($this->tabla, $registro_id, $mensaje, $id);
            $adjuntos = $this->link->prepare('SELECT huella FROM not_adjunto WHERE not_mensaje_id=? ORDER BY doc_documento_id');
            $adjuntos->execute([$mensaje]);
            $huellas = $adjuntos->fetchAll(PDO::FETCH_COLUMN);
            file_put_contents(sys_get_temp_dir() . '/entregas', $registro_id . "\n" . implode("\n", $huellas) . "\n",
                FILE_APPEND | LOCK_EX);
            $guardia->marcar($id, 'aceptado', 'SMTP_ACEPTADO', '250');
            $guardia->marcar($id, 'completo', 'ENVIO_CONFIRMADO');
            $this->link->prepare('INSERT INTO not_mensaje_etapa(not_mensaje_id,pr_etapa_proceso_id) VALUES(?,5)')
                ->execute([$mensaje]);
            return (object)['enviado' => true];
        }

        public static function resultado(array $registros): object
        {
            return (object)['n_registros' => count($registros), 'registros' => $registros];
        }
    }

    class fc_factura extends _transacciones_fc
    {
    }

    class _doc
    {
        public string $tabla = 'fc_factura_documento';

        public function __construct(protected PDO $link)
        {
        }

        public function filtro_and(array $filtro, mixed ...$argumentos): object
        {
            $id = $filtro['fc_factura.id'] ?? 0;
            $registros = [];
            $tipos = ['xml_sin_timbrar' => 'xml', 'CFDI PDF' => 'pdf'];
            $tipo_solicitado = $filtro['doc_tipo_documento.descripcion'] ?? null;
            foreach (self::archivos((int)$id) as $indice => [$tipo, $ruta]) {
                if (!is_file($ruta) || ($tipo_solicitado !== null && $tipo_solicitado !== $tipo)) {
                    continue;
                }
                $registros[] = [
                    'doc_documento_id' => (int)$id * 10 + $indice,
                    'doc_documento_ruta_absoluta' => $ruta,
                    'doc_documento_name_out' => basename($ruta),
                    'doc_tipo_documento_descripcion' => $tipo,
                    'doc_extension_descripcion' => $tipos[$tipo],
                ];
            }
            return _transacciones_fc::resultado($registros);
        }

        public static function archivos(int $id): array
        {
            $base = sys_get_temp_dir() . '/archivos/';
            return [
                1 => ['xml_sin_timbrar', $base . $id . '.xml'],
                2 => ['CFDI PDF', $base . 'persistido-' . $id . '.pdf'],
                3 => ['xml_sin_timbrar', $base . $id . '-historico.xml'],
                4 => ['CFDI PDF', $base . $id . '-historico.pdf'],
            ];
        }
    }

    class fc_factura_documento extends _doc
    {
    }

    class modelo_qa
    {
        public function __construct(protected PDO $link)
        {
        }
    }

    class _data_mail extends modelo_qa {}

    class fc_email extends _data_mail
    {
        public string $tabla = 'fc_email';

        public function filtro_and(array $filtro, mixed ...$argumentos): object
        {
            $id = $filtro['fc_factura.id'] ?? 0;
            $stmt = $this->link->prepare(
                "SELECT e.id AS com_email_cte_id,e.descripcion AS com_email_cte_descripcion,
                 e.status AS com_email_cte_status,e.com_cliente_id AS com_email_cte_com_cliente_id,s.com_cliente_id
                 FROM fc_email fe JOIN com_email_cte e ON e.id=fe.com_email_cte_id
                 JOIN fc_factura f ON f.id=fe.fc_factura_id JOIN com_sucursal s ON s.id=f.com_sucursal_id
                 WHERE fe.fc_factura_id=? AND fe.status='activo' AND e.status='activo' ORDER BY e.id"
            );
            $stmt->execute([$id]);
            return _transacciones_fc::resultado($stmt->fetchAll(PDO::FETCH_ASSOC));
        }
    }

    class _notificacion extends modelo_qa
    {
        public string $tabla = 'fc_notificacion';

        public function alta_registro(array $registro): object
        {
            $this->link->prepare("INSERT INTO fc_notificacion(fc_factura_id,not_mensaje_id,status) VALUES(?,?,'activo')")
                ->execute([$registro['fc_factura_id'], $registro['not_mensaje_id']]);
            return (object)['registro_id' => (int)$this->link->lastInsertId()];
        }
    }

    class _correo_notificacion
    {
        public static function mensaje(PDO $link): object
        {
            return new class($link) extends modelo_qa {
                public function alta_registro(array $registro): object
                {
                    $this->link->prepare('INSERT INTO qa_mensaje(asunto) VALUES(?)')->execute([$registro['asunto']]);
                    return (object)['registro_id' => (int)$this->link->lastInsertId()];
                }
            };
        }

        public static function destinatario(PDO $link): object
        {
            return new class($link) extends modelo_qa {
                public function alta_registro(array $registro): object
                {
                    $this->link->prepare('INSERT INTO not_rel_mensaje(not_mensaje_id,not_receptor_id) VALUES(?,?)')
                        ->execute([$registro['not_mensaje_id'], $registro['not_receptor_id']]);
                    return (object)['registro_id' => (int)$this->link->lastInsertId()];
                }
            };
        }
    }

    class fc_notificacion extends _notificacion {}
    class fc_factura_etapa extends modelo_qa {}
    class fc_partida extends modelo_qa {}
    class fc_cuenta_predial extends modelo_qa {}
    class fc_relacion extends modelo_qa {}
    class fc_factura_relacionada extends modelo_qa {}
    class fc_retenido extends modelo_qa {}
    class fc_cfdi_sellado extends modelo_qa {}
    class fc_traslado extends modelo_qa {}
    class fc_uuid_fc extends modelo_qa {}

    class render_qa
    {
        use _salida_pdf_temporal;

        public function pdf(mixed ...$opciones): string
        {
            $id = (int)$opciones['registro_id'];
            if ($id === 32) {
                throw new RuntimeException('Render no disponible en el fixture');
            }
            $bytes = file_get_contents(sys_get_temp_dir() . '/qa.pdf');
            if ($opciones['guarda']) {
                $ruta = sys_get_temp_dir() . '/renderizado-' . $id . '.pdf';
                file_put_contents($ruta, $bytes);
                return $ruta;
            }
            return $this->entregar_salida_temporal_pdf($bytes);
        }
    }
}

namespace gamboamartin\notificaciones\models {
    use gamboamartin\facturacion\models\_doc;
    use gamboamartin\facturacion\models\_transacciones_fc;
    use gamboamartin\facturacion\models\modelo_qa;
    use PDO;

    class not_emisor extends modelo_qa
    {
        public function registros_activos(): array
        {
            return [['not_emisor_id' => 1]];
        }
    }

    class not_receptor extends modelo_qa
    {
        public function existe(array $filtro): bool
        {
            return $this->filtro_and($filtro)->n_registros > 0;
        }

        public function filtro_and(array $filtro): object
        {
            $q = $this->link->prepare('SELECT id AS not_receptor_id FROM qa_receptor WHERE email=?');
            $q->execute([$filtro['not_receptor.email']]);
            return _transacciones_fc::resultado($q->fetchAll(PDO::FETCH_ASSOC));
        }
    }

    class not_rel_mensaje extends modelo_qa
    {
        public function filtro_and(array $filtro): object
        {
            $q = $this->link->prepare("SELECT r.id AS not_rel_mensaje_id, d.email AS not_receptor_email,
                'activo' AS not_rel_mensaje_status, 'activo' AS not_receptor_status
                FROM not_rel_mensaje r JOIN qa_receptor d ON d.id=r.not_receptor_id WHERE r.not_mensaje_id=?");
            $q->execute([$filtro['not_mensaje.id']]);
            return _transacciones_fc::resultado($q->fetchAll(PDO::FETCH_ASSOC));
        }
    }

    class not_adjunto extends modelo_qa
    {
        public function alta_registro(array $registro): object
        {
            $id = $registro['doc_documento_id'];
            [, $archivo] = _doc::archivos(intdiv($id, 10))[$id % 10];
            $this->link->prepare('INSERT INTO not_adjunto(not_mensaje_id,doc_documento_id,huella) VALUES(?,?,?)')
                ->execute([$registro['not_mensaje_id'], $id, hash_file('sha256', $archivo)]);
            return (object)['registro_id' => (int)$this->link->lastInsertId()];
        }
    }
}

namespace gamboamartin\facturacion\controllers {
    use gamboamartin\facturacion\models\render_qa;
    use RuntimeException;

    class _doctos
    {
        public function renderizador_pdf(string $tabla): render_qa
        {
            return new render_qa();
        }

        public function pdf(bool $descarga, bool $guarda, int $row_entidad_id, mixed ...$modelos): object
        {
            if ($descarga || !$guarda || !isset($modelos['modelo_sello'])) {
                throw new RuntimeException('Contrato inesperado para persistir el PDF');
            }
            $ruta = $this->renderizador_pdf('fc_factura')->pdf(guarda: true, registro_id: $row_entidad_id);
            $persistida = sys_get_temp_dir() . '/archivos/persistido-' . $row_entidad_id . '.pdf';
            if (!rename($ruta, $persistida)) {
                throw new RuntimeException('No se pudo registrar el PDF del fixture');
            }
            return (object)['registro_id' => $row_entidad_id,
                'registro_obj' => (object)['doc_documento_ruta_absoluta' => $persistida]];
        }
    }
}

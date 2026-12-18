<?php
declare(strict_types=1);

namespace Pruebas\Fc3Timbre {
    use gamboamartin\errores\errores;

    final class Cierre
    {
        public const UUID = '00000000-0000-4000-8000-000000000042';
        public const XML_PREVIO = '<Comprobante>Sin validez fiscal</Comprobante>';

        public static string $directorio;
        public static array $eventos;
        public static array $reservas;
        public static string $resultadoPac;
        public static string $etapa;
        public static ?string $uuid;
        public static bool $fallaSello;

        public static function reiniciar(string $directorio): void
        {
            self::$directorio = $directorio;
            self::$eventos = [];
            self::$reservas = [];
            self::$resultadoPac = 'aceptado';
            self::$etapa = 'ALTA';
            self::$uuid = null;
            self::$fallaSello = false;
            errores::$error = false;
        }

        public static function rutaXml(): string
        {
            return self::$directorio . '/comprobante.xml';
        }

        public static function xmlTimbrado(): string
        {
            return '<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" '
                . 'xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" '
                . 'NoCertificado="FICTICIO" Sello="FICTICIO" Certificado="FICTICIO">'
                . '<cfdi:Complemento><tfd:TimbreFiscalDigital UUID="' . self::UUID . '" '
                . 'FechaTimbrado="2026-01-01T12:00:00" NoCertificadoSAT="FICTICIO" '
                . 'RfcProvCertif="AAA010101AAA" SelloCFD="FICTICIO" SelloSAT="FICTICIO"/>'
                . '</cfdi:Complemento></cfdi:Comprobante>';
        }
    }

    final class ConexionSinBasesDeDatos extends \PDO
    {
        public function __construct()
        {
        }
    }
}

namespace base\orm {
    class modelo
    {
        public string $tabla;
        public string $key_id;
        public string $key_filtro_id;
        public int $registro_id = 42;
        public \PDO $link;
        public \gamboamartin\errores\errores $error;

        public function registro(int $registro_id, array $hijo = []): array
        {
            return [
                'fc_csd_id' => 1, 'partidas' => [],
                $this->tabla . '_total' => 100,
                $this->tabla . '_total_descuento' => 0,
                $this->tabla . '_sub_total' => 100,
                $this->tabla . '_sub_total_base' => 100,
            ];
        }
    }
}

namespace config {
    final class generales
    {
        public string $path_base;

        public function __construct()
        {
            $this->path_base = \Pruebas\Fc3Timbre\Cierre::$directorio . '/';
        }
    }

    final class pac
    {
        public string $tipo = 'xml';
        public string $pac_prov = 'DOBLE_LOCAL';
        public bool $base_64_qr = false;
    }
}

namespace gamboamartin\errores {
    final class errores
    {
        public static bool $error = false;

        public function error(string $mensaje, mixed $data = null, mixed ...$opciones): array
        {
            self::$error = true;
            return ['error' => true, 'mensaje' => $mensaje, 'data' => $data];
        }
    }
}

namespace gamboamartin\xml_cfdi_4 {
    use gamboamartin\errores\errores;
    use Pruebas\Fc3Timbre\Cierre;

    final class timbra
    {
        public function timbra(string $contenido_xml, string $ruta_cer_pem, string $ruta_key_pem, string $pac_prov): array|\stdClass
        {
            if ($pac_prov !== 'DOBLE_LOCAL' || $contenido_xml !== Cierre::XML_PREVIO) {
                throw new \LogicException('No se usaron los datos aislados de la prueba');
            }
            Cierre::$eventos[] = 'pac';
            if (Cierre::$resultadoPac === 'timeout') {
                throw new \RuntimeException('Timeout sintético');
            }
            if (Cierre::$resultadoPac === 'rechazado') {
                return (new errores())->error('Rechazo sintético');
            }
            return (object)['xml_sellado' => Cierre::xmlTimbrado(), 'qr_code' => 'QR ficticio', 'txt' => 'Cadena ficticia'];
        }
    }
}

namespace gamboamartin\plugins {
    final class files
    {
        public function guarda_archivo_fisico(string $contenido_file, string $ruta_file): string
        {
            file_put_contents($ruta_file, $contenido_file);
            return $ruta_file;
        }
    }
}

namespace gamboamartin\documento\models {
    use Pruebas\Fc3Timbre\Cierre;

    final class doc_extension_permitido
    {
        public function __construct(\PDO $link)
        {
        }

        public function existe(array $filtro): bool
        {
            return true;
        }

        public function filtro_and(array $filtro, int $limit): \stdClass
        {
            return (object)['registros' => [['doc_tipo_documento_id' => 1]]];
        }
    }

    final class doc_documento
    {
        public function __construct(\PDO $link)
        {
        }

        public function alta_documento(array $registro, array $file): \stdClass
        {
            $extension = pathinfo($file['tmp_name'], PATHINFO_EXTENSION);
            Cierre::$eventos[] = $extension;
            return (object)['registro_id' => $extension === 'jpg' ? 1 : 2];
        }
    }
}

namespace gamboamartin\proceso\models {
    use gamboamartin\errores\errores;
    use Pruebas\Fc3Timbre\Cierre;

    final class pr_proceso
    {
        public function __construct(\PDO $link)
        {
        }

        public function inserta_etapa(
            string $adm_accion,
            string $fecha,
            \base\orm\modelo $modelo,
            \gamboamartin\facturacion\models\_etapa $modelo_etapa,
            int $registro_id
        ): array|\stdClass {
            Cierre::$eventos[] = ['etapa', $modelo->tabla, $registro_id, $adm_accion];
            if ($adm_accion !== 'timbra_xml' || Cierre::$uuid !== Cierre::UUID) {
                return (new errores())->error('El catálogo solo admite timbra_xml con sello guardado');
            }
            Cierre::$etapa = 'TIMBRADO';
            return (object)['registro_id' => $registro_id];
        }
    }
}

namespace gamboamartin\facturacion\models {
    use gamboamartin\errores\errores;
    use Pruebas\Fc3Timbre\Cierre;

    final class _guardia_timbrado_documento
    {
        public static function existe(\PDO $link): bool
        {
            return true;
        }

        public static function ejecutar(\PDO $link, _tipo_cfdi_api $tipo, int $id, callable $operacion): mixed
        {
            if (isset(Cierre::$reservas[$tipo->value][$id])) {
                throw new \DomainException('El comprobante ficticio ya inició su envío');
            }
            return $operacion();
        }

        public static function reserva(_tipo_cfdi_api $tipo, int $id): void
        {
            Cierre::$reservas[$tipo->value][$id] = true;
        }
    }

    class _doc
    {
        public function alta_registro(array $registro): \stdClass
        {
            return (object)['registro_id' => 1];
        }
    }

    class _etapa
    {
        public function filtro_and(array $filtro): \stdClass
        {
            return (object)['registros' => [['pr_etapa_descripcion' => Cierre::$etapa]]];
        }
    }

    class _partida
    {
        public string $tabla = 'partida_ficticia';
    }

    class _cuenta_predial {}
    class _relacionada {}
    class _data_impuestos {}
    class _uuid_ext {}

    class _relacion
    {
        public function get_relaciones(mixed ...$argumentos): array
        {
            return [];
        }
    }

    class fc_key_pem
    {
        public function __construct(\PDO $link)
        {
        }

        public function filtro_and(array $filtro): \stdClass
        {
            return (object)['n_registros' => 0, 'registros' => []];
        }
    }

    class fc_cer_pem extends fc_key_pem {}

    class _sellado
    {
        public function __construct(private readonly string $tabla)
        {
        }

        public function get_modelo_entidad(): \stdClass
        {
            return (object)['key_id' => $this->tabla . '_id'];
        }

        public function existe(array $filtro): bool
        {
            return Cierre::$uuid !== null;
        }

        public function maqueta_datos(mixed ...$campos): array
        {
            return $campos;
        }

        public function alta_registro(array $registro): array|\stdClass
        {
            Cierre::$eventos[] = 'sello';
            if (Cierre::$fallaSello) {
                return (new errores())->error('Fallo sintético al guardar sello');
            }
            if (file_get_contents(Cierre::rutaXml()) !== Cierre::xmlTimbrado()) {
                throw new \LogicException('El XML completo debe existir antes de guardar el sello');
            }
            Cierre::$uuid = $registro['uuid'];
            return (object)['registro_id' => 1];
        }
    }
}

namespace Pruebas\Fc3Timbre {
    use gamboamartin\errores\errores;
    use gamboamartin\facturacion\models\{
        _cuenta_predial, _data_impuestos, _doc, _etapa, _partida, _relacion,
        _relacionada, _transacciones_fc, _uuid_ext
    };

    require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_tipo_cfdi_api.php';
    require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_transacciones_fc.php';

    final class Modelo extends _transacciones_fc
    {
        public function __construct(string $tabla)
        {
            $this->tabla = $tabla;
            $this->key_id = $tabla . '_id';
            $this->key_filtro_id = $tabla . '.id';
            $this->link = new ConexionSinBasesDeDatos();
            $this->error = new errores();
        }

        protected function data_factura(array $row_entidad): array|\stdClass
        {
            return [];
        }

        public function genera_xml(
            _doc $modelo_documento,
            _etapa $modelo_etapa,
            _partida $modelo_partida,
            _cuenta_predial $modelo_predial,
            _relacion $modelo_relacion,
            _relacionada $modelo_relacionada,
            _data_impuestos $modelo_retencion,
            _data_impuestos $modelo_traslado,
            _uuid_ext $modelo_uuid_ext,
            int $registro_id,
            string $tipo
        ): array|\stdClass {
            Cierre::$eventos[] = 'xml_previo';
            file_put_contents(Cierre::rutaXml(), Cierre::XML_PREVIO);
            return (object)['doc_documento_ruta_absoluta' => Cierre::rutaXml()];
        }
    }
}

<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use Closure;
use DOMDocument;
use DOMXPath;
use gamboamartin\errores\errores;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Adaptador del catálogo fiscal; no timbra, cancela ni envía notificaciones. */
final class _descarga_documentos
{
    private Closure $pdf;
    public function __construct(private _transacciones_fc $modelo, private _doc $documentos,
        callable $pdf, private string $raizArchivos, private array $columnasBusqueda)
    {
        if (!in_array($modelo->tabla, ['fc_factura','fc_nota_credito','fc_complemento_pago'], true)) {
            throw new InvalidArgumentException('El módulo no admite esta descarga.');
        }
        $this->pdf = Closure::fromCallable($pdf);
    }

    /** Construye los mismos filtros visibles del listado sin aceptar nombres SQL del navegador. */
    public function seleccionar(array $entrada): array
    {
        $permitidas = ['fecha_inicio','fecha_fin','folio','total','rfc','busqueda'];
        if (array_diff(array_keys($entrada), $permitidas)) throw new InvalidArgumentException('Los filtros no son válidos.');
        $valores = [];
        foreach ($permitidas as $campo) {
            $valor = $entrada[$campo] ?? '';
            if (!is_string($valor) || strlen($valor) > 255 || str_contains($valor, "\0")) {
                throw new InvalidArgumentException('Los filtros no son válidos.');
            }
            $valores[$campo] = trim($valor);
        }
        $tabla = $this->modelo->tabla;
        $extra = $rango = $busqueda = [];
        foreach (['folio'=>$tabla.'.folio', 'total'=>$tabla.'.total', 'rfc'=>'com_cliente.rfc'] as $campo=>$columna) {
            if ($valores[$campo] !== '') $extra[] = [$columna=>['operador'=>'LIKE',
                'valor'=>addslashes('%'.$valores[$campo].'%'), 'comparacion'=>'AND']];
        }
        foreach (['fecha_inicio','fecha_fin'] as $campo) {
            $valor = $valores[$campo];
            if ($valor !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $valor, $partes)
                || !checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1]))) {
                throw new InvalidArgumentException('Indica fechas válidas para la descarga.');
            }
        }
        if ($valores['fecha_inicio'] !== '' || $valores['fecha_fin'] !== '') {
            $desde = $valores['fecha_inicio'] ?: '2000-01-01';
            $hasta = $valores['fecha_fin'] ?: date('Y-m-d');
            if ($desde > $hasta) throw new InvalidArgumentException('La fecha inicial debe ser anterior a la final.');
            $rango[$tabla.'.fecha'] = ['valor1'=>$desde.' 00:00:00', 'valor2'=>$hasta.' 23:59:59'];
        }
        if ($valores['busqueda'] !== '') {
            foreach ($this->columnasBusqueda as $indice=>$columna) {
                // Las columnas proceden de la configuración del controlador, nunca del POST.
                if (!is_string($columna) || !preg_match('/^[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+$/D', $columna)) {
                    throw new RuntimeException('La búsqueda del módulo no está configurada.');
                }
                $busqueda[$indice][$columna] = ['operador'=>'LIKE',
                    'valor'=>addslashes('%'.$valores['busqueda'].'%'), 'comparacion'=>'OR'];
            }
        }
        $r = $this->modelo->filtro_and(columnas: [$tabla.'_id'], con_sq: false,
            filtro_extra: $extra, filtro_rango: $rango, filtro_especial: $busqueda,
            limit: _descarga_lote::MAXIMO+1, order: [$tabla.'.id'=>'DESC']);
        if (errores::$error) throw new RuntimeException('No se pudo consultar la selección.');
        $ids = array_map(static fn(array $fila): int => (int)$fila[$tabla.'_id'], $r->registros);
        if (count($ids) > _descarga_lote::MAXIMO) throw new InvalidArgumentException('Hay más de 1000 resultados. Reduce los filtros antes de descargar.');
        return _descarga_lote::ids($ids);
    }

    private function registro(int $id): ?array
    {
        $t = $this->modelo->tabla;
        // filtro_and conserva filtro_seguridad y la visibilidad del modelo, también al reanudar.
        $r = $this->modelo->filtro_and(columnas: [$t.'_id',$t.'_folio',$t.'_folio_fiscal',$t.'_etapa'],
            con_sq:false, filtro:[$t.'.id'=>$id], limit:1);
        if (errores::$error) throw new RuntimeException('No se pudo consultar el comprobante.');
        return $r->registros[0] ?? null;
    }

    public function validar_seleccion(array $ids): array
    {
        $ids = _descarga_lote::ids($ids);
        $t = $this->modelo->tabla;
        $r = $this->modelo->filtro_and(columnas:[$t.'_id'], con_sq:false,
            in:['llave'=>$t.'.id','values'=>$ids], limit:_descarga_lote::MAXIMO);
        if (errores::$error) throw new RuntimeException('No se pudo verificar la selección.');
        $disponibles = array_map(static fn(array $fila):int => (int)$fila[$t.'_id'], $r->registros);
        if (array_diff($ids, $disponibles)) throw new InvalidArgumentException('La selección contiene un comprobante no disponible para tu perfil.');
        return $ids;
    }

    private function archivo(string $ruta, ?string $directorioTemporal=null): bool
    {
        if ($ruta === '' || !str_starts_with($ruta, '/') || str_contains($ruta, "\0")) return false;
        $actual = '';
        foreach (explode('/', $ruta) as $parte) {
            if ($parte === '') continue;
            if ($parte === '.' || $parte === '..') return false;
            $actual .= '/'.$parte;
            if (is_link($actual)) return false;
        }
        $real=realpath($ruta);
        if ($real===false || !is_file($real) || !is_readable($real)) return false;
        if ($directorioTemporal!==null) {
            $base=realpath($directorioTemporal);
            return $base!==false && dirname($real)===$base && preg_match('/^\.render-[a-f0-9]{32}\.pdf$/D',basename($real))===1;
        }
        $base=realpath($this->raizArchivos);
        return $base!==false && str_starts_with($real,rtrim($base,'/').'/');
    }

    /** Guarda un PDF privado en el mismo formato que valida resolver(). */
    public static function guardar_pdf_temporal(string $directorio, string $contenido): string
    {
        $ruta = $directorio . '/.render-' . bin2hex(random_bytes(16)) . '.pdf';
        $archivo = fopen($ruta, 'x+b');
        if ($archivo === false) throw new RuntimeException('No se pudo reservar el PDF.');
        try {
            if (!chmod($ruta, 0600)) throw new RuntimeException('No se pudo proteger el PDF.');
            for ($offset = 0, $total = strlen($contenido); $offset < $total; $offset += $escritos) {
                $escritos = fwrite($archivo, substr($contenido, $offset, 1048576));
                if ($escritos === false || $escritos === 0) {
                    throw new RuntimeException('No se pudo guardar el PDF completo.');
                }
            }
            if (!fflush($archivo)) throw new RuntimeException('No se pudo guardar el PDF completo.');
        } catch (Throwable $error) {
            fclose($archivo);
            unlink($ruta);
            throw $error;
        }
        fclose($archivo);
        return $ruta;
    }

    public static function xml_valido(string $contenido, string $uuid): string
    {
        if (stripos($contenido, '<!DOCTYPE') !== false || stripos($contenido, '<!ENTITY') !== false) return 'XML_NO_VALIDO';
        $anterior = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument();
            if (!$dom->loadXML($contenido, LIBXML_NONET) || $dom->documentElement?->localName !== 'Comprobante'
                || !in_array($dom->documentElement->namespaceURI, ['http://www.sat.gob.mx/cfd/4','http://www.sat.gob.mx/cfd/3'], true)) return 'XML_NO_VALIDO';
            $xp = new DOMXPath($dom); $xp->registerNamespace('tfd', 'http://www.sat.gob.mx/TimbreFiscalDigital');
            $timbres = $xp->query('//tfd:TimbreFiscalDigital');
            if ($uuid === '') return $timbres->length === 0 ? '' : 'UUID_NO_COINCIDE';
            return $timbres->length === 1 && strtoupper($timbres->item(0)->getAttribute('UUID')) === strtoupper($uuid)
                ? '' : 'UUID_NO_COINCIDE';
        } finally { libxml_clear_errors(); libxml_use_internal_errors($anterior); }
    }

    private function xml(int $id, string $uuid): array
    {
        $r = $this->documentos->filtro_and(columnas: ['doc_documento_ruta_absoluta'], con_sq:false,
            filtro:[$this->modelo->tabla.'.id'=>$id, 'doc_tipo_documento.descripcion'=>'xml_sin_timbrar'],
            order:[$this->documentos->tabla.'.id'=>'DESC']);
        if (errores::$error) return ['error'=>'NO_DISPONIBLE'];
        $error = 'NO_DISPONIBLE';
        foreach ($r->registros as $fila) {
            $ruta = $fila['doc_documento_ruta_absoluta'] ?? '';
            if (!is_string($ruta) || !$this->archivo($ruta)) { $error='ARCHIVO_NO_VALIDO'; continue; }
            $tamano = filesize($ruta);
            if ($tamano === false || $tamano < 1 || $tamano > 20971520) { $error='ARCHIVO_NO_VALIDO'; continue; }
            $contenido = file_get_contents($ruta,false,null,0,20971521);
            $error = is_string($contenido) && strlen($contenido)<=20971520
                ? self::xml_valido($contenido, $uuid) : 'XML_NO_VALIDO';
            if ($error === '') return ['ruta'=>$ruta];
        }
        return ['error'=>$error];
    }

    /** Busca la representación registrada para no reemplazar adjuntos de notificaciones pendientes. */
    public function pdf_registrado(int $id): ?string
    {
        $r = $this->documentos->filtro_and(columnas: ['doc_documento_ruta_absoluta'], con_sq: false,
            filtro: [$this->modelo->tabla.'.id'=>$id, 'doc_tipo_documento.descripcion'=>'CFDI PDF'],
            order: [$this->documentos->tabla.'.id'=>'DESC']);
        if (errores::$error) throw new RuntimeException('No se pudo consultar el PDF registrado.');
        foreach ($r->registros as $fila) {
            $ruta = $fila['doc_documento_ruta_absoluta'] ?? null;
            if (is_string($ruta) && $this->archivo($ruta) && file_get_contents($ruta, false, null, 0, 5) === '%PDF-') {
                return $ruta;
            }
        }
        return null;
    }

    public function resolver(int $id, string $modo, ?string $directorioTemporal=null): array
    {
        errores::$error = false;
        $t = $this->modelo->tabla;
        try {
            $registro = $this->registro($id);
            if ($registro === null) return ['archivos'=>[], 'errores'=>['xml'=>'NO_AUTORIZADO','pdf'=>'NO_AUTORIZADO']];
            $uuid = trim((string)($registro[$t.'_folio_fiscal'] ?? ''));
            if (strtoupper($uuid) === 'SIN UUID') $uuid = '';
            $resultado = ['folio'=>(string)$registro[$t.'_folio'], 'archivos'=>[], 'errores'=>[],
                'situacion_fiscal'=>$uuid === '' ? 'sin_timbrar' : 'timbrado'];
            if (str_contains(strtoupper((string)($registro[$t.'_etapa'] ?? '')), 'CANCEL')) $resultado['situacion_fiscal']='cancelado';
            if (in_array($modo, ['xml','ambos'], true)) {
                $xml = $this->xml($id, $uuid);
                if (isset($xml['ruta'])) $resultado['archivos']['xml']=$xml['ruta'];
                else $resultado['errores']['xml']=$xml['error'];
            }
            errores::$error = false;
            if (in_array($modo, ['pdf','ambos'], true)) {
                try {
                    $ruta = ($this->pdf)($id,$directorioTemporal);
                    if (errores::$error || !is_string($ruta) || !$this->archivo($ruta,$directorioTemporal)
                        || file_get_contents($ruta, false, null, 0, 5) !== '%PDF-') throw new RuntimeException('PDF');
                    $resultado['archivos']['pdf']=$ruta;
                } catch (Throwable) { $resultado['errores']['pdf']='PDF_NO_DISPONIBLE'; }
            }
            return $resultado;
        } finally { errores::$error = false; }
    }
}

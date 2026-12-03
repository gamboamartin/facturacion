<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use Closure;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Trabajos privados reanudables. El adaptador resuelve documentos y sus permisos de registro. */
final class _descarga_lote
{
    public const MAXIMO = 1000;
    public const MAX_BYTES = 536870912;
    /** Cuatro horas de inactividad; las lecturas nunca renuevan el plazo. */
    public const TTL = 14400;
    public const MAX_INTENTOS = 3;
    private Closure $autorizado;
    private Closure $resolver;
    private string $ambito;
    private const CODIGOS = ['NO_DISPONIBLE','NO_AUTORIZADO','XML_NO_VALIDO','UUID_NO_COINCIDE',
        'PDF_NO_DISPONIBLE','LIMITE_TAMANO','ARCHIVO_NO_VALIDO','ERROR_DOCUMENTO'];

    public function __construct(
        private string $raizPrivada,
        private int $usuarioId,
        private string $seccion,
        callable $autorizado,
        callable $resolverArchivos,
        private array $raicesPermitidas,
        string $huellaSesion
    ) {
        if ($usuarioId < 1 || $huellaSesion === '' || !in_array($seccion,
            ['fc_factura','fc_nota_credito','fc_complemento_pago'], true)) {
            throw new InvalidArgumentException('La sesión de descarga no es válida.');
        }
        if (!$raicesPermitidas || !str_starts_with($raizPrivada, '/')) {
            throw new InvalidArgumentException('La carpeta de descarga no es válida.');
        }
        $this->raizPrivada = rtrim($raizPrivada, '/');
        $this->ambito = hash('sha256', $usuarioId.'|'.$seccion.'|'.hash('sha256', $huellaSesion));
        $this->autorizado = Closure::fromCallable($autorizado);
        $this->resolver = Closure::fromCallable($resolverArchivos);
    }

    public static function ids(array $ids): array
    {
        if (!$ids || count($ids) > self::MAXIMO) throw new InvalidArgumentException('Selecciona entre 1 y 1000 comprobantes.');
        $resultado = [];
        foreach ($ids as $id) {
            if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string)$id)
                || filter_var($id, FILTER_VALIDATE_INT) === false) {
                throw new InvalidArgumentException('La selección contiene un identificador no válido.');
            }
            $resultado[(int)$id] = (int)$id;
        }
        return array_values($resultado);
    }

    private function permitir(string $modo): void
    {
        if (!in_array($modo, ['xml','pdf','ambos'], true) || ($this->autorizado)($this->seccion, $modo) !== true) {
            throw new RuntimeException('No tienes permiso para esta descarga.');
        }
    }

    /** Rechaza enlaces, incluidos los componentes intermedios de una ruta. */
    private static function sin_enlaces(string $ruta): bool
    {
        if (!str_starts_with($ruta, '/') || str_contains($ruta, "\0")) return false;
        $actual = '';
        foreach (explode('/', $ruta) as $parte) {
            if ($parte === '') continue;
            if ($parte === '.' || $parte === '..') return false;
            $actual .= '/'.$parte;
            if (is_link($actual)) return false;
        }
        return true;
    }

    private function carpeta(bool $crear = false): string
    {
        $ruta = $this->raizPrivada.'/'.$this->ambito;
        if (!self::sin_enlaces($ruta)) throw new RuntimeException('La carpeta de descarga no es válida.');
        if ($crear && !is_dir($ruta) && !mkdir($ruta, 0700, true) && !is_dir($ruta)) {
            throw new RuntimeException('No se pudo preparar la descarga.');
        }
        if ($crear) { chmod($this->raizPrivada, 0700); chmod($ruta, 0700); }
        return $ruta;
    }

    private function ruta(string $token): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new InvalidArgumentException('La descarga no existe.');
        $ruta = $this->carpeta().'/'.$token;
        if (!is_dir($ruta) || !self::sin_enlaces($ruta)) throw new InvalidArgumentException('La descarga no existe.');
        return $ruta;
    }

    private function leer(string $ruta): array
    {
        $archivo = $ruta.'/estado.json';
        if (!self::sin_enlaces($archivo) || !is_file($archivo)) throw new RuntimeException('La descarga no está disponible.');
        $estado = json_decode((string)file_get_contents($archivo), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($estado) || ($estado['ambito'] ?? null) !== $this->ambito
            || ($estado['usuario'] ?? null) !== $this->usuarioId || ($estado['seccion'] ?? null) !== $this->seccion) {
            throw new RuntimeException('La descarga no está disponible.');
        }
        $this->permitir($estado['modo'] ?? '');
        return $estado;
    }

    private function guardar(string $ruta, array $estado): void
    {
        $tmp = $ruta.'/estado-'.bin2hex(random_bytes(8)).'.tmp';
        if (file_put_contents($tmp, json_encode($estado, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) === false) {
            throw new RuntimeException('No se pudo guardar el progreso.');
        }
        chmod($tmp, 0600);
        if (!rename($tmp, $ruta.'/estado.json')) { unlink($tmp); throw new RuntimeException('No se pudo guardar el progreso.'); }
    }

    private function resumen(array $estado): array
    {
        $expirado = time() >= $estado['vence'];
        $resultados = $estado['resultados'];
        $conteos = array_count_values(array_column($resultados, 'estado'));
        $procesados = count($resultados);
        return ['token'=>$estado['token'], 'modo'=>$estado['modo'], 'estado'=>$expirado ? 'expirado' : $estado['estado'],
            'total'=>count($estado['ids']), 'procesados'=>$procesados,
            'correctos'=>$conteos['correcto'] ?? 0, 'parciales'=>$conteos['parcial'] ?? 0,
            'fallidos'=>$conteos['fallido'] ?? 0, 'porcentaje'=>(int)floor(100*$procesados/count($estado['ids'])),
            'resultados'=>$resultados, 'descarga_disponible'=>!$expirado && $estado['estado'] === 'listo',
            'vence_en'=>max(0, $estado['vence']-time()), 'ocupado'=>false];
    }

    private function bloqueo(string $ruta, bool $escritura): mixed
    {
        $archivo = $ruta.'/bloqueo';
        if (!self::sin_enlaces($archivo) || !is_file($archivo)) throw new RuntimeException('La descarga no está disponible.');
        $recurso = fopen($archivo, 'r+');
        if (!$recurso) throw new RuntimeException('La descarga no está disponible.');
        if (!flock($recurso, ($escritura ? LOCK_EX : LOCK_SH) | LOCK_NB)) { fclose($recurso); return null; }
        return $recurso;
    }

    public function iniciar(array $ids, string $modo): array
    {
        $this->permitir($modo);
        $ids = self::ids($ids);
        if (!class_exists(ZipArchive::class)) throw new RuntimeException('El servidor no tiene disponible la compresión ZIP.');
        $padre = $this->carpeta(true);
        $this->limpiar_ambito_vencido($padre);
        $token = bin2hex(random_bytes(32));
        $ruta = $padre.'/'.$token;
        if (!mkdir($ruta, 0700)) throw new RuntimeException('No se pudo iniciar la descarga.');
        touch($ruta.'/bloqueo'); chmod($ruta.'/bloqueo', 0600);
        $estado = ['token'=>$token,'ambito'=>$this->ambito,'usuario'=>$this->usuarioId,'seccion'=>$this->seccion,
            'modo'=>$modo,'ids'=>$ids,'estado'=>'pendiente','resultados'=>[],'intentos'=>[],'bytes'=>0,'vence'=>time()+self::TTL];
        $this->guardar($ruta, $estado);
        return $this->resumen($estado);
    }

    public function estado(string $token): array
    {
        $ruta = $this->ruta($token);
        $estado = $this->leer($ruta);
        $lock = $this->bloqueo($ruta, false);
        if (!$lock) return ['token'=>$token,'estado'=>'ocupado','ocupado'=>true];
        try { return $this->resumen($this->leer($ruta)); }
        finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function archivo_permitido(string $archivo, ?string $directorio = null, string $tipo = ''): bool
    {
        if (!self::sin_enlaces($archivo) || !is_file($archivo) || !is_readable($archivo)) return false;
        $real = realpath($archivo);
        if ($real === false) return false;
        if ($tipo === 'pdf' && $directorio !== null && dirname($archivo) === $directorio
            && preg_match('/^\.render-[a-f0-9]{32}\.pdf$/D', basename($archivo))
            && dirname($real) === realpath($directorio)) return true;
        $privada = realpath($this->raizPrivada);
        if ($privada !== false && str_starts_with($real, $privada.'/')) return false;
        foreach ($this->raicesPermitidas as $raiz) {
            if (!is_string($raiz) || !self::sin_enlaces($raiz)) continue;
            $base = realpath($raiz);
            if ($base !== false && str_starts_with($real, rtrim($base, '/').'/')) return true;
        }
        return false;
    }

    private static function codigo(mixed $codigo): string
    {
        return is_string($codigo) && in_array($codigo, self::CODIGOS, true) ? $codigo : 'ERROR_DOCUMENTO';
    }

    /** Procesa unidades pequeñas; no sostiene bloqueos de sesión PHP ni usa red. */
    public function procesar(string $token): array
    {
        $ruta = $this->ruta($token);
        $this->leer($ruta);
        $lock = $this->bloqueo($ruta, true);
        if (!$lock) return ['token'=>$token,'estado'=>'ocupado','ocupado'=>true];
        try {
            $estado = $this->leer($ruta);
            if (time() >= $estado['vence']) { $this->borrar_archivos($ruta); return $this->resumen($estado); }
            if (in_array($estado['estado'], ['listo','cancelado','error'], true)) return $this->resumen($estado);
            $estado['estado'] = 'procesando';
            $limite = $estado['modo'] === 'xml' ? 10 : 1;
            $inicio = microtime(true);
            for ($i=0; $i<$limite && count($estado['resultados'])<count($estado['ids']); $i++) {
                $this->permitir($estado['modo']);
                $id = $estado['ids'][count($estado['resultados'])];
                $intentos = (int)($estado['intentos'][$id] ?? 0);
                $estado['intentos'][$id] = $intentos+1;
                $this->guardar($ruta, $estado);
                try {
                    $this->procesar_documento($ruta, $estado, $id, $intentos < self::MAX_INTENTOS);
                } catch (Throwable $e) {
                    $estado['estado'] = 'error';
                    $this->guardar($ruta, $estado);
                    return $this->resumen($estado);
                }
                unset($estado['intentos'][$id]);
                // Caducidad por inactividad: sólo el progreso POST renueva el plazo.
                $estado['vence'] = time()+self::TTL;
                $this->guardar($ruta, $estado);
                if (microtime(true)-$inicio >= 8) break;
            }
            if (count($estado['resultados']) === count($estado['ids'])) {
                try { $this->reportes($ruta, $estado); }
                catch (Throwable $e) {
                    $estado['estado'] = 'error';
                    $this->guardar($ruta, $estado);
                    return $this->resumen($estado);
                }
                $estado['estado'] = 'listo';
                $estado['vence'] = time()+self::TTL;
                $this->guardar($ruta, $estado);
            }
            return $this->resumen($estado);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function prefijo_documento(): string
    {
        return match ($this->seccion) {
            'fc_factura'=>'factura', 'fc_nota_credito'=>'nota-de-credito',
            'fc_complemento_pago'=>'complemento-de-pago'
        };
    }

    private function nombre_zip(): string
    {
        return match ($this->seccion) {
            'fc_factura'=>'facturas-documentos.zip', 'fc_nota_credito'=>'notas-de-credito-documentos.zip',
            'fc_complemento_pago'=>'complementos-de-pago-documentos.zip'
        };
    }

    private function limpiar_pdf_temporales(string $ruta): void
    {
        foreach (new \DirectoryIterator($ruta) as $archivo) {
            if ($archivo->isDot() || $archivo->isLink() || !$archivo->isFile()) continue;
            if (preg_match('/^\.render-[a-f0-9]{32}\.pdf$/D', $archivo->getFilename())) unlink($archivo->getPathname());
        }
    }

    private function procesar_documento(string $ruta, array &$estado, int $id, bool $intentar = true): void
    {
        // Retira intermedios de un proceso interrumpido antes de llamar al adaptador.
        $this->limpiar_pdf_temporales($ruta);
        try { $this->preparar_documento($ruta, $estado, $id, $intentar); }
        finally { $this->limpiar_pdf_temporales($ruta); }
    }

    private function preparar_documento(string $ruta, array &$estado, int $id, bool $intentar): void
    {
        $tipos = $estado['modo'] === 'ambos' ? ['xml','pdf'] : [$estado['modo']];
        $resultado = ['id'=>$id,'folio'=>'','situacion_fiscal'=>'sin_timbrar','estado'=>'fallido','archivos'=>[],'errores'=>[]];
        try { $datos = $intentar ? ($this->resolver)($id, $estado['modo'], $ruta)
            : ['errores'=>array_fill_keys($tipos, 'ERROR_DOCUMENTO')]; }
        catch (Throwable $e) { $datos = []; }
        if (!is_array($datos)) $datos = [];
        $folio = is_string($datos['folio'] ?? null) ? $datos['folio'] : '';
        $folio = substr(preg_replace('/[^A-Za-z0-9_-]/', '_', $folio) ?? '', 0, 80);
        $resultado['folio'] = $folio;
        $situacion = $datos['situacion_fiscal'] ?? 'sin_timbrar';
        $resultado['situacion_fiscal'] = in_array($situacion, ['timbrado','sin_timbrar','cancelado'], true) ? $situacion : 'sin_timbrar';
        if (!self::sin_enlaces($ruta.'/documentos.zip')) throw new RuntimeException('El archivo de descarga no es válido.');
        $zip = new ZipArchive();
        if ($zip->open($ruta.'/documentos.zip', ZipArchive::CREATE) !== true) throw new RuntimeException('No se pudo preparar el ZIP.');
        try {
            // Un proceso interrumpido pudo cerrar el ZIP sin persistir su cursor JSON.
            // Retira sólo las entradas del documento actual, aunque haya cambiado su folio.
            $patron = '/^(?:XML|PDF)\/'.preg_quote($this->prefijo_documento().'-'.$id, '/').'(?=-|\.)(?:-[^\/]*)?\.(?:xml|pdf)$/D';
            $bytes = 0;
            for ($indice=0; $indice<$zip->numFiles; $indice++) {
                $entradaZip = $zip->statIndex($indice);
                if (!is_array($entradaZip)) continue;
                if (preg_match($patron, $entradaZip['name'])) {
                    $zip->deleteName($entradaZip['name']);
                } elseif (str_starts_with($entradaZip['name'], 'XML/') || str_starts_with($entradaZip['name'], 'PDF/')) {
                    $bytes += (int)$entradaZip['size'];
                }
            }
            $estado['bytes'] = $bytes;
            foreach ($tipos as $tipo) {
                $origen = $datos['archivos'][$tipo] ?? null;
                if (!is_string($origen) || !$this->archivo_permitido($origen, $ruta, $tipo)) {
                    $resultado['errores'][$tipo] = isset($datos['errores'][$tipo]) ? self::codigo($datos['errores'][$tipo]) : 'ARCHIVO_NO_VALIDO';
                    continue;
                }
                clearstatcache(true, $origen);
                $tamano = filesize($origen);
                if ($tamano === false || $tamano <= 0) { $resultado['errores'][$tipo] = 'ARCHIVO_NO_VALIDO'; continue; }
                if ($estado['bytes']+$tamano > self::MAX_BYTES) { $resultado['errores'][$tipo] = 'LIMITE_TAMANO'; continue; }
                $spool = $ruta.'/'.$id.'.'.$tipo;
                if (!self::sin_enlaces($spool)) { $resultado['errores'][$tipo] = 'ARCHIVO_NO_VALIDO'; continue; }
                if (is_file($spool)) unlink($spool);
                $entrada = fopen($origen, 'rb');
                $salida = fopen($spool, 'x+b');
                if (!$entrada || !$salida) {
                    if (is_resource($entrada)) fclose($entrada);
                    if (is_resource($salida)) fclose($salida);
                    $resultado['errores'][$tipo] = 'ERROR_DOCUMENTO';
                    continue;
                }
                chmod($spool, 0600);
                try { $copiados = stream_copy_to_stream($entrada, $salida, self::MAX_BYTES-$estado['bytes']+1); }
                finally { fclose($entrada); fclose($salida); }
                if ($copiados === false || $copiados <= 0) { $resultado['errores'][$tipo] = 'ERROR_DOCUMENTO'; continue; }
                if ($estado['bytes']+$copiados > self::MAX_BYTES) { $resultado['errores'][$tipo] = 'LIMITE_TAMANO'; continue; }
                $tamano = $copiados;
                $nombre = strtoupper($tipo).'/'.$this->prefijo_documento().'-'.$id.($folio !== '' ? '-'.$folio : '').'.'.$tipo;
                if ($zip->locateName($nombre) !== false) $zip->deleteName($nombre);
                if (!$zip->addFile($spool, $nombre)) { $resultado['errores'][$tipo] = 'ERROR_DOCUMENTO'; continue; }
                $estado['bytes'] += $tamano;
                $resultado['archivos'][] = $tipo;
            }
        } finally {
            $cerrado = $zip->close();
            foreach ($tipos as $tipo) { $spool = $ruta.'/'.$id.'.'.$tipo; if (is_file($spool) && !is_link($spool)) unlink($spool); }
        }
        if (!$cerrado) throw new RuntimeException('No se pudo guardar el ZIP.');
        if (is_file($ruta.'/documentos.zip')) chmod($ruta.'/documentos.zip', 0600);
        $resultado['estado'] = count($resultado['archivos']) === count($tipos) ? 'correcto'
            : ($resultado['archivos'] ? 'parcial' : 'fallido');
        $estado['resultados'][] = $resultado;
    }

    private function reportes(string $ruta, array $estado): void
    {
        if (!self::sin_enlaces($ruta.'/documentos.zip')) throw new RuntimeException('El archivo de descarga no es válido.');
        $zip = new ZipArchive();
        if ($zip->open($ruta.'/documentos.zip', ZipArchive::CREATE) !== true) throw new RuntimeException('No se pudo preparar el reporte.');
        try {
            $zip->addFromString('reportes/resultados.json', json_encode($estado['resultados'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $csv = fopen('php://temp', 'r+');
            fputcsv($csv, ['id','folio','situacion_fiscal','resultado','archivos','errores'], ',', '"', '');
            foreach ($estado['resultados'] as $r) {
                $folio = str_starts_with($r['folio'], '-') ? "'".$r['folio'] : $r['folio'];
                fputcsv($csv, [$r['id'],$folio,$r['situacion_fiscal'],$r['estado'],implode('|',$r['archivos']),implode('|',$r['errores'])], ',', '"', '');
            }
            rewind($csv); $contenido = stream_get_contents($csv); fclose($csv);
            $zip->addFromString('reportes/resultados.csv', $contenido);
        } finally { $cerrado = $zip->close(); }
        if (!$cerrado) throw new RuntimeException('No se pudo guardar el reporte.');
        chmod($ruta.'/documentos.zip', 0600);
    }

    public function descargar(string $token): array
    {
        $ruta = $this->ruta($token);
        $this->leer($ruta);
        $lock = $this->bloqueo($ruta, false);
        if (!$lock) return ['token'=>$token,'estado'=>'ocupado','ocupado'=>true];
        try {
            $estado = $this->leer($ruta);
            $archivo = $ruta.'/documentos.zip';
            if (time()>=$estado['vence'] || $estado['estado']!=='listo' || !self::sin_enlaces($archivo) || !is_file($archivo)) {
                throw new RuntimeException('La descarga todavía no está disponible o venció.');
            }
            return ['ruta'=>$archivo,'nombre'=>$this->nombre_zip(),'tamano'=>filesize($archivo)];
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function cancelar(string $token): array
    {
        $ruta = $this->ruta($token); $this->leer($ruta);
        $lock = $this->bloqueo($ruta, true);
        if (!$lock) return ['token'=>$token,'estado'=>'ocupado','ocupado'=>true];
        try {
            $estado = $this->leer($ruta);
            $this->borrar_archivos($ruta);
            $estado['estado'] = 'cancelado';
            $this->guardar($ruta, $estado);
            return $this->resumen($estado);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function borrar_archivos(string $ruta): void
    {
        foreach (new \DirectoryIterator($ruta) as $archivo) {
            if ($archivo->isDot() || $archivo->isLink() || !$archivo->isFile()) continue;
            if (in_array($archivo->getFilename(), ['estado.json','bloqueo'], true)) continue;
            unlink($archivo->getPathname());
        }
    }

    /** Depuración operativa offline; no requiere ni interpreta sesiones web activas.
     * Por defecto sólo informa conteos. Ejecutar con el usuario propietario del directorio.
     */
    public static function limpiar_vencidos(string $raiz, int $limite = 100, bool $aplicar = false): array
    {
        if ($limite < 1 || $limite > 10000 || !self::sin_enlaces($raiz)) {
            throw new InvalidArgumentException('La configuración de limpieza no es válida.');
        }
        $conteos = ['examinados'=>0,'vencidos'=>0,'eliminables'=>0,'eliminados'=>0,
            'ocupados'=>0,'ignorados'=>0,'errores'=>0,'aplicado'=>$aplicar];
        if (!file_exists($raiz)) return $conteos;
        if (!is_dir($raiz)) throw new InvalidArgumentException('La carpeta de limpieza no es válida.');
        $ambitos = 0;
        foreach (new \DirectoryIterator($raiz) as $ambito) {
            if ($ambito->isDot()) continue;
            if (++$ambitos > $limite * 10) break;
            if ($ambito->isLink() || !$ambito->isDir() || !preg_match('/^[a-f0-9]{64}$/D', $ambito->getFilename())) {
                $conteos['ignorados']++;
                continue;
            }
            foreach (new \DirectoryIterator($ambito->getPathname()) as $trabajo) {
                if ($trabajo->isDot()) continue;
                if ($conteos['examinados'] >= $limite) return $conteos;
                $conteos['examinados']++;
                if ($trabajo->isLink() || !$trabajo->isDir() || !preg_match('/^[a-f0-9]{64}$/D', $trabajo->getFilename())) {
                    $conteos['ignorados']++;
                    continue;
                }
                $ruta = $trabajo->getPathname();
                $lock = null;
                try {
                    if (!self::sin_enlaces($ruta.'/bloqueo') || !is_file($ruta.'/bloqueo')) {
                        $conteos['ignorados']++;
                        continue;
                    }
                    $lock = fopen($ruta.'/bloqueo', 'r');
                    if (!$lock) { $conteos['errores']++; continue; }
                    if (!flock($lock, LOCK_EX | LOCK_NB)) { $conteos['ocupados']++; continue; }
                    $archivo = $ruta.'/estado.json';
                    if (!self::sin_enlaces($archivo) || !is_file($archivo) || filesize($archivo) > 4194304) {
                        $conteos['ignorados']++;
                        continue;
                    }
                    $estado = json_decode((string)file_get_contents($archivo), true, 32, JSON_THROW_ON_ERROR);
                    if (!is_array($estado) || ($estado['token'] ?? null) !== $trabajo->getFilename()
                        || ($estado['ambito'] ?? null) !== $ambito->getFilename()
                        || !is_int($estado['usuario'] ?? null) || $estado['usuario'] < 1
                        || !in_array($estado['seccion'] ?? null, ['fc_factura','fc_nota_credito','fc_complemento_pago'], true)
                        || !in_array($estado['modo'] ?? null, ['xml','pdf','ambos'], true)
                        || !is_int($estado['vence'] ?? null) || $estado['vence'] < 1
                        || !is_array($estado['ids'] ?? null) || !$estado['ids'] || count($estado['ids']) > self::MAXIMO) {
                        $conteos['ignorados']++;
                        continue;
                    }
                    self::ids($estado['ids']);
                    if (!in_array($estado['estado'] ?? null, ['pendiente','procesando','listo','cancelado','error'], true)) {
                        $conteos['ignorados']++;
                        continue;
                    }
                    if (time() < $estado['vence']) continue;
                    $conteos['vencidos']++;
                    $archivos = [];
                    $conocido = true;
                    foreach (new \DirectoryIterator($ruta) as $fichero) {
                        if ($fichero->isDot()) continue;
                        $nombre = $fichero->getFilename();
                        if ($fichero->isLink() || !$fichero->isFile()
                            || !(in_array($nombre, ['estado.json','bloqueo','documentos.zip'], true)
                                || preg_match('/^estado-[a-f0-9]{16}\.tmp$/D', $nombre)
                                || preg_match('/^\.render-[a-f0-9]{32}\.pdf$/D', $nombre)
                                || preg_match('/^[1-9][0-9]*\.(?:xml|pdf)$/D', $nombre))) {
                            $conocido = false;
                            break;
                        }
                        $archivos[] = $fichero->getPathname();
                    }
                    if (!$conocido) { $conteos['ignorados']++; continue; }
                    $conteos['eliminables']++;
                    if (!$aplicar) continue;
                    foreach ($archivos as $fichero) {
                        if (!unlink($fichero)) throw new RuntimeException('Limpieza incompleta.');
                    }
                    if (!rmdir($ruta)) throw new RuntimeException('Limpieza incompleta.');
                    $conteos['eliminados']++;
                } catch (Throwable $e) {
                    $conteos['errores']++;
                } finally {
                    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
                }
            }
        }
        return $conteos;
    }

    /** TTL impide acceder; la eliminación ocurre al iniciar otro lote del mismo ámbito.
     * Un trabajo operativo externo debe depurar ámbitos abandonados sin exponerlos por HTTP.
     */
    private function limpiar_ambito_vencido(string $padre): void
    {
        $vistos = 0;
        foreach (new \DirectoryIterator($padre) as $archivo) {
            if ($vistos++ >= 20) break;
            if ($archivo->isDot() || $archivo->isLink() || !$archivo->isDir()
                || !preg_match('/^[a-f0-9]{64}$/D', $archivo->getFilename())) continue;
            $ruta = $archivo->getPathname();
            try {
                $estado = $this->leer($ruta);
                if (time() < $estado['vence']) continue;
                $lock = $this->bloqueo($ruta, true);
                if (!$lock) continue;
                try {
                    $this->borrar_archivos($ruta);
                    unlink($ruta.'/estado.json');
                    unlink($ruta.'/bloqueo');
                    rmdir($ruta);
                } finally { flock($lock, LOCK_UN); fclose($lock); }
            } catch (Throwable $e) { continue; }
        }
    }
}

<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/** Idempotencia, control de versión y auditoría transaccional de los borradores REST. */
final class _emision_borrador_api
{
    private readonly _emision_resumen_api $resumen;
    private readonly _cfdi_operaciones_api $documentos;

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
        $this->resumen = new _emision_resumen_api($link,$grupo,$usuario);
        $this->documentos = new _cfdi_operaciones_api($link,$grupo,$usuario,_tipo_cfdi_api::Factura);
    }

    public static function accion(string $metodo, string $recurso): string
    {
        return match ($recurso) {
            'partidas' => match ($metodo) {
                'POST'=>'alta_partida_bd', 'PATCH','PUT'=>'modifica_partida_bd', 'DELETE'=>'elimina_partida_api',
            },
            'relaciones' => $metodo === 'POST' ? 'fc_relacion_alta_bd' : 'elimina_relacion_api',
            default => match ($metodo) {
                'POST'=>'alta_bd', 'PATCH','PUT'=>'modifica_bd', 'DELETE'=>'elimina_bd',
            },
        };
    }

    public static function clave(?string $clave): string
    {
        if ($clave === null || preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/D', $clave) !== 1) {
            throw new _cliente_error_api('Envía un encabezado Idempotency-Key válido.',400,'IDEMPOTENCIA_INVALIDA');
        }
        return hash('sha256',$clave);
    }

    public static function versionSolicitada(?int $id, ?string $cabecera): ?string
    {
        if ($id === null) {
            return null;
        }
        if ($cabecera === null || !preg_match('/\A"([a-f0-9]{64})"\z/D',$cabecera,$m)) {
            throw new _cliente_error_api('Envía el ETag vigente en If-Match.',412,'VERSION_REQUERIDA');
        }
        return $m[1];
    }

    public function escribe(string $metodo, string $recurso, ?int $id, ?int $parte, array $datos,
        ?string $clave, ?string $ifMatch, ?string $correlacion, Closure $sesion): array
    {
        $accion = self::accion($metodo,$recurso);
        $autoriza = function () use ($sesion,$accion,$recurso,$metodo,$datos): void {
            $sesion();
            $acl = new _permiso_accion_api($this->link);
            foreach ($this->permisos($accion,$recurso,$metodo,$datos) as $requerida) {
                if (!$acl->permite($this->grupo,'fc_factura',$requerida)) {
                    throw new _cliente_error_api('Sin permiso para esta operación del borrador.',403,'SIN_PERMISO');
                }
            }
        };
        $autoriza();
        $digest = self::clave($clave);
        $version = self::versionSolicitada($id,$ifMatch);
        if ($metodo === 'DELETE' && $recurso === '') {
            throw new _cliente_error_api('El descarte de borradores requiere conservar la reserva del folio.',409,
                'DESCARTE_NO_DISPONIBLE');
        }
        if ($correlacion !== null && !preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/D',$correlacion)) {
            throw new _cliente_error_api('El encabezado X-Correlation-ID no es válido.',400,'CORRELACION_INVALIDA');
        }
        ksort($datos);
        $huella = hash('sha256',json_encode([$accion,$id,$parte,$datos,$version],JSON_THROW_ON_ERROR));
        $procesa = fn (): array => $this->transaccion($autoriza,$id,$accion,$digest,$huella,$correlacion,
            fn (int $evento): array => $this->aplica($evento,$metodo,$recurso,$id,$parte,$datos,$version));
        if ($id !== null) {
            return (new _emision_cerrojo_api($this->link))->ejecutar($id,$procesa);
        }
        return $procesa();
    }

    private function transaccion(Closure $autoriza, ?int $id, string $accion, string $digest, string $huella,
        ?string $correlacion, Closure $aplica): array
    {
        $this->link->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->link->beginTransaction();
        try {
            $evento = $this->reserva($id,$accion,$digest,$huella,$correlacion);
            $autoriza();
            $resultado = $evento['http_estado'] === null
                ? $aplica((int)$evento['id'])
                : $this->repite($evento,$huella);
            $this->link->commit();
            return $resultado;
        } catch (Throwable $error) {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
            if ($error instanceof PDOException) {
                throw match ((int)($error->errorInfo[1] ?? 0)) {
                    1205, 1213 => new _cliente_error_api('La factura se está modificando.',409,'DOCUMENTO_EN_PROCESO'),
                    1146 => new _cliente_error_api('La protección de escrituras no está instalada.',503,'EMISION_NO_DISPONIBLE'),
                    default => $error,
                };
            }
            throw $error;
        }
    }

    private function permisos(string $accion, string $recurso, string $metodo, array $datos): array
    {
        $permisos = ['lista',$accion];
        if ($recurso === 'relaciones' && $metodo === 'POST') {
            $permisos[] = 'fc_factura_relacionada_alta_bd';
        }
        if ($recurso === 'partidas' && array_key_exists('valor_unitario',$datos)) {
            $permisos[] = 'precio_manual_api';
        }
        if ($recurso === 'partidas' && array_intersect(['descuento','descuento_porcentaje'],array_keys($datos))) {
            $permisos[] = 'descuento_partida_api';
        }
        return $permisos;
    }

    private function reserva(?int $id, string $accion, string $digest, string $huella, ?string $correlacion): array
    {
        $this->sql('INSERT INTO fc_emision_operacion_api (usuario_id,grupo_id,factura_id,operacion,clave,huella,correlacion,fecha_alta)
            VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',
            [$this->usuario,$this->grupo,$id,$accion,$digest,$huella,$correlacion]);
        $evento = $this->sql('SELECT id,huella,http_estado,respuesta FROM fc_emision_operacion_api WHERE id=? FOR UPDATE',
            [(int)$this->link->lastInsertId()])->fetch(PDO::FETCH_ASSOC);
        if (!$evento) {
            throw new RuntimeException('No se pudo reservar la operación.');
        }
        return $evento;
    }

    private function repite(array $evento, string $huella): array
    {
        if (!hash_equals($evento['huella'],$huella)) {
            throw new _cliente_error_api('La clave pertenece a otra solicitud.',409,'IDEMPOTENCIA_CONFLICTO');
        }
        return [(int)$evento['http_estado'],json_decode($evento['respuesta'],true,16,JSON_THROW_ON_ERROR)];
    }

    private function aplica(int $evento, string $metodo, string $recurso, ?int $id, ?int $parte, array $datos,
        ?string $version): array
    {
        if ($id !== null) {
            $this->bloqueaBorrador($id,$version);
        }
        $ajuste = [];
        if ($recurso === 'partidas') {
            $partidas = new _emision_partidas_api($this->link,$this->grupo,$this->usuario);
            $preparada = $partidas->prepara($this->filaBorrador($id),$metodo,$parte,$datos);
            [$http,$respuesta] = $this->documentos->partidas($id,$metodo,$parte,$preparada['datos'],true);
            $ajuste = $preparada['auditoria'];
        } elseif ($recurso === 'relaciones') {
            [$http,$respuesta] = $this->documentos->relaciones($id,$metodo,$parte,$datos);
        } else {
            $datos = $this->datosEncabezado($metodo,$id,$version,$datos);
            [$http,$respuesta] = $this->documentos->documento($metodo,$id,$datos);
        }
        if (!$this->link->inTransaction() || ($respuesta['exito'] ?? false) !== true) {
            throw new RuntimeException('No se confirmó la operación del borrador.');
        }
        $id ??= (int)$respuesta['id'];
        $nueva = $this->resumen->version($id);
        $respuesta += ['factura_id'=>$id,'version'=>$nueva,'operacion_id'=>'BOR-' . $evento];
        $respuesta['totales'] = (new _emision_partidas_api($this->link,$this->grupo,$this->usuario))
            ->resumen($id,['limite'=>1])['totales'];
        $this->sql('UPDATE fc_emision_operacion_api SET factura_id=?, version_anterior=?, version_nueva=?,
            ajuste=?, respuesta=?, http_estado=? WHERE id=?', [$id,$version,$nueva,
            json_encode($ajuste,JSON_THROW_ON_ERROR),json_encode($respuesta,JSON_THROW_ON_ERROR),$http,$evento]);
        return [$http,$respuesta];
    }

    private function datosEncabezado(string $metodo, ?int $id, ?string $version, array $datos): array
    {
        if ($id !== null) {
            $protegidos = array_intersect(['fc_csd_id','com_sucursal_id','serie','folio'],array_keys($datos));
            if ($protegidos !== []) {
                throw new _cliente_error_api('El cambio requiere revisar serie, folio y destinatarios.',
                    409,'ENCABEZADO_REQUIERE_REVISION',['campos'=>array_values($protegidos)]);
            }
        }
        $solicitud = ['operacion'=>$id === null ? 'alta' : 'modificacion','datos'=>$datos];
        if ($id !== null) {
            $solicitud += ['id'=>$id,'version'=>$version];
        }
        $validado = (new _emision_encabezado_api($this->link,$this->grupo,$this->usuario))->validar($solicitud);
        if (!$validado['listo_para_guardar']) {
            throw new _cliente_error_api('Revisa los datos del encabezado.',422,'ENCABEZADO_INVALIDO',[
                'faltantes'=>$validado['faltantes'],'errores'=>$validado['errores'],
            ]);
        }
        $normalizados = (array)$validado['datos'];
        if ($id !== null) {
            $normalizados = array_intersect_key($normalizados,$datos);
        }
        if ($id === null) {
            $normalizados += array_intersect_key((array)$validado['valores_predeterminados'],['fecha'=>true,'exportacion'=>true]);
        }
        unset($normalizados['com_cliente_id'],$normalizados['serie']);
        return $normalizados;
    }

    private function bloqueaBorrador(int $id, string $version): void
    {
        $fila = $this->filaBorrador($id);
        if (!hash_equals($this->resumen->version($id),$version)) {
            throw new _cliente_error_api('La factura cambió. Consulta la versión vigente.',412,'VERSION_DESACTUALIZADA');
        }
        if ($fila['status'] !== 'activo' || $fila['etapa'] !== 'ALTA'
            || !in_array(trim((string)$fila['folio_fiscal']),['','SIN UUID'],true)) {
            throw new _cliente_error_api('La factura debe seguir en borrador.',409,'BORRADOR_NO_EDITABLE');
        }
        if ($this->sql("SELECT 1 FROM fc_timbrado_intento WHERE factura_id=? AND estado<>'rechazado'
            AND NOT (estado='preparando' AND codigo='FALLO_PREVIO') LIMIT 1 FOR UPDATE",
            [$id])->fetchColumn()) {
            throw new _cliente_error_api('Consulta el resultado del intento de timbrado.',409,'TIMBRADO_POR_VERIFICAR');
        }
    }

    private function filaBorrador(int $id): array
    {
        $fila = $this->sql("SELECT id,etapa,status,folio_fiscal FROM fc_factura WHERE id=?
            AND COALESCE(es_plantilla,'inactivo')<>'activo' FOR UPDATE", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new _cliente_error_api('Factura no encontrada.',404,'FACTURA_NO_ENCONTRADA');
        }
        return $fila;
    }

    private function sql(string $sql, array $parametros): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute($parametros)) {
            throw new RuntimeException('No se pudo registrar la operación de emisión.');
        }
        return $q;
    }
}

<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use LogicException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/** Catálogo de las operaciones fiscales expuestas a sesiones delegadas. */
final class _telegram_usuarios_api
{
    public const SECCION = 'adm_usuario';
    public const ACCION = 'telegram_delega';

    private const FACTURA_OPERACION = 'fc_emision_operacion_api';
    private const CLIENTE_OPERACION = 'com_cliente_operacion_api';
    private const PRODUCTO_OPERACION = 'com_producto_operacion_api';
    private const TABLAS = [
        self::FACTURA_OPERACION, self::CLIENTE_OPERACION, self::PRODUCTO_OPERACION,
        'fc_cancelacion_api', 'fc_timbrado_intento', 'com_precio_producto_vigencia',
    ];

    /** Cada requisito de una regla es una acción o un conjunto de acciones alternativas. */
    private const CATALOGO = [
        'facturas' => ['fc_factura', [
            'consultar' => [['lista']],
            'descargar_pdf' => [['lista','genera_pdf']],
            'descargar_xml' => [['lista','descarga_xml']],
            'correo' => [['envia_cfdi']],
            'crear_borrador' => [['lista','alta_bd'],[self::FACTURA_OPERACION]],
            'editar_borrador' => [['lista','modifica_bd'],[self::FACTURA_OPERACION]],
            'descartar_borrador' => [['lista','elimina_bd'],[self::FACTURA_OPERACION]],
            'agregar_partida' => [['lista','alta_partida_bd'],[self::FACTURA_OPERACION]],
            'editar_partida' => [['lista','modifica_partida_bd'],[self::FACTURA_OPERACION]],
            'retirar_partida' => [['lista','elimina_partida_api'],[self::FACTURA_OPERACION]],
            'precio_manual' => [['lista','precio_manual_api',['alta_partida_bd','modifica_partida_bd']],[self::FACTURA_OPERACION]],
            'descuento_partida' => [['lista','descuento_partida_api',['alta_partida_bd','modifica_partida_bd']],[self::FACTURA_OPERACION]],
            'recalcular' => [['lista','modifica_partida_bd'],[self::FACTURA_OPERACION]],
            'consultar_relaciones' => [['relaciones']],
            'agregar_relacion' => [['lista','fc_relacion_alta_bd','fc_factura_relacionada_alta_bd'],[self::FACTURA_OPERACION]],
            'retirar_relacion' => [['lista','elimina_relacion_api'],[self::FACTURA_OPERACION]],
            'duplicar' => [['lista','alta_bd','alta_partida_bd'],[self::FACTURA_OPERACION]],
            'timbrar' => [['lista','timbra_xml'],[self::FACTURA_OPERACION,'fc_timbrado_intento']],
            'consultar_timbrado' => [['lista'],['fc_timbrado_intento']],
            'cancelar' => [['lista','cancela_bd'],[self::FACTURA_OPERACION,'fc_cancelacion_api']],
            'consultar_cancelacion' => [['lista','verifica_cancelacion'],['fc_cancelacion_api']],
            'historial' => [['lista','historial_emision_api'],[self::FACTURA_OPERACION]],
        ]],
        'clientes' => ['com_cliente', [
            'consultar' => [['lista']],
            'alta' => [['alta_bd'],[self::CLIENTE_OPERACION]],
            'modificar' => [['modifica_bd'],[self::CLIENTE_OPERACION]],
            'baja' => [[['desactiva_bd','status']],[self::CLIENTE_OPERACION]],
            'reactivar' => [[['activa_bd','status']],[self::CLIENTE_OPERACION]],
            'eliminar' => [['elimina_bd'],[self::CLIENTE_OPERACION]],
            'leer_cif' => [['alta_bd']],
            'consultar_correos' => [[['correo','com_email_cte.lista']]],
            'agregar_correo' => [[['correo','com_email_cte.lista'],
                ['com_email_cte.alta_bd',['correo','guarda_correo_bd']]],[self::CLIENTE_OPERACION]],
            'modificar_correo' => [[['correo','com_email_cte.lista'],
                ['com_email_cte.modifica_bd',['correo','guarda_correo_bd']]],[self::CLIENTE_OPERACION]],
            'eliminar_correo' => [[['correo','com_email_cte.lista'],
                ['elimina_correo_api','com_email_cte.elimina_bd']],[self::CLIENTE_OPERACION]],
        ]],
        'productos' => ['com_producto', [
            'consultar' => [['lista']],
            'alta' => [['alta_bd'],[self::PRODUCTO_OPERACION]],
            'modificar' => [['modifica_bd'],[self::PRODUCTO_OPERACION]],
            'baja' => [[['estado_producto_api','status']],[self::PRODUCTO_OPERACION]],
            'reactivar' => [[['estado_producto_api','status']],[self::PRODUCTO_OPERACION]],
            'eliminar' => [['elimina_bd'],[self::PRODUCTO_OPERACION]],
            'consultar_precios' => [['lista','aplicar_precio']],
            'administrar_precios' => [['lista','aplicar_precio','aplicar_precio_bd'],[self::PRODUCTO_OPERACION]],
            'programar_precios' => [['lista','aplicar_precio','aplicar_precio_bd'],
                [self::PRODUCTO_OPERACION,'com_precio_producto_vigencia']],
            'desactivar_precio' => [['lista','aplicar_precio','desactivar_precio_bd'],[self::PRODUCTO_OPERACION]],
            'consultar_impuestos' => [['lista']],
            'administrar_impuestos' => [['modifica_bd'],[self::PRODUCTO_OPERACION]],
            'historial' => [['lista','historial_producto_api'],[self::PRODUCTO_OPERACION]],
        ]],
    ];

    public function __construct(
        private readonly PDO $db,
        private readonly int $integrador,
        private readonly string $interfaz
    ) {
        if (!in_array($interfaz,['ivitec','k3'],true)) {
            throw new LogicException('La integración requiere una interfaz registrada.');
        }
    }

    public function autoriza(bool $bloquea = false): void
    {
        $this->exige_transaccion($bloquea);
        $grupo = $this->sql("SELECT u.adm_grupo_id FROM adm_usuario u
            JOIN adm_grupo g ON g.id=u.adm_grupo_id AND g.status='activo'
            WHERE u.id=? AND u.status='activo'" . self::bloqueo($bloquea), [$this->integrador])->fetchColumn();
        $acl = new _permiso_accion_api($this->db);
        $permitido = $grupo && ($bloquea
            ? isset($acl->efectivos((int)$grupo,true)[self::SECCION][self::ACCION])
            : $acl->permite((int)$grupo,self::SECCION,self::ACCION));
        if (!$permitido) {
            throw new _cliente_error_api('La cuenta no puede delegar usuarios.',403,'SIN_PERMISO');
        }
    }

    public function buscar(array $query): array
    {
        $this->autoriza();
        if (array_diff(array_keys($query),['q','pagina','limite']) !== []) {
            throw new _cliente_error_api('La búsqueda contiene filtros no admitidos.',400,'FILTRO_INVALIDO');
        }
        $pagina = self::entero($query['pagina'] ?? '1',1,10000);
        $limite = self::entero($query['limite'] ?? '5',1,5);
        [$filtro,$args] = self::busqueda($query['q'] ?? '');
        $tope = $limite + 1;
        $desde = ($pagina - 1) * $limite;
        $filas = $this->sql(self::visibles() . $filtro . " ORDER BY u.descripcion,u.id LIMIT $tope OFFSET $desde",
            [$this->integrador,...$args])->fetchAll(PDO::FETCH_ASSOC);
        $usuarios = array_map(static fn (array $fila): array => self::usuario($fila) + ['grupo'=>self::grupo($fila)],
            array_slice($filas,0,$limite));
        return ['exito'=>true,'interfaz'=>$this->interfaz,'registros'=>$usuarios,'pagina'=>$pagina,'limite'=>$limite,
            'pagina_siguiente'=>count($filas)>$limite && $pagina<10000 ? $pagina+1 : null];
    }

    public function permisos(int $usuario, bool $bloquea = false): array
    {
        $this->autoriza($bloquea);
        $fila = $this->sql(self::visibles() . ' AND u.id=? LIMIT 1' . self::bloqueo($bloquea),
            [$this->integrador,$usuario])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new _cliente_error_api('Usuario no encontrado.',404,'USUARIO_NO_ENCONTRADO');
        }
        $grupo = self::grupo($fila);
        $cuenta = self::usuario($fila);
        $permisos = $this->permisos_efectivos((int)$grupo['id'],$bloquea);
        $revision = hash('sha256',json_encode([$this->interfaz,$cuenta,$grupo,$permisos],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return ['exito'=>true,'interfaz'=>$this->interfaz,'usuario'=>$cuenta,'grupo'=>$grupo,
            'revision_permisos'=>$revision,'permisos'=>$permisos];
    }

    public static function catalogo(): array
    {
        return self::CATALOGO;
    }

    private function permisos_efectivos(int $grupo, bool $bloquea): array
    {
        $efectivos = (new _permiso_accion_api($this->db))->efectivos($grupo,$bloquea);
        if (isset($efectivos[self::SECCION][self::ACCION])) {
            throw new _cliente_error_api('Usuario no encontrado.',404,'USUARIO_NO_ENCONTRADO');
        }
        $tablas = $this->tablas_instaladas();
        $resultado = [];
        foreach (self::CATALOGO as $recurso => [$seccion,$reglas]) {
            $acciones = $efectivos[$seccion] ?? [];
            if ($recurso === 'clientes') {
                foreach ($efectivos['com_email_cte'] ?? [] as $accion => $vigente) {
                    $acciones['com_email_cte.' . $accion] = $vigente;
                }
            }
            foreach ($reglas as $codigo => $regla) {
                if (array_diff($regla[1] ?? [],$tablas) === [] && self::cumple_todos($regla[0],$acciones)) {
                    $resultado[] = "$recurso.$codigo";
                }
            }
        }
        return $resultado;
    }

    private static function cumple_todos(array $requisitos, array $acciones): bool
    {
        foreach ($requisitos as $alternativas) {
            $cumple = false;
            foreach ((array)$alternativas as $alternativa) {
                if (array_diff((array)$alternativa,array_keys($acciones)) === []) {
                    $cumple = true;
                    break;
                }
            }
            if (!$cumple) {
                return false;
            }
        }
        return true;
    }

    private function tablas_instaladas(): array
    {
        $marcadores = implode(',',array_fill(0,count(self::TABLAS),'?'));
        return $this->sql("SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($marcadores) AND ENGINE='InnoDB'",self::TABLAS)
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function visibles(): string
    {
        // El filtro anterior a la paginación excluye integradores y cuentas cuyo alcance fiscal no se puede acreditar.
        return "SELECT u.id,u.descripcion AS usuario_nombre,g.id AS grupo_id,g.descripcion AS grupo_nombre
            FROM fc_telegram_alcance a JOIN adm_usuario u ON u.id=a.usuario_id AND u.status='activo'
            JOIN adm_grupo g ON g.id=u.adm_grupo_id AND g.status='activo'
            WHERE a.integrador_id=? AND a.activo=1 AND g.root='inactivo' AND g.solo_mi_info='inactivo'
            AND NOT EXISTS (SELECT 1 FROM adm_accion_grupo ag
                JOIN adm_accion ac ON ac.id=ag.adm_accion_id AND ac.status='activo'
                JOIN adm_seccion s ON s.id=ac.adm_seccion_id AND s.status='activo'
                WHERE ag.adm_grupo_id=g.id AND ag.status='activo'
                  AND s.descripcion='adm_usuario' AND ac.descripcion='telegram_delega')";
    }

    private static function usuario(array $fila): array
    {
        $id = (string)$fila['id'];
        $nombre = trim((string)$fila['usuario_nombre']);
        return ['id'=>$id,'nombre'=>$nombre !== '' ? $nombre : 'Usuario #' . $id,'activo'=>true];
    }

    private static function grupo(array $fila): array
    {
        return ['id'=>(string)$fila['grupo_id'],'nombre'=>(string)$fila['grupo_nombre']];
    }

    private static function busqueda(mixed $q): array
    {
        if (!is_string($q) || strlen($q)>256 || !mb_check_encoding($q,'UTF-8') || preg_match('/[\x00-\x1f\x7f]/',$q)) {
            throw new _cliente_error_api('El texto de búsqueda no es válido.',400,'FILTRO_INVALIDO');
        }
        $q = trim($q);
        if ($q === '') {
            return ['',[]];
        }
        if (ctype_digit($q)) {
            return [' AND u.id=?',[self::entero(ltrim($q,'0'),1,PHP_INT_MAX)]];
        }
        return [" AND u.descripcion LIKE ? ESCAPE '!'",['%' . strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']) . '%']];
    }

    private static function entero(mixed $valor, int $min, int $max): int
    {
        $valido = (is_int($valor) || is_string($valor)) ? filter_var($valor,FILTER_VALIDATE_INT,[
            'options'=>['min_range'=>$min,'max_range'=>$max],
        ]) : false;
        if ($valido === false) {
            throw new _cliente_error_api('El identificador o la paginación no son válidos.',400,'FILTRO_INVALIDO');
        }
        return $valido;
    }

    private function exige_transaccion(bool $bloquea): void
    {
        if ($bloquea && !$this->db->inTransaction()) {
            throw new LogicException('La revisión bloqueante requiere una transacción.');
        }
    }

    private static function bloqueo(bool $bloquea): string
    {
        return $bloquea ? ' LOCK IN SHARE MODE' : '';
    }

    private function sql(string $sql, array $datos): PDOStatement
    {
        try {
            $q = $this->db->prepare($sql);
            if (!$q || !$q->execute($datos)) {
                throw new RuntimeException('No se pudo verificar la cuenta delegable.');
            }
            return $q;
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1146) {
                throw new _cliente_error_api('La delegación todavía no está instalada.',503,'DELEGACION_NO_DISPONIBLE');
            }
            throw $error;
        }
    }
}

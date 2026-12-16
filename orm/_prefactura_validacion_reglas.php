<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use InvalidArgumentException;

/** Configuración pura, versionable y sin acceso a permisos o datos fiscales. */
final class _prefactura_validacion_reglas
{
    public const EVENTOS_AVISO = ['asignacion','reasignacion','devolucion'];
    private const CARGA_POR_TIPO = ['prefactura' => 'carga_prefactura', 'factura' => 'carga_factura'];
    private const MODOS_CARGA = ['revision', 'solicitante', 'ambos'];

    public static function texto(mixed $v, int $max, bool $obligatorio = true): string
    {
        if (!is_string($v) || !mb_check_encoding($v,'UTF-8') || mb_strlen($v,'UTF-8')>$max
            || preg_match('/[\p{Cc}\p{Cf}]/u',$v) || ($obligatorio && trim($v)==='')) throw new InvalidArgumentException('Revisa el texto de la configuración.',422);
        return trim($v);
    }
    public static function codigo(mixed $v): string
    {
        $v=strtoupper(self::texto($v,32));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/D',$v)) throw new InvalidArgumentException('Usa una clave de letras, números, guiones o guión bajo.',422);
        return $v;
    }
    public static function booleano(mixed $v): bool
    {
        if (!in_array($v,[true,false,0,1,'0','1'],true)) throw new InvalidArgumentException('Selecciona una opción válida.',422);
        return (bool)$v;
    }
    public static function entero(mixed $v, int $min=1, int $max=PHP_INT_MAX): int
    {
        if ((!is_int($v)&&!is_string($v)) || filter_var($v,FILTER_VALIDATE_INT)===false || (int)$v<$min || (int)$v>$max) throw new InvalidArgumentException('El identificador o revisión no es válido.',422);
        return (int)$v;
    }
    public static function configurar(array $d): array
    {
        $modo=$d['modo']??'';
        if (!in_array($modo,['informativa','bloquear_timbrado','bloquear_creacion'],true)) throw new InvalidArgumentException('Selecciona el alcance de la validación.',422);
        $min=($d['importe_min']??'')===''?null:($d['importe_min']??null);$max=($d['importe_max']??'')===''?null:($d['importe_max']??null);
        if ($min!==null) $min=_prefactura::decimal(_prefactura::micro($min));
        if ($max!==null) $max=_prefactura::decimal(_prefactura::micro($max));
        if ($min!==null&&$max!==null&&_prefactura::micro($min)>_prefactura::micro($max)) throw new InvalidArgumentException('El importe mínimo no puede superar al máximo.',422);
        $filas=$d['etapas']??[];
        if (!is_array($filas)||!array_is_list($filas)||count($filas)<1||count($filas)>30) throw new InvalidArgumentException('Define entre una y treinta etapas.',422);
        $etapas=[];
        foreach ($filas as $f) {
            if (!is_array($f)) throw new InvalidArgumentException('Revisa las etapas.',422);
            $codigo=self::codigo($f['codigo']??'');if(isset($etapas[$codigo]))throw new InvalidArgumentException('Las claves de etapa no deben repetirse.',422);
            $deps=$f['dependencias']??[];$users=$f['responsables']??[];
            if(!is_array($deps)||!array_is_list($deps)||!is_array($users)||!array_is_list($users)||count($users)>100)throw new InvalidArgumentException('Revisa las dependencias y responsables.',422);
            $regla=$f['regla']??'uno';if(!in_array($regla,['uno','todos'],true))throw new InvalidArgumentException('La regla debe ser uno o todos.',422);
            $etapas[$codigo]=['codigo'=>$codigo,'nombre'=>self::texto($f['nombre']??'',120),'dependencias'=>array_values(array_unique(array_map(self::codigo(...),$deps))),
                'responsables'=>array_values(array_unique(array_map(static fn($id):int=>self::entero($id),$users))),'regla'=>$regla,'obligatoria'=>self::booleano($f['obligatoria']??true),'evidencia'=>self::evidencia($f['evidencia']??[])];
        }
        $color=[];$visitar=function(string $c)use(&$visitar,&$color,$etapas):void{
            if(($color[$c]??0)===1)throw new InvalidArgumentException('Las dependencias contienen un ciclo.',422);
            if(($color[$c]??0)===2)return;$color[$c]=1;
            foreach($etapas[$c]['dependencias']as$dep){if(!isset($etapas[$dep]))throw new InvalidArgumentException('Una dependencia no existe.',422);$visitar($dep);}$color[$c]=2;
        };
        foreach(array_keys($etapas)as$c)$visitar((string)$c);
        if(!array_filter($etapas,static fn($e)=>$e['obligatoria']))throw new InvalidArgumentException('Debe existir al menos una etapa obligatoria.',422);
        $config = ['nombre'=>self::texto($d['nombre']??'',150),'empresa_id'=>($d['empresa_id']??'')===''?null:(isset($d['empresa_id'])?self::entero($d['empresa_id']):null),
            'importe_min'=>$min,'importe_max'=>$max,'modo'=>$modo,'permitir_autovalidacion'=>self::booleano($d['permitir_autovalidacion']??false),
            'avisos'=>self::avisos($d['avisos']??[]),'etapas'=>array_values($etapas)];
        if (self::booleano($d['validar_correccion_fiscal'] ?? false)) {
            if (!array_filter($etapas, self::etapa_con_evidencia_obligatoria(...))) {
                throw new InvalidArgumentException('La revisión de correcciones fiscales requiere una etapa obligatoria con documentos o evidencias requeridos.', 422);
            }
            $config['validar_correccion_fiscal'] = true;
        }
        self::validar_maximo_envio($config);
        return $config;
    }

    private static function validar_maximo_envio(array $config): void
    {
        foreach (array_keys(self::CARGA_POR_TIPO) as $tipo) {
            $minimo = 0;
            foreach (self::etapas_carga($config, $tipo) as $etapa) {
                if (self::carga_evidencia($etapa, $tipo) !== 'solicitante') {
                    continue;
                }
                $evidencia = $etapa['evidencia'];
                $minimo += isset($evidencia['documentos'])
                    ? count(array_filter(array_column($evidencia['documentos'], 'obligatorio')))
                    : $evidencia['minimo'];
            }
            if ($minimo > 20) {
                throw new InvalidArgumentException('El envío de '.$tipo.' admite hasta veinte archivos. Reduce los adjuntos obligatorios al enviar.', 422);
            }
        }
    }

    private static function etapa_con_evidencia_obligatoria(array $etapa): bool
    {
        if (!$etapa['obligatoria']) {
            return false;
        }
        $evidencia = $etapa['evidencia'];
        if (!isset($evidencia['documentos'])) {
            return $evidencia['minimo'] > 0;
        }
        return in_array(true, array_column($evidencia['documentos'], 'obligatorio'), true);
    }

    private static function avisos(mixed $config): array
    {
        if (!is_array($config) || array_diff(array_keys($config),self::EVENTOS_AVISO)) {
            throw new InvalidArgumentException('Revisa la configuración de avisos.',422);
        }
        $avisos=array_fill_keys(self::EVENTOS_AVISO,false);
        foreach ($config as $evento=>$habilitado) {
            $avisos[$evento]=self::booleano($habilitado);
        }
        return $avisos;
    }
    public static function evidencia(mixed $config): array
    {
        if (!is_array($config) || array_diff(array_keys($config), ['minimo','instrucciones','documentos', ...array_values(self::CARGA_POR_TIPO)])) {
            throw new InvalidArgumentException('Revisa la configuración de evidencias.', 422);
        }
        $instrucciones=$config['instrucciones']??'';
        if(!is_string($instrucciones)||!mb_check_encoding($instrucciones,'UTF-8'))throw new InvalidArgumentException('Revisa las instrucciones de evidencia.',422);
        $instrucciones=str_replace(["\r\n","\r"],"\n",$instrucciones);
        if(mb_strlen($instrucciones,'UTF-8')>500||preg_match('/[\p{Cc}\p{Cf}]/u',str_replace(["\n","\t"],'',$instrucciones)))throw new InvalidArgumentException('Usa hasta 500 caracteres sin controles en las instrucciones.',422);
        $regla = ['minimo' => self::entero($config['minimo'] ?? 0, 0, 20), 'instrucciones' => trim($instrucciones)];
        if (array_key_exists('documentos', $config)) {
            $documentos = self::documentos_evidencia($config['documentos']);
            if ($documentos !== []) {
                $regla['documentos'] = $documentos;
            }
        }
        foreach (self::CARGA_POR_TIPO as $campo) {
            if (array_key_exists($campo, $config)) {
                if (!in_array($config[$campo], self::MODOS_CARGA, true)) {
                    throw new InvalidArgumentException('Selecciona quién puede cargar evidencias al enviar el documento.', 422);
                }
                $regla[$campo] = $config[$campo];
            }
        }
        return $regla;
    }

    public static function carga_evidencia(array $etapa, string $tipo): string
    {
        $campo = self::CARGA_POR_TIPO[$tipo] ?? null;
        return $campo === null ? 'revision' : ($etapa['evidencia'][$campo] ?? 'revision');
    }

    public static function etapas_carga(array $config, string $tipo): array
    {
        return array_values(array_filter($config['etapas'],
            static fn(array $etapa): bool => self::carga_evidencia($etapa, $tipo) !== 'revision'));
    }

    private static function documentos_evidencia(mixed $filas): array
    {
        if (!is_array($filas) || !array_is_list($filas) || count($filas) > 20) {
            throw new InvalidArgumentException('Define hasta veinte tipos de documentos por etapa.', 422);
        }
        $documentos = [];
        foreach ($filas as $fila) {
            if (!is_array($fila) || array_diff(array_keys($fila), ['codigo', 'nombre', 'obligatorio'])) {
                throw new InvalidArgumentException('Revisa los tipos de documentos de la etapa.', 422);
            }
            $codigo = self::codigo($fila['codigo'] ?? '');
            if (isset($documentos[$codigo])) {
                throw new InvalidArgumentException('Las claves de documentos no deben repetirse en la misma etapa.', 422);
            }
            $documentos[$codigo] = [
                'codigo' => $codigo,
                'nombre' => self::texto($fila['nombre'] ?? '', 120),
                'obligatorio' => self::booleano($fila['obligatorio'] ?? null),
            ];
        }
        return array_values($documentos);
    }
    public static function aplica(array $config, int $empresaId, string $total): bool
    {
        $n=_prefactura::micro($total);
        return ($config['empresa_id']===null||(int)$config['empresa_id']===$empresaId)
            &&($config['importe_min']===null||$n>=_prefactura::micro($config['importe_min']))
            &&($config['importe_max']===null||$n<=_prefactura::micro($config['importe_max']));
    }

    /** Proyecta la asignación vigente sin modificar la versión del proceso capturada al enviar. */
    public static function configuracion_asignada(array $snapshot): array
    {
        $config=$snapshot['proceso']['config'];
        foreach ($config['etapas'] as &$etapa) {
            $codigo=$etapa['codigo'];
            $etapa['responsables']=$snapshot['responsables_reasignados'][$codigo]??$etapa['responsables'];
        }
        unset($etapa);
        return $config;
    }

    public static function asignado(array $snapshot,int $usuario): bool
    {
        foreach (self::configuracion_asignada($snapshot)['etapas'] as $etapa) {
            if (in_array($usuario,$etapa['responsables'],true)) {
                return true;
            }
        }
        return false;
    }

    /** Incluye las etapas informativas cuando una aprobación obligatoria depende de ellas. */
    public static function etapas_requeridas(array $config): array
    {
        $porCodigo=array_column($config['etapas'],null,'codigo');
        $pendientes=array_keys(array_filter($porCodigo,static fn(array $etapa):bool=>$etapa['obligatoria']));
        $requeridas=[];
        while ($pendientes!==[]) {
            $codigo=array_pop($pendientes);
            if (!isset($requeridas[$codigo])) {
                $requeridas[$codigo]=true;
                array_push($pendientes,...$porCodigo[$codigo]['dependencias']);
            }
        }
        return $requeridas;
    }

    public static function etapas(array $config,array $decisiones): array
    {
        $out=[];
        foreach($config['etapas']as$e){$d=array_values(array_filter($decisiones,static fn($d)=>$d['etapa']===$e['codigo']));$si=array_unique(array_column(array_filter($d,static fn($d)=>$d['decision']==='aprobar'),'usuario_id'));
            $e['estado']=array_filter($d,static fn($d)=>$d['decision']==='devolver')?'devuelta':((count($si)>0&&($e['regla']==='uno'||count(array_intersect($e['responsables'],$si))===count($e['responsables'])))?'aprobada':'pendiente');$e['decisiones']=$d;$out[$e['codigo']]=$e;}
        foreach($out as&$e)if($e['estado']==='pendiente')foreach($e['dependencias']as$dep)if($out[$dep]['estado']!=='aprobada')$e['estado']='bloqueada';unset($e);
        return array_values($out);
    }
}

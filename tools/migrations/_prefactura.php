<?php
declare(strict_types=1);

/** Instalación optativa por interfaz. No modifica tablas ni permisos de factura. */
final class PrefacturaMigracion
{
    public const VERSION = 'prefactura-v1';
    public const ACCIONES = ['lista','alta','alta_bd','modifica','modifica_bd','consulta','genera_pdf',
        'crear_factura','vincular_factura','anular'];
    private const TABLAS_ACL = ['adm_grupo','adm_menu','adm_seccion','adm_seccion_pertenece','adm_accion','adm_accion_grupo'];

    public static function preparar(PDO $pdo, array $grupos = [], bool $aplicar = false, ?callable $guardar = null): array
    {
        if ($pdo->inTransaction() || ($aplicar && $guardar === null)) {
            throw new RuntimeException('Se requiere una conexión libre y un diario privado antes de aplicar.');
        }
        $grupos = self::grupos($grupos);
        self::motores($pdo, self::TABLAS_ACL);
        $base = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($base === '') throw new RuntimeException('Selecciona la base de la interfaz.');
        $lock = 'prefactura_instalar_'.substr(hash('sha256', $base), 0, 40);
        $q = $pdo->prepare('SELECT GET_LOCK(?,0)'); $q->execute([$lock]);
        if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Otra instalación de prefactura está en curso.');
        try {
            $origen = self::uno($pdo, "SELECT * FROM adm_seccion WHERE descripcion='fc_factura' AND status='activo'");
            self::uno($pdo, "SELECT * FROM adm_menu WHERE id=? AND status='activo'", [$origen['adm_menu_id']]);
            $pertenencia = self::uno($pdo, "SELECT * FROM adm_seccion_pertenece WHERE adm_seccion_id=? AND status='activo'", [$origen['id']]);
            $plantilla = self::uno($pdo, "SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='lista' AND status='activo' AND seguridad='activo'", [$origen['id']]);
            foreach ($grupos as $grupo) self::uno($pdo, "SELECT * FROM adm_grupo WHERE id=? AND status='activo'", [$grupo]);
            $existentes = self::filas($pdo, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('fc_prefactura','fc_prefactura_factura')");
            if ($existentes !== []) self::validarEsquema($pdo);
            else self::validarPadres($pdo);
            $plan = ['version'=>self::VERSION,'base'=>$base,'estado'=>$aplicar?'APLICADO':'PLAN_SOLO_LECTURA',
                'crear_tablas'=>$existentes===[],'grupos_solicitados'=>$grupos,'filas_nuevas'=>[],
                'sql_sha256'=>hash_file('sha256', __DIR__.'/sql/fc_prefactura.sql'),
                'facturas_modificadas'=>0,'llamadas_pac'=>0];
            // Toda compatibilidad del catálogo se revisa antes del DDL (MySQL hace commit implícito).
            self::catalogo($pdo,$origen,$pertenencia,$plantilla,$grupos,false,$plan);
            if (!$aplicar) return $plan;
            if ($existentes === []) $pdo->exec(file_get_contents(__DIR__.'/sql/fc_prefactura.sql'));
            self::validarEsquema($pdo);
            $plan['filas_nuevas'] = [];
            $pdo->beginTransaction();
            try {
                self::catalogo($pdo,$origen,$pertenencia,$plantilla,$grupos,true,$plan);
                $guardar($plan);
                $pdo->commit();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
            return $plan;
        } finally {
            $q = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lock]);
            if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('No se confirmó el cierre de la instalación. Revisa el diario.');
        }
    }

    private static function catalogo(PDO $pdo,array $origen,array $pertenencia,array $plantilla,array $grupos,bool $aplicar,array &$plan): void
    {
        $s = self::opcional($pdo,"SELECT * FROM adm_seccion WHERE descripcion='fc_prefactura'");
        if ($s !== null && ($s['status']!=='activo' || (int)$s['adm_menu_id']!==(int)$origen['adm_menu_id']
            || (int)$s['adm_namespace_id']!==(int)$origen['adm_namespace_id'])) {
            throw new RuntimeException('La sección de prefactura está revocada o configurada de otra manera; no se alterará.');
        }
        $plan['crear_seccion']=$s===null;
        if ($s===null && $aplicar) {
            $s=self::nuevo($pdo,'adm_seccion',self::clonar($origen,[
                'codigo'=>'fc_prefactura','codigo_bis'=>'fc_prefactura','descripcion'=>'fc_prefactura',
                'descripcion_select'=>'Prefacturas','etiqueta_label'=>'Prefacturas','alias'=>'fc_prefactura',
                'icono'=>'bi bi-file-earmark-text','status'=>'activo']),$plan);
        }
        if ($s!==null) {
            $p=self::opcional($pdo,'SELECT * FROM adm_seccion_pertenece WHERE adm_seccion_id=?',[$s['id']]);
            if($p!==null && ($p['status']!=='activo'||(int)$p['adm_sistema_id']!==(int)$pertenencia['adm_sistema_id'])) {
                throw new RuntimeException('La pertenencia de prefactura no es compatible.');
            }
            if($p===null && !$plan['crear_seccion']) throw new RuntimeException('La pertenencia se eliminó; no se reconstruirá automáticamente.');
            if($p===null && $aplicar) self::nuevo($pdo,'adm_seccion_pertenece',self::clonar($pertenencia,[
                'adm_seccion_id'=>$s['id'],'codigo'=>'fc_prefactura.facturacion','codigo_bis'=>'fc_prefactura.facturacion',
                'descripcion'=>'Prefacturas de Facturación','descripcion_select'=>'Prefacturas de Facturación','alias'=>'fc_prefactura']),$plan);
        }
        $etiquetas=['lista'=>'Prefacturas','alta'=>'Nueva prefactura','alta_bd'=>'Guardar prefactura',
            'modifica'=>'Editar prefactura','modifica_bd'=>'Guardar cambios','consulta'=>'Revisar prefactura',
            'genera_pdf'=>'PDF de prefactura','crear_factura'=>'Crear factura','vincular_factura'=>'Vincular factura','anular'=>'Anular prefactura'];
        $plan['acciones_pendientes']=[];$plan['permisos_pendientes']=[];
        foreach(self::ACCIONES as $accion) {
            $a=$s===null?null:self::opcional($pdo,'SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=?',[$s['id'],$accion]);
            if($a!==null && ($a['status']!=='activo'||$a['seguridad']!=='activo'
                || $a['es_view']!==(in_array($accion,['lista','alta','modifica','consulta'],true)?'activo':'inactivo')))  throw new RuntimeException('Hay una acción revocada de prefactura; no se reactiva.');
            if($a===null) {
                if($s!==null && !$plan['crear_seccion']) throw new RuntimeException('Falta una acción de una sección ya instalada; revisa su revocación.');
                $plan['acciones_pendientes'][]=$accion;
                if($aplicar) $a=self::nuevo($pdo,'adm_accion',self::clonar($plantilla,[
                    'adm_seccion_id'=>$s['id'],'descripcion'=>$accion,'codigo'=>'fc_prefactura.'.$accion,
                    'codigo_bis'=>'fc_prefactura.'.$accion,'alias'=>$accion,'etiqueta_label'=>$etiquetas[$accion],
                    'descripcion_select'=>$etiquetas[$accion],'titulo'=>$etiquetas[$accion],
                    'status'=>'activo','seguridad'=>'activo','es_view'=>in_array($accion,['lista','alta','modifica','consulta'],true)?'activo':'inactivo',
                    'visible'=>in_array($accion,['lista','alta'],true)?'activo':'inactivo','inicio'=>'inactivo',
                    'lista'=>'inactivo','es_lista'=>'inactivo','es_modal'=>'inactivo','es_status'=>'inactivo',
                    'icono'=>'bi bi-file-earmark-text','css'=>'info','target'=>'']),$plan);
            }
            foreach($grupos as $grupo) {
                $permiso=$a===null?null:self::opcional($pdo,'SELECT * FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=?',[$a['id'],$grupo]);
                if($permiso!==null && $permiso['status']!=='activo') throw new RuntimeException('Hay un permiso revocado; no se reactiva.');
                if($permiso!==null)continue;
                $plan['permisos_pendientes'][]=['accion'=>$accion,'grupo'=>$grupo];
                if($aplicar)self::nuevo($pdo,'adm_accion_grupo',[
                    'adm_accion_id'=>$a['id'],'adm_grupo_id'=>$grupo,'codigo'=>'prefactura.'.$a['id'].'.'.$grupo,
                    'descripcion'=>$etiquetas[$accion],'status'=>'activo','predeterminado'=>'inactivo',
                    'usuario_alta_id'=>$origen['usuario_alta_id'],'usuario_update_id'=>$origen['usuario_update_id']],$plan);
            }
        }
    }

    /** Deshabilita únicamente el catálogo instalado; conserva siempre prefacturas y sus relaciones. */
    public static function revertir(PDO $pdo,array $diario): array
    {
        if($pdo->inTransaction()||($diario['version']??'')!==self::VERSION||($diario['base']??'')!==$pdo->query('SELECT DATABASE()')->fetchColumn()) {
            throw new RuntimeException('El diario no corresponde a esta base.');
        }
        self::motores($pdo,self::TABLAS_ACL);
        $pdo->beginTransaction();
        try {
            foreach(['adm_accion_grupo','adm_accion','adm_seccion_pertenece','adm_seccion'] as $tabla) {
                foreach($diario['filas_nuevas'][$tabla]??[] as $id=>$fila) {
                    if(self::uno($pdo,'SELECT * FROM '.$tabla.' WHERE id=? FOR UPDATE',[$id])!==$fila) throw new RuntimeException('El catálogo cambió después de instalar; no se revierte automáticamente.');
                    if($tabla==='adm_accion' && self::filas($pdo,'SELECT id FROM adm_accion_grupo WHERE adm_accion_id=?',[$id])!==[]) throw new RuntimeException('Existen permisos posteriores; conserva la acción.');
                    if($tabla==='adm_seccion' && (self::filas($pdo,'SELECT id FROM adm_accion WHERE adm_seccion_id=?',[$id])!==[]||self::filas($pdo,'SELECT id FROM adm_seccion_pertenece WHERE adm_seccion_id=?',[$id])!==[])) throw new RuntimeException('Existen acciones o pertenencias posteriores; conserva la sección.');
                    $q=$pdo->prepare('DELETE FROM '.$tabla.' WHERE id=?');$q->execute([$id]);
                }
            }
            $pdo->commit();return ['estado'=>'CATALOGO_REVERTIDO','prefacturas_conservadas'=>true,'facturas_modificadas'=>0];
        }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public static function validarPadres(PDO $pdo): void
    {
        self::motores($pdo,['fc_factura','fc_csd','com_sucursal','cat_sat_moneda']);
        foreach(['fc_factura','fc_csd','com_sucursal','cat_sat_moneda'] as $tabla) {
            $c=self::uno($pdo,"SELECT COLUMN_TYPE,COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='id'",[$tabla]);
            if(preg_replace('/bigint\(\d+\)/','bigint',strtolower($c['COLUMN_TYPE']))!=='bigint'||$c['COLUMN_KEY']!=='PRI')throw new RuntimeException('Identificador padre incompatible: '.$tabla);
        }
    }

    public static function validarEsquema(PDO $pdo): void
    {
        self::validarPadres($pdo);self::motores($pdo,['fc_prefactura','fc_prefactura_factura']);
        if((int)$pdo->query('SELECT @@foreign_key_checks')->fetchColumn()!==1)throw new RuntimeException('Las claves foráneas deben estar activas.');
        $esperados=[
            'fc_prefactura'=>['id','codigo','estado','revision','fc_csd_id','com_sucursal_id','cat_sat_moneda_id','fecha','subtotal','descuento','traslados','retenciones','total','captura','huella','usuario_alta_id','usuario_update_id','fecha_alta','fecha_update'],
            'fc_prefactura_factura'=>['id','prefactura_id','factura_id','origen','revision_prefactura','huella','usuario_alta_id','fecha_alta']];
        foreach($esperados as $tabla=>$campos) {
            $cols=self::filas($pdo,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$tabla]);
            if(array_column($cols,'COLUMN_NAME')!==$campos)throw new RuntimeException('Columnas de prefactura incompatibles: '.$tabla);
            $tipos = [
                'id'=>'bigint','codigo'=>'varchar(40)','estado'=>'varchar(20)','revision'=>'int',
                'fc_csd_id'=>'bigint','com_sucursal_id'=>'bigint','cat_sat_moneda_id'=>'bigint','fecha'=>'datetime',
                'subtotal'=>'decimal(20,6)','descuento'=>'decimal(20,6)','traslados'=>'decimal(20,6)',
                'retenciones'=>'decimal(20,6)','total'=>'decimal(20,6)','captura'=>'longtext','huella'=>'char(64)',
                'usuario_alta_id'=>'bigint','usuario_update_id'=>'bigint','fecha_alta'=>'timestamp','fecha_update'=>'timestamp',
                'prefactura_id'=>'bigint','factura_id'=>'bigint','origen'=>'varchar(12)','revision_prefactura'=>'int'];
            foreach($cols as $c) {
                $tipo=preg_replace('/\b(bigint|int)\(\d+\)/','$1',strtolower($c['COLUMN_TYPE']));
                if($tipo!==$tipos[$c['COLUMN_NAME']]||$c['IS_NULLABLE']!=='NO')throw new RuntimeException('Tipo o nulabilidad incompatible: '.$tabla.'.'.$c['COLUMN_NAME']);
                if(preg_match('/^(varchar|char|longtext)/',$tipo)&&$c['COLLATION_NAME']!=='utf8mb4_unicode_ci')throw new RuntimeException('Collation de columna incompatible.');
                if($c['COLUMN_NAME']==='id'&&!str_contains($c['EXTRA'],'auto_increment'))throw new RuntimeException('Identificador de prefactura incompatible.');
            }
            $meta=self::uno($pdo,'SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$tabla]);
            if($meta['TABLE_COLLATION']!=='utf8mb4_unicode_ci')throw new RuntimeException('Collation de prefactura incompatible.');
            $indices=[];
            foreach(self::filas($pdo,'SHOW INDEX FROM '.$tabla)as $i)if((int)$i['Non_unique']===0&&$i['Sub_part']===null)$indices[$i['Key_name']][(int)$i['Seq_in_index']]=$i['Column_name'];
            foreach($tabla==='fc_prefactura'?[['id'],['codigo']]:[['id'],['prefactura_id'],['factura_id']]as $necesario) {
                if(!in_array($necesario,array_map('array_values',$indices),true))throw new RuntimeException('Falta una unicidad requerida de prefactura.');
            }
        }
        $checks=self::filas($pdo,"SELECT tc.*,c.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS c
            INNER JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA=c.CONSTRAINT_SCHEMA AND tc.CONSTRAINT_NAME=c.CONSTRAINT_NAME
            WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME IN ('fc_prefactura','fc_prefactura_factura') AND tc.CONSTRAINT_TYPE='CHECK'");
        foreach($checks as $check)if(isset($check['ENFORCED'])&&$check['ENFORCED']!=='YES')throw new RuntimeException('Una restricción CHECK no está habilitada.');
        foreach(['fc_prefactura'=>['json_validcaptura','revision>0',"estadoin'borrador','facturada','anulada'"],
            'fc_prefactura_factura'=>["origenin'creada','vinculada'"]] as $tabla=>$reglas) {
            $reales=array_map(static fn($c)=>self::normalizarCheck($c['CHECK_CLAUSE']),
                array_filter($checks,static fn($c)=>$c['TABLE_NAME']===$tabla));
            foreach($reglas as $regla)if(!in_array($regla,$reales,true))throw new RuntimeException('Falta una restricción de prefactura: '.$tabla);
        }
        $checkActivo=$pdo->query("SHOW SESSION VARIABLES LIKE 'check_constraint_checks'")->fetch(PDO::FETCH_NUM);
        if($checkActivo && strtoupper((string)$checkActivo[1])!=='ON')throw new RuntimeException('Las restricciones CHECK deben estar activas.');
        foreach(['fc_prefactura'=>['fc_csd_id'=>'fc_csd','com_sucursal_id'=>'com_sucursal','cat_sat_moneda_id'=>'cat_sat_moneda'],
            'fc_prefactura_factura'=>['prefactura_id'=>'fc_prefactura','factura_id'=>'fc_factura']]as $tabla=>$refs) {
            $fks=self::filas($pdo,'SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL',[$tabla]);
            foreach($refs as $campo=>$padre)if(count(array_filter($fks,static fn($f)=>$f['COLUMN_NAME']===$campo&&$f['REFERENCED_TABLE_NAME']===$padre&&$f['REFERENCED_COLUMN_NAME']==='id'&&in_array($f['DELETE_RULE'],['RESTRICT','NO ACTION'],true)))!==1)throw new RuntimeException('Relación referencial incompatible: '.$tabla.'.'.$campo);
        }
    }

    /** MySQL puede escapar las comillas del CHECK al consultar information_schema. */
    private static function normalizarCheck(string $clausula): string
    {
        $clausula = str_replace("\\'", "'", strtolower($clausula));
        $clausula = preg_replace("/_(utf8mb4|utf8mb3|utf8|latin1)(?=')/", '', $clausula);
        return preg_replace('/[`\\s()]/', '', $clausula);
    }

    private static function grupos(array $grupos): array
    {
        foreach($grupos as $id)if(!is_int($id)||$id<=0)throw new RuntimeException('Indica identificadores enteros de perfiles explícitos.');
        return array_values(array_unique($grupos));
    }
    private static function motores(PDO $pdo,array $tablas): void
    {
        foreach($tablas as $tabla) {
            $r=self::uno($pdo,'SELECT ENGINE,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$tabla]);
            if(strtolower($r['ENGINE'])!=='innodb'||$r['TABLE_TYPE']!=='BASE TABLE')throw new RuntimeException('Se requiere tabla InnoDB: '.$tabla);
        }
    }
    private static function clonar(array $origen,array $cambios): array
    {
        unset($origen['id'],$origen['fecha_alta'],$origen['fecha_update']);
        return array_replace($origen,array_intersect_key($cambios,$origen));
    }
    private static function nuevo(PDO $pdo,string $tabla,array $datos,array &$plan): array
    {
        $cols=implode(',',array_map(static fn($c)=>'`'.str_replace('`','``',$c).'`',array_keys($datos)));
        $q=$pdo->prepare('INSERT INTO '.$tabla.' ('.$cols.') VALUES ('.implode(',',array_fill(0,count($datos),'?')).')');$q->execute(array_values($datos));
        $id=(int)$pdo->lastInsertId();$fila=self::uno($pdo,'SELECT * FROM '.$tabla.' WHERE id=?',[$id]);
        $plan['filas_nuevas'][$tabla][$id]=$fila;return $fila;
    }
    private static function filas(PDO $pdo,string $sql,array $params=[]): array
    {$q=$pdo->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC);}
    private static function opcional(PDO $pdo,string $sql,array $params=[]): ?array
    {$r=self::filas($pdo,$sql,$params);if(count($r)>1)throw new RuntimeException('Hay duplicados en el catálogo; revisa antes de activar.');return $r[0]??null;}
    private static function uno(PDO $pdo,string $sql,array $params=[]): array
    {return self::opcional($pdo,$sql,$params)??throw new RuntimeException('Falta un registro de referencia para prefacturas.');}
}

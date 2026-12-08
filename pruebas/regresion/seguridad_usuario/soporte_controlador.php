<?php
namespace config { class generales { public static bool $habilitar=true; public bool $seguridad_experiencia;public function __construct(){$this->seguridad_experiencia=self::$habilitar;} } }
namespace gamboamartin\errores { class errores { public static bool $error=false; } }
namespace gamboamartin\template_1 { class html {} }
namespace gamboamartin\facturacion\models { class adm_usuario { public array $campos_view=[]; public function __construct(\PDO $link){} } }
namespace gamboamartin\acl\controllers {
    class controlador_adm_usuario {
        public \PDO $link;public object $modelo;public string $accion;public int $registro_id=9;public int $session_id=123;public array $registro_en_proceso=[];
        public static array $constructorPost=[];public static array $escrituras=[];public static bool $fallar=false;
        public function __construct(\PDO $link,\gamboamartin\template_1\html $html,\stdClass $paths_conf){$this->link=$link;$this->modelo=(object)['campos_view'=>[]];$this->accion=$_GET['accion']??'alta_bd';self::$constructorPost=$_POST;if($this->accion==='alta_bd')$_SESSION['registro_en_proceso']['adm_usuario']=$_POST;}
        protected function campos_view():array{return [];}
        public function alta(bool $header,bool $ws=false):array|string{return [];}
        public function modifica(bool $header,bool $ws=false):array|\stdClass{return [];}
        public function alta_bd(bool $header,bool $ws=false):array|\stdClass {self::$escrituras[]=$_POST;if(self::$fallar)\gamboamartin\errores\errores::$error=true;return (object)['registro_id'=>81,'registro'=>['password'=>'hash-no-publicar']];}
        public function modifica_bd(bool $header,bool $ws):array|\stdClass {self::$escrituras[]=$_POST;if(self::$fallar)\gamboamartin\errores\errores::$error=true;return (object)['registro_id'=>9,'registro'=>['password'=>'hash-no-publicar']];}
    }
}
namespace {
    final class UsuarioPDO extends \PDO {
        public bool $permitir=true;public string $grupoStatus='activo';public int $grupoActual=7;public bool $tx=false;public int $commits=0;public int $rollbacks=0;public bool $commitIncierto=false;public bool $inicioFalla=false;public bool $navegacionFalla=false;public int $queriesPostCommit=0;
        public function __construct(){}public function inTransaction():bool{return $this->tx;}
        public function beginTransaction():bool{if($this->inicioFalla)return false;$this->tx=true;return true;}
        public function commit():bool{$this->tx=false;$this->commits++;if($this->commitIncierto)throw new \PDOException('sin confirmacion');return true;}
        public function rollBack():bool{$this->tx=false;$this->rollbacks++;return true;}
        public function prepare(string $query,array $options=[]):\PDOStatement|false{if($this->commits>0)$this->queriesPostCommit++;if($this->navegacionFalla&&str_starts_with($query,'SELECT adm_menu_id'))throw new \PDOException('fallo navegación');return new UsuarioStatement($this,$query);}
    }
    final class UsuarioStatement extends \PDOStatement {
        public function __construct(private UsuarioPDO $db,private string $sql){}
        public function execute(?array $params=null):bool{return true;}
        public function fetchColumn(int $column=0):mixed {if(str_starts_with($this->sql,'SELECT a.id'))return $this->db->permitir?1:false;if(str_starts_with($this->sql,'SELECT status'))return $this->db->grupoStatus;if(str_starts_with($this->sql,'SELECT adm_grupo_id'))return $this->db->grupoActual;return 1;}
    }
}

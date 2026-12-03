<?php
declare(strict_types=1);
namespace gamboamartin\errores {class errores {public static bool $error=false;}}
namespace base\orm {
    class _modelo_parent_sin_codigo {
        public array $registro=[],$campos_tabla=[];
        public string $tabla='',$key_id='';
        public \PDO $link;
        public object $validacion;
        public bool $existente=false;
        public int $registro_id=0;
        public function existe(array $filtro):bool {return $this->existente;}
        public function filtro_and(array $filtro):\stdClass {return (object)['n_registros'=>1,'registros'=>[[$this->key_id=>55,'codigo'=>'LEGADO']]];}
        public function alta_bd(array $keys_integra_ds=['descripcion']):array|\stdClass {return (object)['registro'=>$this->registro];}
    }
}
namespace gamboamartin\facturacion\models {
    class _transacciones_fc {
        public string $key_id,$key_filtro_id;
        public static string $folio='000010000007243081-000002';
        public function __construct(public string $tabla){$this->key_id=$tabla.'_id';$this->key_filtro_id=$tabla.'.id';}
        public function registro(int $registro_id):array {return [$this->tabla.'_folio'=>self::$folio,'com_cliente_id'=>71];}
    }
    class com_email_cte {public function __construct(\PDO $link){}public function registro(int $registro_id):array {return ['com_email_cte_descripcion'=>'qa@example.invalid'];}}
}

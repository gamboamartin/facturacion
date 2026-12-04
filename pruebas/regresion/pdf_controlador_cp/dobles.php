<?php
declare(strict_types=1);
namespace gamboamartin\errores {final class errores {public static bool $error=false;}}
namespace gamboamartin\facturacion\controllers {
 class _base_system_fc {
  public object $conf_generales;public \PDO $link;public int $registro_id=42;public array $padre=[],$erroresPrueba=[];
  public function genera_pdf(bool $header,bool $ws=false,bool $descarga=true,bool $guarda=false){$flags=compact('header','ws','descarga','guarda');$this->padre[]=$flags;return ['ruta'=>'PADRE','flags'=>$flags];}
  public function retorno_error(string $mensaje,mixed $data,bool $header,bool $ws){$this->erroresPrueba[]=compact('mensaje','data','header','ws');}
 }
}
namespace gamboamartin\facturacion\models {
 final class _pdf {
  public static array $llamadas=[];
  public function pdf_complemento_pago_aguaban(bool $descarga,bool $guarda,\PDO $link,int $registro_id){self::$llamadas[]=compact('descarga','guarda','registro_id');return '%PDF-FICTICIO';}
 }
}
namespace {final class RutaEstandarAlcanzada extends \RuntimeException {}}

<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models {
 class _pdf {
  use _salida_pdf_temporal;
  public static array $calls=[];
  public function pdf(...$arguments):string {
   self::$calls[]=['clase'=>static::class,'argumentos'=>$arguments];
   return $this->entregar_salida_temporal_pdf("%PDF-1.4\nCONTENIDO QA FICTICIO\n");
  }
 }
}
namespace gamboamartin\facturacion\models\_PDF\aguaban {class _factura_and_nota_credito extends \gamboamartin\facturacion\models\_pdf {}}

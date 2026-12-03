<?php
declare(strict_types=1);
namespace setasign\Fpdi {
 final class Fpdi {
  public array $escritos=[],$multilineas=[];
  public function SetFont(...$args):void{}
  public function SetTextColor(...$args):void{}
  public function SetXY(...$args):void{}
  public function Write($alto,$texto):void{$this->escritos[]=$texto;}
  public function MultiCell($ancho,$alto,$texto,...$args):void{$this->multilineas[]=$texto;}
 }
}

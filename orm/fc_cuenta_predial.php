<?php
namespace gamboamartin\facturacion\models;

use base\orm\_modelo_parent_sin_codigo;
use gamboamartin\errores\errores;
use PDO;
use stdClass;

class fc_cuenta_predial extends _cuenta_predial {
    public function __construct(PDO $link){
        $tabla = 'fc_cuenta_predial';
        $columnas = array($tabla=>false,'fc_partida'=>$tabla,'fc_factura'=>'fc_partida');
        $campos_obligatorios = array();

        $modelo_partida = new fc_partida(link: $link);
        parent::__construct(link: $link, tabla: $tabla, modelo_partida: $modelo_partida,
            campos_obligatorios: $campos_obligatorios, columnas: $columnas);

        $this->NAMESPACE = __NAMESPACE__;

        $this->etiqueta = 'Cuentas prediales';

    }

    public function alta_bd(array $keys_integra_ds = array('descripcion')): array|stdClass
    {
        return _factura_propuesta::editar($this->link,
            fn(): array => _factura_propuesta::facturas_detalle($this->link,$this->tabla,0,(int)($this->registro['fc_partida_id']??0)),
            fn(): array|stdClass => parent::alta_bd($keys_integra_ds),$this->error);
    }

    public function modifica_bd(array $registro, int $id, bool $reactiva = false,
                                array $keys_integra_ds = array('descripcion')): array|stdClass
    {
        return _factura_propuesta::editar($this->link,
            fn(): array => _factura_propuesta::facturas_detalle($this->link,$this->tabla,$id,(int)($registro['fc_partida_id']??0)),
            fn(): array|stdClass => parent::modifica_bd($registro,$id,$reactiva,$keys_integra_ds),$this->error);
    }

    public function elimina_bd(int $id): array|stdClass
    {
        return _factura_propuesta::editar($this->link,
            fn(): array => _factura_propuesta::facturas_detalle($this->link,$this->tabla,$id),
            fn(): array|stdClass => parent::elimina_bd($id),$this->error);
    }





}
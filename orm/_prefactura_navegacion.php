<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use PDO;

/** Accesos optativos y consulta de vínculos por página, sin consultas por cada factura. */
final class _prefactura_navegacion
{
    private array $permisos;
    private int $menuId = 0;
    private bool $puedeVerFactura;

    public function __construct(private readonly PDO $link, int $usuarioId, private readonly string $sesion)
    {
        $acceso = new _prefactura_acceso($link, $usuarioId);
        $this->permisos = $acceso->permisos();
        $this->puedeVerFactura = false;
        if (array_filter($this->permisos) === []) { return; }
        $q = $link->query("SELECT adm_menu_id FROM adm_seccion WHERE descripcion='fc_prefactura' AND status='activo'");
        $this->menuId = (int)$q->fetchColumn();
        $this->puedeVerFactura = $acceso->permisos_factura()['lista'];
    }

    public function accesos(): array
    {
        $out = [];
        foreach (['lista'=>'Ver prefacturas','alta'=>'Nueva prefactura'] as $accion=>$etiqueta) {
            if ($this->menuId > 0 && $this->permisos[$accion]) {
                $out[$accion] = ['url'=>$this->url($accion),'etiqueta'=>$etiqueta];
            }
        }
        return $out;
    }

    public function vinculos(array $facturaIds): array
    {
        if ($this->menuId <= 0 || !$this->permisos['consulta'] || !$this->puedeVerFactura) { return []; }
        $ids = [];
        foreach ($facturaIds as $id) {
            $n = filter_var($id, FILTER_VALIDATE_INT);
            if ($n !== false && $n > 0) { $ids[$n] = $n; }
        }
        if ($ids === []) { return []; }
        $out = [];
        foreach (array_chunk(array_values($ids), 500) as $pagina) {
            $q = $this->link->prepare('SELECT factura_id,prefactura_id FROM fc_prefactura_factura WHERE factura_id IN ('
                .implode(',', array_fill(0,count($pagina),'?')).')');
            $q->execute($pagina);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $out[(int)$fila['factura_id']] = $this->url('consulta', (int)$fila['prefactura_id']);
            }
        }
        return $out;
    }

    private function url(string $accion, ?int $id = null): string
    {
        $params = ['seccion'=>'fc_prefactura','accion'=>$accion,'adm_menu_id'=>$this->menuId,'session_id'=>$this->sesion];
        if ($id !== null) { $params['registro_id'] = $id; }
        return 'index.php?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}

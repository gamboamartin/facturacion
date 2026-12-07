<?php
/**
 * @author Martin Gamboa Vazquez
 * @version 1.0.0
 * @created 2022-05-14
 * @final En proceso
 *
 */
namespace gamboamartin\facturacion\controllers;


use gamboamartin\template\html;
use PDO;
use stdClass;

class controlador_cat_sat_regimen_fiscal extends \gamboamartin\cat_sat\controllers\controlador_cat_sat_regimen_fiscal {
    public function __construct(PDO $link, html $html = new \gamboamartin\template_1\html(), stdClass $paths_conf = new stdClass())
    {
        parent::__construct(link: $link,html:  $html,paths_conf:  $paths_conf);

        $this->childrens_data['com_cliente']['title'] = 'Clientes';
        $this->childrens_data['org_empresa']['title'] = 'Empresas';

    }
    /** Acepta el nombre SAT con prefijo sin cambiar el catálogo ni sus IDs. */
    public function get_regimen_fiscal(bool $header, bool $ws = true): array|stdClass
    {
        $original = $_GET['regimen_fiscal'] ?? null;
        if (is_string($original)) {
            $nombre = trim($original);
            $sin_prefijo = preg_replace('/^Régimen\\s+/iu', '', $nombre);
            if ($sin_prefijo !== null && $sin_prefijo !== $nombre) {
                $consulta = $this->link->prepare(
                    'SELECT descripcion FROM cat_sat_regimen_fiscal WHERE descripcion IN (?, ?)'
                );
                $consulta->execute([$nombre, $sin_prefijo]);
                $coincidencias = $consulta->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array($nombre, $coincidencias, true) && count($coincidencias) === 1) {
                    $_GET['regimen_fiscal'] = $coincidencias[0];
                }
            }
        }
        try {
            return parent::get_regimen_fiscal(header: $header, ws: $ws);
        } finally {
            if ($original === null) {
                unset($_GET['regimen_fiscal']);
            } else {
                $_GET['regimen_fiscal'] = $original;
            }
        }
    }
}

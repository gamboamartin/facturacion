<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Piloto de un servicio medido en m³. Cada entrega conserva el cierre que le dio origen. */
final class _aguaban_enlace
{
    private _aguaban_enlace_acceso $acceso;
    private _aguaban_enlace_reglas $reglas;
    private _aguaban_medicion_acceso $medicion;
    private _prefactura_acceso $prefactura;

    public function __construct(private readonly PDO $link, private readonly int $usuario)
    {
        $this->acceso = new _aguaban_enlace_acceso($link, $usuario);
        $this->reglas = new _aguaban_enlace_reglas($link, $usuario);
        $this->medicion = new _aguaban_medicion_acceso($link, $usuario);
        $this->prefactura = new _prefactura_acceso($link, $usuario);
    }

    public function permisos(): array
    {
        return $this->acceso->permisos();
    }

    public function listar(array $filtros = []): array
    {
        return (new _aguaban_enlace_seguimiento($this->link, $this->usuario))->listar($filtros);
    }

    public function catalogos(): array
    {
        return $this->reglas->catalogos();
    }

    public function reglas(): array
    {
        return $this->reglas->reglas();
    }

    public function guardar_regla(array $datos): array
    {
        return $this->reglas->guardar($datos);
    }

    public function cambiar_estado(int $reglaId, string $estado): array
    {
        return $this->reglas->cambiar_estado($reglaId, $estado);
    }

    public function previsualizar(int $cierreId, string $fecha): array
    {
        $cierre = $this->cierre($cierreId, 'previsualizar');
        $preparacion = $this->preparar($cierre, $fecha);
        unset($preparacion['datos']);
        return $preparacion;
    }

    public function generar(int $cierreId, string $fecha, string $huella): array
    {
        $cierre = $this->cierre($cierreId, 'generar');
        $fecha = _aguaban_medicion::fecha($fecha);
        if (!preg_match('/^[a-f0-9]{64}$/D', $huella)) {
            throw new InvalidArgumentException('Confirma la vista previa de la prefactura.');
        }
        $previo = $this->reintento($cierreId, $fecha, $huella);
        if ($previo !== null) {
            return $previo;
        }

        try {
            $prevista = $this->preparar($cierre, $fecha);
            if (!hash_equals($prevista['huella'], $huella)) {
                throw new RuntimeException('Los datos cambiaron. Revisa nuevamente la propuesta.', 409);
            }
            $borrador = (new _aguaban_prefactura($this->link, $this->usuario))->crear_borrador(
                $cierreId, $prevista['datos'],
                fn(array $registro) => $this->registrar_origen($prevista, $registro)
            );
            return $borrador + ['reutilizado' => false];
        } catch (RuntimeException $error) {
            // Una segunda solicitud puede haber completado el alta mientras se preparaba esta.
            if ($error->getCode() !== 409) {
                throw $error;
            }
            return $this->reintento($cierreId, $fecha, $huella) ?? throw $error;
        }
    }

    private function cierre(int $id, string $accion): array
    {
        $this->acceso->exigir($accion);
        $this->medicion->exigir('preparar_prefactura');
        $this->prefactura->exigir('alta_bd');
        $cierre = (new _aguaban_cierre($this->link, $this->usuario))->obtener($id);
        if ($cierre['estado'] !== 'cerrado' || ($cierre['snapshot']['pendientes'] ?? null) !== 0) {
            throw new RuntimeException('El cierre debe estar conciliado antes de preparar la prefactura.', 409);
        }
        return $cierre;
    }

    private function preparar(array $cierre, string $fecha): array
    {
        $fecha = _aguaban_medicion::fecha($fecha);
        $consulta = $this->link->prepare('SELECT 1 FROM aguaban_medicion_prefactura WHERE cierre_id=?');
        $consulta->execute([$cierre['id']]);
        if ($consulta->fetchColumn() !== false) {
            throw new RuntimeException('Este cierre ya tiene una prefactura. Consulta el vínculo.', 409);
        }
        $regla = $this->reglas->aplicable($cierre, $fecha);
        $preparacion = $this->reglas->captura($regla, (string)$cierre['volumen_m3'], $fecha, $cierre['hasta']);
        $huella = _prefactura::huella([$cierre, $regla, $preparacion['captura']]);
        return compact('cierre', 'regla', 'huella') + $preparacion;
    }

    /** Se ejecuta dentro de la transacción de alta nativa. Un conflicto revierte también el folio. */
    private function registrar_origen(array $prevista, array $registro): void
    {
        $cierre = $this->cierre($prevista['cierre']['id'], 'generar');
        $regla = $this->reglas->aplicable($cierre, $prevista['datos']['cabecera']['fecha']);
        if ($regla !== $prevista['regla'] || $cierre !== $prevista['cierre']
            || !hash_equals(_prefactura::huella($prevista['captura']), $registro['huella'])) {
            throw new RuntimeException('La propuesta cambió durante la generación. Vuelve a consultarla.', 409);
        }
        $consulta = $this->link->prepare('INSERT INTO aguaban_enlace_origen
            (cierre_id,regla_id,huella,precio_m3,volumen_m3,importe_servicio,fecha_tarifa) VALUES (?,?,?,?,?,?,?)');
        $consulta->execute([$cierre['id'], $regla['id'], $prevista['huella'], $regla['precio_m3'],
            $cierre['volumen_m3'], $prevista['importe_servicio'], $prevista['fecha_tarifa']]);
    }

    private function reintento(int $cierreId, string $fecha, string $huella): ?array
    {
        $consulta = $this->link->prepare('SELECT v.prefactura_id,v.partida,o.huella,p.fecha,p.codigo,p.revision
            FROM aguaban_medicion_prefactura v
            JOIN fc_prefactura p ON p.id=v.prefactura_id
            LEFT JOIN aguaban_enlace_origen o ON o.cierre_id=v.cierre_id WHERE v.cierre_id=?');
        $consulta->execute([$cierreId]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            return null;
        }
        if (!hash_equals($fila['huella'] ?? '', $huella) || substr($fila['fecha'], 0, 10) !== $fecha) {
            throw new RuntimeException('Este cierre ya tiene una prefactura. Consulta su estado.', 409);
        }
        return ['cierre_id' => $cierreId, 'prefactura_id' => (int)$fila['prefactura_id'],
            'partida' => (int)$fila['partida'], 'codigo' => $fila['codigo'], 'revision' => (int)$fila['revision'],
            'reutilizado' => true];
    }
}

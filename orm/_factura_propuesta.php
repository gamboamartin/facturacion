<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

/** Captura y aplicación de ajustes sobre las partidas del borrador aprobado. */
final class _factura_propuesta
{
    private const CAMPOS = ['cantidad'=>4, 'valor_unitario'=>4, 'descuento'=>2];
    private static array $escrituras = [];

    public function __construct(private readonly PDO $link) {}

    public static function filas(array $documento): array
    {
        $filas = [];
        foreach ($documento['partidas'] as $fila) {
            $filas[(int)$fila['id']] = [
                'id'=>(int)$fila['id'],
                'descripcion'=>(string)($fila['descripcion'] ?? ''),
                ...self::importes($fila, [...array_keys(self::CAMPOS), 'total'])
            ];
        }
        return $filas;
    }

    public function proyectar(array $actual, array $partidas, string $motivo): array
    {
        $doc = $actual['documento'];
        $antes = self::filas($doc);
        $cambios = $this->validar($antes, $partidas);
        $this->guardar_punto();
        try {
            $proyectado = $this->escribir((int)$doc['id'], $cambios);
        } finally {
            $this->punto('ROLLBACK TO SAVEPOINT');
            $this->punto('RELEASE SAVEPOINT');
        }
        $despues = self::filas($proyectado['documento']);
        $comparacion = [];
        foreach (array_keys($cambios) as $id) {
            $campos = array_flip([...array_keys(self::CAMPOS), 'total']);
            $comparacion[] = [
                'id'=>$id, 'descripcion'=>$antes[$id]['descripcion'],
                ...self::comparar(array_intersect_key($antes[$id], $campos), array_intersect_key($despues[$id], $campos))
            ];
        }

        return ['factura'=>$proyectado, 'propuesta'=>[
            'huella_anterior'=>_factura_revision_reglas::huella($doc),
            'motivo'=>$motivo, 'partidas'=>$comparacion,
            'totales'=>self::comparar(self::totales($doc), self::totales($proyectado['documento']))
        ]];
    }

    /** Captura para revisión los importes actuales sin proyectar escrituras en la factura. */
    public static function reenviar_original(array $actual,int $solicitudDevueltaId,string $motivo): array
    {
        $doc=$actual['documento'];
        $totales=self::totales($doc);
        return ['factura'=>$actual,'propuesta'=>[
            'huella_anterior'=>_factura_revision_reglas::huella($doc),
            'motivo'=>$motivo,'reenvio_de'=>$solicitudDevueltaId,'partidas'=>[],
            'totales'=>self::comparar($totales,$totales)
        ]];
    }

    public function aplicar(array $solicitud, array $snapshot): void
    {
        $id = (int)$solicitud['factura_id'];
        $cambios = [];
        foreach ($snapshot['propuesta']['partidas'] as $fila) {
            $cambios[(int)$fila['id']] = array_intersect_key($fila['propuesto'], self::CAMPOS);
        }
        $actual = $this->escribir($id, $cambios);
        if (!hash_equals(_factura_revision_reglas::huella($snapshot['documento']), _factura_revision_reglas::huella($actual['documento']))) {
            throw new RuntimeException('El ajuste calculado ya no coincide con la propuesta revisada.', 409);
        }
    }

    private static function importes(array $fila, array $campos): array
    {
        $valores = [];
        foreach ($campos as $campo) {
            $valores[$campo] = _prefactura::decimal(_prefactura::micro((string)($fila[$campo] ?? '0')));
        }
        return $valores;
    }

    private static function totales(array $doc): array
    {
        $totales = $doc['totales'];
        $totales['sub_total'] = $totales['subtotal'];
        return self::importes($totales, ['sub_total','descuento','traslados','retenciones','total']);
    }

    private static function comparar(array $antes, array $despues): array
    {
        $diferencia = [];
        foreach ($antes as $campo=>$anterior) {
            $delta = _prefactura::micro($despues[$campo]) - _prefactura::micro($anterior);
            $diferencia[$campo] = ($delta < 0 ? '-' : '')._prefactura::decimal(abs($delta));
        }
        return ['anterior'=>$antes, 'propuesto'=>$despues, 'diferencia'=>$diferencia];
    }

    private function validar(array $antes, array $partidas): array
    {
        $cambios = [];
        foreach ($partidas as $id=>$fila) {
            if (!isset($antes[$id]) || !is_array($fila) || count($fila)!==count(self::CAMPOS)) {
                throw new InvalidArgumentException('Selecciona partidas de esta factura e indica los tres valores.', 422);
            }
            $valores = [];
            foreach (self::CAMPOS as $campo=>$decimales) {
                $micro = _prefactura::micro($fila[$campo] ?? null);
                $valor = _prefactura::decimal($micro);
                if ($valor !== $antes[$id][$campo] && $micro % (10 ** (6 - $decimales)) !== 0) {
                    throw new InvalidArgumentException('Usa hasta cuatro decimales en cantidad y precio y dos en descuento.', 422);
                }
                $valores[$campo] = $valor;
            }
            if ($valores === array_intersect_key($antes[$id], self::CAMPOS)) {
                continue;
            }
            $base = round(round((float)$valores['cantidad'], 4) * round((float)$valores['valor_unitario'], 4), 4);
            if ((float)$valores['cantidad'] <= 0 || (float)$valores['descuento'] > $base || $base >= 1_000_000_000) {
                throw new InvalidArgumentException('Indica una cantidad mayor a cero, un importe válido y un descuento que no exceda el importe de la partida.', 422);
            }
            $cambios[$id] = $valores;
        }
        if ($cambios === []) {
            throw new InvalidArgumentException('Cambia al menos un valor de una partida.', 422);
        }
        ksort($cambios, SORT_NUMERIC);
        return $cambios;
    }

    private function guardar_punto(): void
    {
        if (!$this->link->inTransaction()) {
            throw new RuntimeException('Se necesita la transacción de validación para proyectar el ajuste.');
        }
        $this->punto('SAVEPOINT');
    }

    private function punto(string $accion): void
    {
        if ($this->link->exec($accion.' fc_propuesta_ajuste') === false) {
            throw new RuntimeException('No se confirmó el aislamiento de la propuesta.');
        }
    }

    private function escribir(int $id, array $cambios): array
    {
        if (!$this->link->inTransaction()) {
            throw new RuntimeException('Se necesita la transacción de validación para calcular o aplicar el ajuste.');
        }
        $clave = spl_object_id($this->link);
        self::$escrituras[$clave] = $id;
        $estadoError = errores::$error;
        errores::$error = false;
        try {
            $modelo = new fc_partida(link: $this->link);
            foreach ($cambios as $partida=>$valores) {
                $modelo->modifica_bd(registro: $valores, id: $partida);
                if (errores::$error) {
                    throw new RuntimeException('El cálculo de la factura rechazó un ajuste de sus partidas.', 422);
                }
            }
            return (new _prefactura_validacion_documento($this->link))->factura($id);
        } finally {
            errores::$error = $estadoError;
            unset(self::$escrituras[$clave]);
        }
    }

    /** Consulta y escritura comparten la política bloqueada hasta confirmar la operación. */
    public static function editar(PDO $link, callable $facturas, callable $escribir, errores $error): array|stdClass
    {
        if (!_factura_revision::disponible($link)) {
            return $escribir();
        }

        $propia = !$link->inTransaction();
        try {
            if ($propia && !$link->beginTransaction()) {
                throw new RuntimeException('No se pudo iniciar la edición de la factura.');
            }
            (new _prefactura_validacion($link))->bloquear_operacion_documento();
            foreach (array_unique($facturas()) as $id) {
                if ($id>0 && (self::$escrituras[spl_object_id($link)] ?? null)!==$id
                    && (new _factura_revision($link))->protege_edicion($id)) {
                    if ($propia) {
                        $link->rollBack();
                    }
                    return $error->error(mensaje: 'Los valores aprobados de la factura requieren una propuesta de ajuste.', data: $id);
                }
            }

            $resultado = $escribir();
            if ($propia) {
                if (errores::$error) {
                    $link->rollBack();
                } elseif (!$link->commit()) {
                    throw new RuntimeException('No se confirmó la edición de la factura.');
                }
            }
            return $resultado;
        } catch (Throwable $e) {
            if ($propia && $link->inTransaction()) {
                $link->rollBack();
            }
            throw $e;
        }
    }

    public static function factura_partida(PDO $link, int $partida): int
    {
        return self::padre($link, 'fc_partida', 'fc_factura_id', $partida);
    }

    public static function facturas_detalle(PDO $link, string $tabla, int $id, int $partidaNueva=0): array
    {
        if (!in_array($tabla,['fc_traslado','fc_retenido','fc_cuenta_predial'],true)) {
            throw new InvalidArgumentException('Selecciona un detalle de factura válido.');
        }
        $actual = self::padre($link, $tabla, 'fc_partida_id', $id);
        return [
            self::factura_partida($link, $actual),
            self::factura_partida($link, $partidaNueva)
        ];
    }

    private static function padre(PDO $link, string $tabla, string $campo, int $id): int
    {
        if ($id<1) {
            return 0;
        }
        $consulta = $link->prepare("SELECT $campo FROM $tabla WHERE id=? FOR UPDATE");
        if (!$consulta || !$consulta->execute([$id])) {
            throw new RuntimeException('No se pudo comprobar la factura de la partida.');
        }
        return (int)$consulta->fetchColumn();
    }
}

<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;
use Throwable;

/** Registro append-only: ninguna recuperación borra intentos, respuestas o decisiones anteriores. */
final class _timbrado_historial
{
    private bool $validado = false;

    public function __construct(private readonly PDO $link)
    {
    }

    public function registrar(int $facturaId, array $estado, string $evento, int $usuarioId = 0, array $evidencia = []): void
    {
        $this->validar();
        $this->consulta('INSERT INTO fc_timbrado_historial '
            .'(factura_id,intento,evento,estado,uuid,codigo,mensaje,confirmado_no_emitido,codigo_pac,huella_respuesta,usuario_id) '
            .'VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                $facturaId, $estado['intento'], $evento, $estado['estado'], $estado['uuid'] ?? '',
                $estado['codigo'] ?? '', $estado['mensaje'] ?? '', !empty($evidencia['confirmado_no_emitido']) ? 1 : 0,
                $evidencia['codigo_pac'] ?? '', $evidencia['huella_respuesta'] ?? '', $usuarioId,
            ]);
    }

    public function respuesta(int $facturaId, string $intento): ?array
    {
        $this->validar();
        $fila = $this->consulta("SELECT confirmado_no_emitido,codigo_pac,huella_respuesta FROM fc_timbrado_historial "
            ."WHERE factura_id=? AND intento=? AND evento='respuesta_pac' ORDER BY id DESC LIMIT 1", [$facturaId, $intento])
            ->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : [
            'confirmado_no_emitido' => (int)$fila['confirmado_no_emitido'] === 1,
            'codigo_pac' => $fila['codigo_pac'], 'huella_respuesta' => $fila['huella_respuesta'], 'origen' => 'respuesta_pac',
        ];
    }

    public function listar(int $facturaId): array
    {
        $this->validar();
        return $this->consulta('SELECT id,intento,evento,estado,uuid,codigo,mensaje,codigo_pac,usuario_id,fecha_alta '
            .'FROM fc_timbrado_historial WHERE factura_id=? ORDER BY id DESC LIMIT 100', [$facturaId])->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Revisa TODO el historial, no solo los últimos cien eventos de presentación. */
    public function tiene_evidencia_positiva(int $facturaId, bool $bloquear = false): bool
    {
        $this->validar();
        $filas = $this->consulta('SELECT uuid,estado,codigo,evento FROM fc_timbrado_historial '
            .'WHERE factura_id=? ORDER BY id'.($bloquear ? ' FOR UPDATE' : ''), [$facturaId])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as $fila) {
            if ((string)($fila['uuid'] ?? '') !== '') return true;
            foreach (['estado', 'codigo', 'evento'] as $campo) {
                if (in_array(strtoupper(trim((string)($fila[$campo] ?? ''))), [
                    'ACEPTADO', 'COMPLETO', 'TIMBRADA', 'TIMBRADO', 'PAC_ACEPTADO', 'YA_TIMBRADA',
                    'EMITIDO', 'EMITIDA', 'CERTIFICADO', 'CERTIFICADA', 'RESPUESTA_ACEPTADA',
                ], true)) return true;
            }
        }
        return false;
    }

    public function validar(): void
    {
        if ($this->validado) {
            return;
        }
        try {
            $motor = $this->consulta("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
                ."AND TABLE_NAME='fc_timbrado_historial' AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
            if (!is_string($motor) || strcasecmp($motor, 'InnoDB') !== 0) {
                throw new RuntimeException();
            }
            $this->consulta('SELECT id,factura_id,intento,evento,estado,uuid,codigo,mensaje,confirmado_no_emitido,codigo_pac,'
                .'huella_respuesta,usuario_id,fecha_alta FROM fc_timbrado_historial WHERE 1=0');
        } catch (Throwable) {
            throw new RuntimeException('Falta aplicar o actualizar la migración de historial de timbrado.');
        }
        $this->validado = true;
    }

    private function consulta(string $sql, array $valores = []): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        if ($q === false || !$q->execute($valores)) {
            throw new RuntimeException('No se pudo conservar el historial de timbrado.');
        }
        return $q;
    }
}

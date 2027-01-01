<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;

/** Prepara el lote en memoria. La vista solo recibe los diagnósticos y los valores públicos. */
final class _cliente_excel_lote
{
    private array $detalle = [];
    private array $altas = [];
    private array $conteos = ['listas'=>0, 'duplicadas'=>0, 'errores'=>0];

    public function __construct(PDO $db, int $grupo, int $usuario, array $filas)
    {
        if (!$filas) throw new InvalidArgumentException('Agrega al menos un cliente a partir de la fila 2.');
        $catalogos = new _cliente_excel_catalogos($db, $filas);
        $validar = new _cliente_validacion_api($db, $grupo, $usuario);
        $validar->iniciarLote($filas);
        $rfc = array_count_values(array_map(static fn($fila)=>mb_strtoupper($fila['rfc']), $filas));
        $nombres = $this->nombresRepetidos($db, $filas);
        foreach ($filas as $numero=>$fila) {
            $this->revisar($numero, $fila, $rfc[mb_strtoupper($fila['rfc'])] > 1, isset($nombres[$numero]), $catalogos, $validar);
        }
    }

    /** El alta nativa usa la razón social como descripción y código, ambos únicos. */
    private function nombresRepetidos(PDO $db, array $filas): array
    {
        $repetidos = [];
        $nombres = [];
        foreach ($filas as $numero=>$fila) {
            $nombre = mb_strtoupper($fila['razon_social']);
            if ($nombre !== '') $nombres[$nombre][] = $numero;
        }
        foreach (array_chunk(array_keys($nombres), 250) as $grupo) {
            $marcas = implode(',', array_fill(0, count($grupo), '?'));
            $q = $db->prepare("SELECT descripcion FROM com_cliente WHERE descripcion IN ($marcas)");
            $q->execute($grupo);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $nombre) $nombres[mb_strtoupper($nombre)][] = 0;
        }
        foreach ($nombres as $indices) {
            if (count($indices) > 1) $repetidos += array_fill_keys($indices, true);
        }
        return $repetidos;
    }

    private function revisar(int $numero, array $fila, bool $repetido, bool $nombreRepetido, _cliente_excel_catalogos $catalogos,
        _cliente_validacion_api $validar): void
    {
        $errores = $this->obligatorios($fila);
        if ($nombreRepetido) $errores['razon_social'] = 'La razón social se repite en el archivo o en el destino.';
        $datos = $catalogos->resolver($fila, $errores);
        if (mb_strlen($fila['razon_social']) > 200) $errores['razon_social'] = 'La razón social supera el límite de la sucursal.';
        $correo = $this->correo($fila['correo'], $errores);
        $resultado = $validar->validar_datos('alta', $datos);
        $this->diagnosticos($resultado, $errores);
        if ($repetido || $resultado['duplicado_detectado']) {
            $errores['rfc'] = $repetido ? 'RFC repetido en el archivo.' : 'El RFC ya existe en el destino.';
        }
        $estado = match (true) {
            $repetido || $nombreRepetido || $resultado['duplicado_detectado'] => 'duplicada',
            $errores !== [] => 'error',
            default => 'lista',
        };
        $this->conteos[$estado === 'error' ? 'errores' : $estado.'s']++;
        $defectos = $catalogos->predeterminados((array)$resultado['valores_predeterminados']);
        $mensajes = $this->mensajes($errores);
        $this->detalle[] = ['nombre'=>$fila['razon_social'], 'fila'=>$numero, 'estado'=>$estado, 'mensajes'=>$mensajes, 'defectos'=>$defectos];
        if (!$errores) $this->altas[$numero] = ['datos'=>$resultado['datos'], 'correo'=>$correo];
    }

    private function obligatorios(array $fila): array
    {
        $errores = [];
        foreach (_cliente_excel::OBLIGATORIOS as $campo) {
            if ($fila[$campo] === '') $errores[$campo] = 'Falta un dato obligatorio.';
        }
        return $errores;
    }

    private function diagnosticos(array $resultado, array &$errores): void
    {
        foreach ($resultado['errores'] as $error) {
            $errores[_cliente_excel_catalogos::campo($error['campo'])] ??= $error['mensaje'];
        }
        foreach ($resultado['faltantes'] as $campo) {
            $errores[_cliente_excel_catalogos::campo($campo)] ??= 'Falta el dato y no hay un valor predeterminado único.';
        }
    }

    private function correo(string $valor, array &$errores): string
    {
        if ($valor === '') return '';
        try {
            return _correos_cliente::direccion($valor);
        } catch (InvalidArgumentException) {
            $errores['correo'] = 'La dirección de correo no es válida.';
            return '';
        }
    }

    private function mensajes(array $errores): array
    {
        $mensajes = [];
        foreach ($errores as $campo=>$causa) {
            $correccion = match ($campo) {
                'rfc'=>'Comprueba el RFC y deja solo clientes nuevos.',
                'correo'=>'Indica un solo correo válido o deja la celda vacía.',
                'municipio','colonia','calle','cp'=>'Revisa el domicilio y su correspondencia con el catálogo.',
                'telefono'=>'Captura los diez dígitos con lada.',
                'razon_social','numero_exterior','numero_interior'=>'Revisa el texto de la celda.',
                default=>'Usa una clave activa y compatible con las demás opciones.',
            };
            $mensajes[] = ['campo'=>_cliente_excel::COLUMNAS[$campo] ?? $campo, 'causa'=>$causa,
                'correccion'=>$correccion];
        }
        return $mensajes;
    }

    public function vista(): array
    {
        return $this->conteos + ['filas'=>count($this->detalle), 'detalle'=>$this->detalle];
    }

    public function huella(): string
    {
        return hash('sha256', json_encode([$this->detalle, $this->altas], JSON_THROW_ON_ERROR));
    }

    public function altas(): array
    {
        if (count($this->altas) !== count($this->detalle)) {
            throw new InvalidArgumentException('Corrige las filas señaladas y vuelve a validar el archivo.');
        }
        return $this->altas;
    }
}

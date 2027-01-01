<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use InvalidArgumentException;
use PDO;
use Throwable;
use Yosymfony\Toml\Toml;

/** Una instalación tiene un directorio común. Solo se admite un destino inequívoco. */
final class _cliente_excel_importador
{
    private readonly _cliente_escritura_api $escritura;
    private readonly _cliente_operacion_api $operaciones;
    private readonly array $limites;
    private readonly string $interfaz;

    public function __construct(private readonly PDO $db, private readonly int $usuario,
        private readonly int $grupo, string $url)
    {
        $this->interfaz = hash('sha256', $url."\0".$db->query('SELECT DATABASE()')->fetchColumn());
        $this->escritura = new _cliente_escritura_api($db, $grupo, $usuario);
        $this->operaciones = new _cliente_operacion_api($db, $usuario, $grupo, $this->interfaz);
        $this->limites = self::limites();
    }

    private static function limites(): array
    {
        $ruta = dirname(__DIR__).'/config/escenario/importar_clientes.toml';
        $config = is_file($ruta) ? Toml::parseFile($ruta) : [];
        $filas = $config['filas'] ?? 1000;
        $bytes = $config['bytes'] ?? 2097152;
        if (!is_int($filas) || $filas < 1 || $filas > _cliente_excel::MAX_FILAS || !is_int($bytes) || $bytes < 1024 || $bytes > 10485760) {
            throw new InvalidArgumentException('Revisa los límites configurados para la importación.');
        }
        return ['maxFilas'=>$filas, 'maxBytes'=>$bytes];
    }

    public function destino(): array
    {
        $this->escritura->autoriza('POST', null, '', null);
        $permisos = (new _permiso_accion_api($this->db))->efectivos($this->grupo, $this->db->inTransaction());
        if (!isset($permisos['com_cliente']['lista'], $permisos['com_cliente']['importar_excel'])
            || !$this->escritura->permiteCorreo('POST')) {
            throw new InvalidArgumentException('Tu grupo necesita permisos para importar clientes y registrar correos.');
        }
        $q = $this->db->prepare("SELECT 1 FROM adm_grupo WHERE id=? AND status='activo'
            AND (root='activo' OR solo_mi_info='inactivo')");
        $q->execute([$this->grupo]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Tu perfil no tiene acceso al directorio completo.');
        $sql = "SELECT id,razon_social FROM org_empresa WHERE status='activo' LIMIT 2";
        $empresas = $this->db->query($sql.($this->db->inTransaction() ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_ASSOC);
        if (count($empresas) !== 1) throw new InvalidArgumentException('El destino debe tener una sola empresa activa.');
        return $this->limites + ['empresa'=>$empresas[0]['razon_social'], 'empresaId'=>(int)$empresas[0]['id']];
    }

    private function leer(string $archivo): _cliente_excel_lote
    {
        $filas = _cliente_excel::leer($archivo, $this->limites['maxFilas'], $this->limites['maxBytes']);
        return new _cliente_excel_lote($this->db, $this->grupo, $this->usuario, $filas);
    }

    public function contexto(array $destino): string
    {
        return hash('sha256', json_encode([$this->interfaz, $this->usuario, $this->grupo, $destino,
            _cliente_excel::VERSION], JSON_THROW_ON_ERROR));
    }

    private function identidad(array $destino, string $archivo): string
    {
        return hash('sha256', $this->contexto($destino).hash_file('sha256', $archivo));
    }

    public function revisar(string $archivo): array
    {
        $destino = $this->destino();
        $lote = $this->leer($archivo);
        return $lote->vista() + ['token'=>bin2hex(random_bytes(32)), 'vence'=>time()+1200,
            'contexto'=>$this->contexto($destino), 'identidad'=>$this->identidad($destino, $archivo), 'huella'=>$lote->huella()];
    }

    public function confirmar(string $archivo, array $vista): array
    {
        $destino = $this->destino();
        $clave = $this->identidad($destino, $archivo);
        if ($vista['vence'] < time() || !hash_equals($vista['identidad'], $clave)) {
            throw new InvalidArgumentException('Cambió el archivo, la empresa o la versión. Vuelve a validar el archivo.');
        }
        if ($vista['filas'] !== $vista['listas']) {
            throw new InvalidArgumentException('Corrige las filas señaladas antes de confirmar.');
        }
        $autoriza = function () use ($archivo, $clave): void {
            if (!hash_equals($clave, $this->identidad($this->destino(), $archivo))) {
                throw new InvalidArgumentException('Cambió la empresa de destino. Vuelve a validar el archivo.');
            }
        };
        $repetida = false;
        $datos = ['datos'=>['empresa'=>$destino['empresaId'], 'formato'=>_cliente_excel::VERSION]];
        try {
            [, $resultado] = $this->operaciones->ejecuta('IMPORTAR_EXCEL', null, $datos, $clave, null, $autoriza,
                fn()=> $this->guardar($archivo, $vista, $destino['empresaId']),
                function () use (&$repetida, $autoriza): void {
                    $autoriza();
                    $repetida = true;
                });
        } catch (Throwable $error) {
            $this->auditarFallo($destino['empresaId'], $vista);
            throw $error;
        }
        return $resultado + ['repetida'=>$repetida];
    }

    private function auditarFallo(int $empresa, array $vista): void
    {
        $q = $this->db->prepare("INSERT INTO com_cliente_operacion_api
            (interfaz, usuario_id, grupo_id, operacion, campos, huella, correlacion, http_estado, respuesta)
            VALUES (?,?,?,'IMPORTAR_EXCEL_FALLO','[]',?,?,409,?)");
        $q->execute([$this->interfaz, $this->usuario, $this->grupo, $vista['identidad'], bin2hex(random_bytes(16)),
            json_encode(['empresa'=>$empresa,'filas'=>$vista['filas'],'altas'=>0,'correos'=>0], JSON_THROW_ON_ERROR)]);
    }

    private function guardar(string $archivo, array $vista, int $empresa): array
    {
        $lote = $this->leer($archivo);
        if (!hash_equals($vista['huella'], $lote->huella())) {
            throw new InvalidArgumentException('Los datos o catálogos cambiaron. Vuelve a validar el archivo completo.');
        }
        $correos = 0;
        foreach ($lote->altas() as $numero=>$fila) {
            $correos += $this->alta($numero, $fila);
        }
        return [201, ['exito'=>true, 'empresa'=>$empresa, 'altas'=>$vista['filas'], 'correos'=>$correos]];
    }

    /** La sucursal heredada recibe el CP como entero. Ajusta exclusivamente la matriz recién creada. */
    private function verificarDomicilio(int $cliente, array $datos): void
    {
        $q = $this->db->prepare("SELECT s.id, s.cp, s.dp_calle_pertenece_id, c.cp AS cp_cliente,
            c.cat_sat_forma_pago_id FROM com_sucursal s JOIN com_cliente c ON c.id=s.com_cliente_id
            WHERE c.id=? FOR UPDATE");
        $q->execute([$cliente]);
        $filas = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($filas) !== 1 || $filas[0]['cp_cliente'] !== $datos['cp']
            || (int)$filas[0]['cat_sat_forma_pago_id'] !== $datos['cat_sat_forma_pago_id']) {
            throw new InvalidArgumentException('No se pudo verificar la sucursal del cliente.');
        }
        $sucursal = $filas[0];
        if ($sucursal['cp'] === $datos['cp'] && (int)$sucursal['dp_calle_pertenece_id'] === $datos['dp_calle_pertenece_id']) return;
        $q = $this->db->prepare('UPDATE com_sucursal SET cp=?, dp_calle_pertenece_id=? WHERE id=? AND com_cliente_id=?');
        $q->execute([$datos['cp'], $datos['dp_calle_pertenece_id'], $sucursal['id'], $cliente]);
        if ($q->rowCount() !== 1) throw new InvalidArgumentException('No se pudo verificar el domicilio.');
    }

    private function alta(int $numero, array $fila): int
    {
        try {
            [, $registro] = $this->escritura->altaValidada($fila['datos']);
            if ($registro['razon_social'] !== $fila['datos']['razon_social'] || $registro['rfc'] !== $fila['datos']['rfc']) {
                throw new InvalidArgumentException('El alta no conservó los valores del archivo.');
            }
            $this->verificarDomicilio($registro['id'], $fila['datos']);
            if ($fila['correo'] === '') return 0;
            $this->escritura->opera('POST', $registro['id'], 'correos', null, ['correo'=>$fila['correo']]);
            return 1;
        } catch (Throwable) {
            errores::$error = false;
            throw new InvalidArgumentException("No se pudo registrar la fila $numero. Se revirtió el lote completo. Revisa los datos y el correo.");
        }
    }
}

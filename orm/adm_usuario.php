<?php
namespace gamboamartin\facturacion\models;

use config\generales;
use gamboamartin\errores\errores;
use stdClass;

class adm_usuario extends \gamboamartin\administrador\models\adm_usuario
{
    /** Guarda la credencial en el mismo formato que verifica el inicio de sesión. */
    public function alta_bd(): array|stdClass
    {
        if (!isset($this->registro['password']) || !is_string($this->registro['password']) ||
            $this->registro['password'] === '') {
            return $this->error->error(mensaje: 'La contraseña es obligatoria', data: []);
        }
        $this->registro['password'] = password_hash($this->registro['password'], PASSWORD_ARGON2ID);
        return parent::alta_bd();
    }

    public function modifica_bd(array $registro, int $id, bool $reactiva = false): array|stdClass
    {
        if (array_key_exists('password', $registro)) {
            if (!is_string($registro['password'])) {
                return $this->error->error(mensaje: 'La contraseña debe ser texto', data: []);
            }
            if ($registro['password'] === '') {
                unset($registro['password']);
            } else {
                $actual = $this->registro(registro_id: $id, columnas_en_bruto: true, retorno_obj: true);
                if (errores::$error) {
                    return $actual;
                }
                // Compatibilidad con formularios anteriores que reenviaban el hash almacenado.
                $hash_actual = $actual->password ?? '';
                if (is_string($hash_actual) && (self::es_md5($hash_actual) || password_get_info($hash_actual)['algo'] !== null) &&
                    hash_equals($hash_actual, $registro['password'])) {
                    unset($registro['password']);
                } else {
                    $registro['password'] = password_hash($registro['password'], PASSWORD_ARGON2ID);
                }
            }
        }
        return parent::modifica_bd(registro: $registro, id: $id, reactiva: $reactiva);
    }

    public function valida_usuario_password(string $password, string $usuario, string $accion_header = '',
                                            string $seccion_header = ''): array
    {
        $filtro = [
            'adm_usuario.user' => $usuario,
            'adm_usuario.status' => 'activo',
        ];
        if ($usuario !== '' && $password !== '') {
            $resultado = $this->filtro_and(filtro: $filtro);
            if (!errores::$error && (int) $resultado->n_registros === 1) {
                $registro = $resultado->registros[0];
                $id = (int) ($registro['adm_usuario_id'] ?? 0);
                $grupo_id = (int) ($registro['adm_grupo_id'] ?? 0);
                if ($id <= 0 || $grupo_id <= 0) {
                    return $this->error->error(mensaje: 'Error al validar usuario y pass', data: [],
                        seccion_header: $seccion_header, accion_header: $accion_header);
                }
                $hash = (string) ($registro['adm_usuario_password'] ?? '');
                unset($registro['adm_usuario_password']);
                if (password_verify($password, $hash)) {
                    return $registro;
                }
                $permite_texto = ((new generales())->encripta_md5 ?? true) === false;
                if (self::valida_password_anterior($password, $hash, $permite_texto)
                    && $this->actualiza_password_anterior($id, $hash, $password)) {
                    return $registro;
                }
            }
        }

        return $this->error->error(mensaje: 'Error al validar usuario y pass', data: [],
            seccion_header: $seccion_header, accion_header: $accion_header);
    }

    private static function es_md5(string $hash): bool
    {
        return preg_match('/\A[a-f0-9]{32}\z/i', $hash) === 1;
    }

    private static function valida_password_anterior(string $password, string $hash, bool $permite_texto): bool
    {
        if (self::es_md5($hash)) {
            return hash_equals(strtolower($hash), md5($password));
        }

        return $permite_texto && $hash !== '' && !str_starts_with($hash, '$')
            && hash_equals($hash, $password);
    }

    private function actualiza_password_anterior(int $id, string $anterior, string $password): bool
    {
        // Evita reemplazar un cambio de contraseña o de estado concurrente.
        $consulta = $this->link->prepare("UPDATE adm_usuario SET password = :nuevo
            WHERE id = :id AND status = 'activo' AND CAST(password AS BINARY) = CAST(:anterior AS BINARY)");

        return $consulta !== false && $consulta->execute([
            'nuevo' => password_hash($password, PASSWORD_ARGON2ID),
            'id' => $id,
            'anterior' => $anterior,
        ]) && $consulta->rowCount() === 1;
    }

    public function valida_telefono(int $registro_id): array
    {
        $this->registro_id = $registro_id;

        $filtro = [
            'adm_usuario.id' => $registro_id,
            'adm_usuario.status' => 'activo',
            'adm_grupo.status' => 'activo',
        ];

        $columnas = [
            'adm_usuario_id',
            'adm_usuario_user',
            'adm_usuario_email',
            'adm_usuario_telefono',
            'adm_usuario_codigo_pais',
            'adm_usuario_estatus_telefono',
            'adm_usuario_nombre',
            'adm_usuario_ap',
            'adm_usuario_am',
            'adm_usuario_adm_grupo_id',
            'adm_grupo_id',
            'adm_grupo_descripcion',
            'adm_grupo_codigo',
            'adm_grupo_codigo_bis',
            'adm_grupo_alias',
            'adm_grupo_root',
            'adm_grupo_status',
        ];

        $rs = $this->filtro_and(
            columnas: $columnas,
            filtro: $filtro
        );

        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener usuario administrador',
                data: $rs
            );
        }

        if ((int)$rs->n_registros === 0) {
            return $this->error->error(
                mensaje: 'El usuario no existe o no está activo en el sistema',
                data: $registro_id
            );
        }

        $usuario = $rs->registros[0];

        if (($usuario['adm_usuario_estatus_telefono'] ?? '') === 'validado') {
            return $this->error->error(
                mensaje: 'El telefono ya fue validado',
                data: []
            );
        }

        $telefono = $usuario['adm_usuario_telefono'] ?? '';
        $codigo_pais = $usuario['adm_usuario_codigo_pais'] ?? '52';

        if ($telefono === '' || $telefono === '1000000000') {
            return $this->error->error(
                mensaje: 'Error telefono no valido',
                data: $telefono
            );
        }

        if ($codigo_pais === '') {
            $codigo_pais = '52';
        }

        $telefono_whatsapp = $this->telefono_whatsapp(
            telefono: $telefono,
            codigo_pais: $codigo_pais
        );

        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al normalizar telefono para WhatsApp',
                data: $telefono_whatsapp
            );
        }

        $url = $this->genera_link_validacion_telefono(
            telefono: $telefono,
            registro_id: $registro_id,
            data: $usuario
        );

        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener url',
                data: $url
            );
        }

        $nombre = trim(
            ($usuario['adm_usuario_nombre'] ?? '') . ' ' .
            ($usuario['adm_usuario_ap'] ?? '') . ' ' .
            ($usuario['adm_usuario_am'] ?? '')
        );

        if ($nombre === '') {
            $nombre = $usuario['adm_usuario_user'] ?? '';
        }

        return [
            'adm_usuario_id' => $registro_id,
            'nombre' => $nombre,
            'url_validacion' => $url,
            'codigo_pais' => $codigo_pais,
            'telefono' => $telefono_whatsapp,
            'telefono_original' => $telefono,
            'estatus_telefono' => $usuario['adm_usuario_estatus_telefono'] ?? '',
            'adm_grupo_id' => (int)($usuario['adm_usuario_adm_grupo_id'] ?? 0),
            'grupo_descripcion' => $usuario['adm_grupo_descripcion'] ?? '',
            'grupo_codigo' => $usuario['adm_grupo_codigo'] ?? '',
            'grupo_codigo_bis' => $usuario['adm_grupo_codigo_bis'] ?? '',
            'grupo_alias' => $usuario['adm_grupo_alias'] ?? '',
            'grupo_root' => $usuario['adm_grupo_root'] ?? '',
        ];
    }

    public function modifica_telefono(int $adm_usuario_id, string $telefono, string $codigo_pais): array|stdClass
    {
        $telefono = $this->limpia_telefono(telefono: $telefono);
        $codigo_pais = $this->limpia_telefono(telefono: $codigo_pais);

        if ($adm_usuario_id <= 0) {
            return $this->error->error(
                mensaje: 'Error adm_usuario_id es requerido',
                data: $adm_usuario_id
            );
        }

        if ($telefono === '') {
            return $this->error->error(
                mensaje: 'Error telefono esta vacio',
                data: $telefono
            );
        }

        if ($codigo_pais === '') {
            return $this->error->error(
                mensaje: 'Error codigo_pais esta vacio',
                data: $codigo_pais
            );
        }

        $telefono_nacional = $this->telefono_nacional(telefono: $telefono);

        $consulta = "UPDATE adm_usuario SET ";
        $consulta .= " telefono = '{$telefono_nacional}', ";
        $consulta .= " codigo_pais = '{$codigo_pais}', ";
        $consulta .= " estatus_telefono = 'no validado', ";
        $consulta .= " fecha_token_telefono = NULL, ";
        $consulta .= " token_telefono = NULL ";
        $consulta .= " WHERE id = {$adm_usuario_id}";

        $rs = $this->ejecuta_sql($consulta);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al modificar telefono de usuario',
                data: $rs
            );
        }

        return $rs;
    }

    public function telefono_whatsapp(string $telefono, string $codigo_pais): string|array
    {
        $telefono = $this->limpia_telefono(telefono: $telefono);
        $codigo_pais = $this->limpia_telefono(telefono: $codigo_pais);

        if ($telefono === '') {
            return $this->error->error(
                mensaje: 'Error telefono esta vacio',
                data: $telefono
            );
        }

        if ($codigo_pais === '') {
            return $this->error->error(
                mensaje: 'Error codigo_pais esta vacio',
                data: $codigo_pais
            );
        }

        $telefono_nacional = $this->telefono_nacional(telefono: $telefono);

        return $codigo_pais . $telefono_nacional;
    }

  
    private function limpia_telefono(string $telefono): string
    {
        return preg_replace('/\D+/', '', $telefono);
    }

    private function telefono_nacional(string $telefono): string
    {
        if (strlen($telefono) > 10) {
            return substr($telefono, -10);
        }

        return $telefono;
    }

    public function genera_link_validacion_telefono(string $telefono, int $registro_id, array $data)
    {
        $token = $this->get_codigo_aleatorio(longitud: 16);
        $fecha_token_validacion = date('Y-m-d H:i:s');

        $url_validacion = (new \config\generales())->url_base;
        $url_validacion .= "api/valida_telefono_adm_usuario.php?telefono={$telefono}&token={$token}";

        $rs = $this->actualiza_info_token_telefono(
            registro_id: $registro_id,
            token: $token,
            fecha_token: $fecha_token_validacion
        );

        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al actualizar token de telefono en adm_usuario',
                data: $rs
            );
        }

        return $url_validacion;
    }


    private function actualiza_info_token_telefono(int $registro_id, string $token, string $fecha_token)
    {
        $consulta = "UPDATE adm_usuario SET ";
        $consulta .= " adm_usuario.token_telefono = '{$token}', ";
        $consulta .= " adm_usuario.fecha_token_telefono = '{$fecha_token}' ";
        $consulta .= " WHERE adm_usuario.id = {$registro_id}";

        $rs = $this->ejecuta_sql($consulta);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al modificar token de telefono en adm_usuario',
                data: $rs
            );
        }

        return $rs;
    }


    public function valida_token_telefono(int $adm_usuario_id)
    {
        $rs = $this->actualiza_telefono_validado(registro_id: $adm_usuario_id);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al validar telefono del usuario',
                data: $rs
            );
        }

        return $rs;
    }


    private function actualiza_telefono_validado(int $registro_id)
    {
        $consulta = "UPDATE adm_usuario SET ";
        $consulta .= " adm_usuario.estatus_telefono = 'validado', ";
        $consulta .= " adm_usuario.token_telefono = '', ";
        $consulta .= " adm_usuario.fecha_token_telefono = NULL ";
        $consulta .= " WHERE adm_usuario.id = {$registro_id}";

        $rs = $this->ejecuta_sql($consulta);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al modificar validacion de telefono en adm_usuario',
                data: $rs
            );
        }

        return $rs;
    }
}
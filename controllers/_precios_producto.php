<?php
namespace gamboamartin\facturacion\controllers;

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\com_precio_producto_vigencia;
use gamboamartin\facturacion\models\_precio_producto_vigente;
use PDO;
use Throwable;

/** Acciones de configuración de precios; no modifican comprobantes emitidos. */
trait _precios_producto
{
    public array $precio_contexto = [];
    public array $precio_formulario = [];
    public string $precio_csrf_token = '';
    public string $link_aplicar_precio_bd = '';
    public string $button_volver_producto = '';
    public bool $puede_aplicar_precio = false;
    public bool $puede_desactivar_precio = false;
    public string $precio_error = '';

    private function precio_puede(string $accion): bool
    {
        $id = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) return false;
        $sql = "SELECT COUNT(*) FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id
            JOIN adm_accion_grupo p ON p.adm_grupo_id=g.id JOIN adm_accion a ON a.id=p.adm_accion_id
            JOIN adm_seccion s ON s.id=a.adm_seccion_id
            WHERE u.id=? AND u.status='activo' AND g.status='activo' AND p.status='activo'
            AND a.status='activo' AND a.seguridad='activo' AND s.status='activo'
            AND s.descripcion='com_producto' AND a.descripcion=?";
        $q = $this->link->prepare($sql);
        $q->execute([$id, $accion]);
        return (int)$q->fetchColumn() === 1;
    }

    private function precio_url(string $accion, array $extra = []): string
    {
        $query = ['seccion'=>'com_producto', 'accion'=>$accion, 'registro_id'=>$this->registro_id];
        if (isset($_GET['session_id'])) $query['session_id'] = (string)$_GET['session_id'];
        if (isset($_GET['adm_menu_id'])) $query['adm_menu_id'] = (string)$_GET['adm_menu_id'];
        return 'index.php?'.http_build_query(array_merge($query, $extra));
    }

    private function precio_denegado(): array
    {
        http_response_code(403);
        return $this->errores->error(mensaje:'No tienes permiso para administrar precios por producto.', data:[]);
    }

    public function aplicar_precio(bool $header, bool $ws = false): array|\stdClass
    {
        if (!$this->precio_puede('aplicar_precio')) return $this->precio_denegado();
        try {
            $q = $this->link->prepare('SELECT id,codigo,descripcion,precio AS precio_base FROM com_producto WHERE id=?');
            $q->execute([$this->registro_id]);
            $producto = $q->fetch(PDO::FETCH_ASSOC);
            if (!$producto) return $this->errores->error(mensaje:'El producto no existe.', data:[]);
            $clientes = $this->link->query("SELECT id,razon_social,rfc FROM com_cliente WHERE status='activo' ORDER BY razon_social,id")->fetchAll(PDO::FETCH_ASSOC);
            $this->puede_aplicar_precio = $this->precio_puede('aplicar_precio_bd');
            $this->puede_desactivar_precio = $this->precio_puede('desactivar_precio_bd');
            if (!isset($_SESSION['precio_csrf_token']) || !is_string($_SESSION['precio_csrf_token'])) {
                $_SESSION['precio_csrf_token'] = bin2hex(random_bytes(32));
            }
            $flash = $_SESSION['precio_producto_feedback'][$this->registro_id] ?? null;
            if (is_array($flash)) {
                $this->precio_formulario = $flash['formulario'];
                $this->precio_error = $flash['mensaje'];
                unset($_SESSION['precio_producto_feedback'][$this->registro_id]);
            }
            $this->precio_csrf_token = $_SESSION['precio_csrf_token'];
            $this->link_aplicar_precio_bd = $this->precio_url('aplicar_precio_bd');
            if ($this->precio_puede('modifica')) {
                $this->button_volver_producto = '<a class="btn btn-default" href="'.htmlspecialchars($this->precio_url('modifica'), ENT_QUOTES, 'UTF-8').'">Volver al producto</a>';
            }
            $filas = (new com_precio_producto_vigencia($this->link))->historial_producto($this->registro_id);
            if (errores::$error) return $filas;
            $nombres = array_column($clientes, 'razon_social', 'id');
            $hoy = _precio_producto_vigente::fecha_actual();
            $historial = [];
            foreach ($filas as $fila) {
                $fila['ambito'] = $fila['com_cliente_id'] === null ? 'global' : 'cliente';
                $fila['cliente_nombre'] = $fila['com_cliente_id'] === null ? '' : ($nombres[$fila['com_cliente_id']] ?? 'Cliente #'.$fila['com_cliente_id']);
                $fila['estado'] = $fila['status'] !== 'activo' ? 'inactivo' : ($fila['vigente_desde'] > $hoy ? 'programado' : (($fila['vigente_hasta'] !== null && $fila['vigente_hasta'] < $hoy) ? 'vencido' : 'vigente'));
                $fila['url_desactivar'] = $this->puede_desactivar_precio && $fila['status'] === 'activo'
                    ? $this->precio_url('desactivar_precio_bd', ['precio_id'=>$fila['id']]) : '';
                $historial[] = $fila;
            }
            $this->precio_contexto = ['producto'=>$producto, 'clientes'=>$clientes, 'historial'=>$historial];
            $this->precio_formulario = array_replace(['ambito'=>'global','com_cliente_id'=>'','precio'=>'','vigente_desde'=>$hoy,'vigente_hasta'=>''], $this->precio_formulario);
            return (object)['producto'=>$producto];
        } catch (Throwable $e) {
            return $this->errores->error(mensaje:'No se pudo consultar la configuración de precios.', data:[]);
        }
    }

    private function precio_post_valido(string $accion): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $this->precio_puede($accion)
            && is_string($_POST['precio_csrf_token'] ?? null) && is_string($_SESSION['precio_csrf_token'] ?? null)
            && hash_equals($_SESSION['precio_csrf_token'], $_POST['precio_csrf_token']);
    }

    private function precio_error_formulario(array $resultado, bool $header, bool $ws): array
    {
        if ($header && !$ws) {
            $form = [];
            foreach (['ambito','com_cliente_id','precio','vigente_desde','vigente_hasta'] as $key) {
                if (is_scalar($_POST[$key] ?? null)) $form[$key] = (string)$_POST[$key];
            }
            $message = $resultado['mensaje_limpio'] ?? 'No se pudo guardar el precio. Revisa los datos.';
            if (!is_string($message) || str_contains($message, 'SQLSTATE')) $message = 'No se pudo guardar el precio. Revisa los datos e inténtalo de nuevo.';
            $_SESSION['precio_producto_feedback'][$this->registro_id] = ['formulario'=>$form,'mensaje'=>$message];
            errores::$error = false;
            header('Location: '.$this->precio_url('aplicar_precio'), true, 303);
            exit;
        }
        return $resultado;
    }

    public function aplicar_precio_bd(bool $header, bool $ws = false): array|\stdClass
    {
        if (!$this->precio_post_valido('aplicar_precio_bd')) return $this->precio_denegado();
        $ambito = $_POST['ambito'] ?? '';
        $cliente = $_POST['com_cliente_id'] ?? '';
        if (!is_string($ambito) || !in_array($ambito, ['global','cliente'], true)
            || ($ambito === 'global' && $cliente !== '')
            || ($ambito === 'cliente' && (!is_scalar($cliente) || !filter_var($cliente, FILTER_VALIDATE_INT) || (int)$cliente < 1))) {
            return $this->precio_error_formulario($this->errores->error(mensaje:'Selecciona un alcance válido y el cliente correspondiente.', data:[]), $header, $ws);
        }
        $row = ['com_producto_id'=>$this->registro_id, 'com_cliente_id'=>$ambito === 'global' ? null : (int)$cliente,
            'precio'=>$_POST['precio'] ?? '', 'vigente_desde'=>$_POST['vigente_desde'] ?? '',
            'vigente_hasta'=>($_POST['vigente_hasta'] ?? '') === '' ? null : $_POST['vigente_hasta'],
            'usuario_id'=>(int)$_SESSION['usuario_id']];
        $resultado = (new com_precio_producto_vigencia($this->link))->aplicar($row);
        if (errores::$error) return $this->precio_error_formulario($resultado, $header, $ws);
        if ($header && !$ws) { header('Location: '.$this->precio_url('aplicar_precio', ['mensaje'=>'Precio programado correctamente','tipo_mensaje'=>'exito']), true, 303); exit; }
        return $resultado;
    }

    public function desactivar_precio_bd(bool $header, bool $ws = false): array|\stdClass
    {
        if (!$this->precio_post_valido('desactivar_precio_bd')) return $this->precio_denegado();
        $id = filter_var($_GET['precio_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) return $this->errores->error(mensaje:'La configuración de precio no es válida.', data:[]);
        $resultado = (new com_precio_producto_vigencia($this->link))->desactivar($id, $this->registro_id, (int)$_SESSION['usuario_id']);
        if (errores::$error) return $this->precio_error_formulario($resultado, $header, $ws);
        if ($header && !$ws) { header('Location: '.$this->precio_url('aplicar_precio', ['mensaje'=>'Precio desactivado; historial conservado','tipo_mensaje'=>'exito']), true, 303); exit; }
        return $resultado;
    }
}

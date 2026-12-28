<?php
namespace base_movil\v1\proyectos\aguaban;

use base_movil\v1\src\proyecto;
use gamboamartin\facturacion\models\aguaban_punto_medicion;

/**
 * Proyecto `aguaban`. Se activa en el servidor de Aguaban con
 * base_movil_proyecto = 'aguaban' en config/generales.php.
 *
 * Flujo de entrada:
 * 1. dispositivo_bloqueado: Validación de hardware (UUID / WireGuard) previa al login.
 * 2. login: Formulario con el diseño de la propuesta (logo, tarjeta, estilos de marca).
 * 3. home: Inicio operacional con navegación a captura OCR y sincronización.
 * 4. captura_lectura: Formulario offline/online con componente OcrCameraField.
 * 5. captura_cisterna_pozo: Registro de niveles de cisternas por turno y lecturas de pozos.
 * 6. sincronizacion: Resumen de corte diario y envío de lote acumulado en SQLite hacia MySQL.
 */
class pantallas extends proyecto
{
    public function pantallas(): array
    {
        return array(
            'dispositivo_bloqueado' => 'pantalla_dispositivo_bloqueado',
            'login' => 'pantalla_login',
            'home' => 'pantalla_home',
            'captura_lectura' => 'pantalla_captura_lectura',
            'captura_cisterna_pozo' => 'pantalla_captura_cisterna_pozo',
            'sincronizacion' => 'pantalla_sincronizacion',
            'puntos_medicion' => 'pantalla_puntos_medicion',
        );
    }

    public function pantallas_offline(): array
    {
        return array('home', 'captura_lectura', 'captura_cisterna_pozo', 'sincronizacion');
    }

    /**
     * Pantallas accesibles sin token JWT / sesión activa en el sistema.
     * Permite la aduana de hardware previa y el formulario de login.
     */
    public function pantallas_publicas(): array
    {
        return array('dispositivo_bloqueado', 'login');
    }

    /**
     * Retorna la UI Server-Driven para dispositivos no autorizados o en espera.
     * Muestra el UUID generado y la IP asignada del túnel WireGuard.
     */
    public function construye_dispositivo_bloqueado(string $uuid = '', string $ip_tunel = '', string $mensaje = ''): array
    {
        return $this->pantalla_dispositivo_bloqueado($uuid, $ip_tunel, $mensaje);
    }

    public function construye_login(string $usuario_asignado = ''): array
    {
        return $this->pantalla_login($usuario_asignado);
    }

    public function construye_home(string $usuario_activo = ''): array
    {
        return $this->pantalla_home($usuario_activo);
    }

    public function construye_captura_lectura(): array
    {
        return $this->pantalla_captura_lectura();
    }

    public function construye_captura_cisterna_pozo(): array
    {
        return $this->pantalla_captura_cisterna_pozo();
    }

    public function construye_sincronizacion(): array
    {
        return $this->pantalla_sincronizacion();
    }

    protected function pantalla_dispositivo_bloqueado(string $uuid = '', string $ip_tunel = '', string $mensaje = ''): array
    {
        $alerta = $mensaje !== '' ? $mensaje : 'Este equipo requiere autorización del supervisor en sistema central para operar.';

        return array(
            'screenId' => 'dispositivo_bloqueado',
            'title' => '',
            'ttl' => 0,
            'components' => array(
                array(
                    'type' => 'Image',
                    'id' => 'img-bloqueo-logo',
                    'source' => 'logo',
                    'height' => 64,
                    'width' => 84,
                    'accessibilityLabel' => 'Logotipo de Aguaban',
                    'style' => array('alignSelf' => 'center', 'marginTop' => 20, 'marginBottom' => 16),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-bloqueo-eyebrow',
                    'content' => 'SEGURIDAD DE ACCESO',
                    'style' => array(
                        'fontSize' => 10,
                        'fontWeight' => 'bold',
                        'letterSpacing' => 2,
                        'textAlign' => 'center',
                        'color' => '#1679B8',
                        'dark' => array('color' => '#5AAEC8'),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-bloqueo-titulo',
                    'content' => 'Equipo no autorizado',
                    'style' => array(
                        'fontSize' => 24,
                        'fontWeight' => 'bold',
                        'letterSpacing' => -0.8,
                        'textAlign' => 'center',
                        'color' => '#0A3156',
                        'marginTop' => 8,
                        'dark' => array('color' => '#F5F5F5'),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-bloqueo-descripcion',
                    'content' => $alerta,
                    'style' => array(
                        'fontSize' => 13,
                        'lineHeight' => 20,
                        'textAlign' => 'center',
                        'color' => '#708391',
                        'marginTop' => 8,
                        'marginBottom' => 20,
                        'dark' => array('color' => '#B3B3B3'),
                    ),
                ),
                array(
                    'type' => 'Container',
                    'id' => 'cnt-bloqueo-tarjeta',
                    'style' => array(
                        'backgroundColor' => '#FFFFFF',
                        'borderWidth' => 1,
                        'borderColor' => '#E0E9EE',
                        'borderRadius' => 16,
                        'padding' => 16,
                        'gap' => 12,
                        'dark' => array('backgroundColor' => '#1E1E1E', 'borderColor' => '#2E3A44'),
                    ),
                    'children' => array(
                        array(
                            'type' => 'DeviceStatus',
                            'id' => 'estado-hardware-bloqueo',
                            'items' => array('network', 'gps'),
                            'layout' => 'list',
                        ),
                        array(
                            'type' => 'Form',
                            'id' => 'form-bloqueo',
                            'style' => array('gap' => 12),
                            'children' => array(
                                array(
                                    'type' => 'Input',
                                    'id' => 'in-bloqueo-uuid',
                                    'name' => 'uuid',
                                    'inputType' => 'text',
                                    'label' => 'UUID del Dispositivo',
                                    'value' => (string)$uuid,
                                    'readOnly' => true,
                                    'disabled' => true,
                                    'editable' => false,
                                    'copyable' => true,
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Input',
                                    'id' => 'in-bloqueo-ip',
                                    'name' => 'ip_tunel',
                                    'inputType' => 'text',
                                    'label' => 'IP WireGuard',
                                    'value' => (string)$ip_tunel,
                                    'readOnly' => true,
                                    'disabled' => true,
                                    'editable' => false,
                                    'copyable' => true,
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Button',
                                    'id' => 'btn-reintentar-bloqueo',
                                    'label' => 'Comprobar Autorización',
                                    'style' => $this->estilo_boton(),
                                    'action' => array(
                                        'type' => 'SUBMIT',
                                        'method' => 'valida_dispositivo',
                                        'values' => array(
                                            'uuid' => (string)$uuid,
                                            'ip_tunel' => (string)$ip_tunel,
                                        ),
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-bloqueo-pie',
                    'content' => 'PROPORCIONA ESTOS DATOS A TU SUPERVISOR',
                    'style' => array(
                        'fontSize' => 9,
                        'letterSpacing' => 1.1,
                        'textAlign' => 'center',
                        'color' => '#A2B2BB',
                        'marginTop' => 24,
                        'dark' => array('color' => '#6B7A84'),
                    ),
                ),
            ),
        );
    }

    protected function pantalla_login(string $usuario_asignado = ''): array
    {
        $usuario = $usuario_asignado;

        return array(
            'screenId' => 'login',
            'title' => '',
            'ttl' => 0,
            'components' => array(
                // 1. Header de barra horizontal: Logo a la izquierda y ACTIVACIÓN SEGURA a la derecha
                array(
                    'type' => 'Container',
                    'id' => 'cnt-login-header',
                    'style' => array(
                        'flexDirection' => 'row',
                        'justifyContent' => 'space-between',
                        'alignItems' => 'center',
                        'width' => '100%',
                        'marginBottom' => 24,
                    ),
                    'children' => array(
                        array(
                            'type' => 'Image',
                            'id' => 'img-login-logo',
                            'source' => 'logo',
                            'width' => 105,
                            'height' => 56,
                            'accessibilityLabel' => 'Logotipo de Aguaban',
                        ),
                        array(
                            'type' => 'Text',
                            'id' => 'txt-login-header-activacion',
                            'content' => 'ACTIVACIÓN SEGURA',
                            'style' => array(
                                'fontSize' => 11,
                                'fontWeight' => '800',
                                'color' => '#0A3156',
                                'letterSpacing' => 1.2,
                                'dark' => array('color' => '#F4F7FA'),
                            ),
                        ),
                    ),
                ),
                // 2. Título y Descripción
                array(
                    'type' => 'Text',
                    'id' => 'txt-login-titulo',
                    'content' => 'Inicia sesión',
                    'style' => array(
                        'fontSize' => 27,
                        'fontWeight' => '800',
                        'letterSpacing' => -0.8,
                        'color' => '#0A3156',
                        'marginBottom' => 8,
                        'dark' => array('color' => '#F4F7FA'),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-login-descripcion',
                    'content' => 'Accede con la cuenta asignada a este dispositivo.',
                    'style' => array(
                        'fontSize' => 14,
                        'lineHeight' => 20,
                        'color' => '#708391',
                        'marginBottom' => 24,
                        'dark' => array('color' => '#A2B2BB'),
                    ),
                ),
                // 3. Formulario de Inicio de Sesión
                array(
                    'type' => 'Form',
                    'id' => 'form-login',
                    'style' => array('gap' => 12),
                    'children' => array(
                        array(
                            'type' => 'Input',
                            'id' => 'in-login-usuario',
                            'name' => 'usuario',
                            'label' => 'Usuario',
                            'inputType' => 'text',
                            'value' => $usuario,
                            'placeholder' => 'Ingresa tu usuario',
                            'required' => true,
                            'style' => array(
                                'borderColor' => '#E0E9EE',
                                'borderRadius' => 12,
                                'minHeight' => 52,
                                'borderWidth' => 1,
                                'padding' => 14,
                                'fontSize' => 14,
                                'color' => '#0A3156',
                                'backgroundColor' => '#FFFFFF',
                                'dark' => array(
                                    'borderColor' => '#334155',
                                    'backgroundColor' => '#1E293B',
                                    'color' => '#F4F7FA',
                                ),
                            ),
                        ),
                        array(
                            'type' => 'Input',
                            'id' => 'in-login-password',
                            'name' => 'password',
                            'label' => 'Contraseña',
                            'inputType' => 'password',
                            'required' => true,
                            'placeholder' => 'Ingresa tu contraseña',
                            'revealable' => true,
                            'style' => array(
                                'borderColor' => '#E0E9EE',
                                'borderRadius' => 12,
                                'minHeight' => 52,
                                'borderWidth' => 1,
                                'padding' => 14,
                                'fontSize' => 14,
                                'color' => '#0A3156',
                                'backgroundColor' => '#FFFFFF',
                                'dark' => array(
                                    'borderColor' => '#334155',
                                    'backgroundColor' => '#1E293B',
                                    'color' => '#F4F7FA',
                                ),
                            ),
                        ),
                        array(
                            'type' => 'Button',
                            'id' => 'btn-login',
                            'label' => 'Iniciar sesión',
                            'style' => array(
                                'backgroundColor' => '#14527F',
                                'color' => '#FFFFFF',
                                'minHeight' => 52,
                                'borderRadius' => 12,
                                'fontWeight' => '800',
                                'fontSize' => 15,
                                'textAlign' => 'center',
                                'justifyContent' => 'center',
                                'alignItems' => 'center',
                                'marginTop' => 8,
                                'dark' => array('backgroundColor' => '#5AAEC8', 'color' => '#0A3156'),
                            ),
                            'action' => array('type' => 'SUBMIT', 'method' => 'login'),
                        ),
                    ),
                ),
            ),
        );
    }

    protected function pantalla_home(string $usuario_activo = ''): array
    {
        $usuario = $this->usuario_autenticado($usuario_activo);

        // Paleta visual del Home.
        $azul_oscuro = '#082D61';
        $azul_primario = '#087CCA';
        $blanco = '#FFFFFF';
        $gris_texto = '#64748B';
        $color_separador = '#6684A7';

        // Estilo compartido por los accesos rápidos del Home.
        $estilo_acceso = array(
            'backgroundColor' => $azul_primario,
            'color' => $blanco,
            'borderRadius' => 28,
            'minHeight' => 52,
            'paddingHorizontal' => 12,
            'paddingVertical' => 12,
            'fontSize' => 12,
            'fontWeight' => '700',
            'textAlign' => 'center',
            'justifyContent' => 'center',
            'alignItems' => 'center',
            'flex' => 1,
            'dark' => array(
                'backgroundColor' => '#146DA5',
                'color' => $blanco,
            ),
        );

        // Estilos compartidos por las opciones del menú.
        $estilo_menu_texto = array(
            'color' => $azul_oscuro,
            'fontSize' => 15,
            'fontWeight' => '600',
            'dark' => array('color' => '#F4F7FA'),
        );
        $estilo_menu_icono = array(
            'color' => $azul_oscuro,
            'fontSize' => 22,
            'dark' => array('color' => '#5AAEC8'),
        );

        return array(
            'screenId' => 'home',
            'title' => '',
            'ttl' => 60,
            'header' => array(
                'visible' => true,
                'style' => array(
                    'paddingHorizontal' => 16,
                    'paddingVertical' => 8,
                    'minHeight' => 76,
                ),
                'logo' => array(
                    'source' => 'logo',
                    'width' => 110,
                    'height' => 60,
                    'resizeMode' => 'contain',
                    'accessibilityLabel' => 'Logotipo de Aguaban',
                ),
                'menu' => array(
                    'icon' => 'menu-outline',
                    'iconSize' => 30,
                    'accessibilityLabel' => 'Abrir menú de operaciones',
                    'iconStyle' => $estilo_menu_icono,
                    'panelStyle' => array(
                        'backgroundColor' => $blanco,
                        'dark' => array('backgroundColor' => '#1E293B'),
                    ),
                    'items' => array(
                        array(
                            'id' => 'menu-home-inicio',
                            'label' => 'Inicio',
                            'icon' => 'home-outline',
                            'labelStyle' => $estilo_menu_texto,
                            'iconStyle' => $estilo_menu_icono,
                            'action' => array('type' => 'NAVIGATE', 'screenId' => 'home', 'reset' => true),
                        ),
                        array(
                            'id' => 'menu-home-operaciones',
                            'label' => 'Operaciones',
                            'icon' => 'briefcase-outline',
                            'labelStyle' => $estilo_menu_texto,
                            'iconStyle' => $estilo_menu_icono,
                            'children' => array(
                            array(
                                'id' => 'menu-home-puntos-medicion',
                                'label' => 'Puntos de medición',
                                'icon' => 'location-outline',
                                'labelStyle' => $estilo_menu_texto,
                                'iconStyle' => $estilo_menu_icono,
                                'action' => array(
                                    'type' => 'NAVIGATE',
                                    'screenId' => 'puntos_medicion',
                                ),
                            ),
                                array(
                                    'id' => 'menu-home-medidores',
                                    'label' => 'Medidores',
                                    'icon' => 'speedometer-outline',
                                    'labelStyle' => $estilo_menu_texto,
                                    'iconStyle' => $estilo_menu_icono,
                                    'disabled' => true,
                                ),
                                array(
                                    'id' => 'menu-home-lectura',
                                    'label' => 'Capturar lectura',
                                    'icon' => 'reader-outline',
                                    'labelStyle' => $estilo_menu_texto,
                                    'iconStyle' => $estilo_menu_icono,
                                    'action' => array('type' => 'NAVIGATE', 'screenId' => 'captura_lectura'),
                                ),
                                array(
                                    'id' => 'menu-home-cisterna-pozo',
                                    'label' => 'Cisterna / Pozo',
                                    'icon' => 'water-outline',
                                    'labelStyle' => $estilo_menu_texto,
                                    'iconStyle' => $estilo_menu_icono,
                                    'action' => array('type' => 'NAVIGATE', 'screenId' => 'captura_cisterna_pozo'),
                                ),
                            ),
                        ),
                        array(
                            'id' => 'menu-home-reportes',
                            'label' => 'Reportes',
                            'icon' => 'bar-chart-outline',
                            'labelStyle' => $estilo_menu_texto,
                            'iconStyle' => $estilo_menu_icono,
                            'disabled' => true,
                        ),
                        array(
                            'id' => 'menu-home-sincronizacion',
                            'label' => 'Sincronización',
                            'icon' => 'sync-outline',
                            'labelStyle' => $estilo_menu_texto,
                            'iconStyle' => $estilo_menu_icono,
                            'action' => array('type' => 'NAVIGATE', 'screenId' => 'sincronizacion'),
                        ),
                        array(
                            'id' => 'menu-home-logout',
                            'label' => 'Cerrar sesión',
                            'icon' => 'log-out-outline',
                            'labelStyle' => array('color' => '#B42318', 'fontSize' => 15, 'fontWeight' => '600', 'dark' => array('color' => '#FCA5A5')),
                            'iconStyle' => array('color' => '#B42318', 'fontSize' => 22, 'dark' => array('color' => '#FCA5A5')),
                            'action' => array('type' => 'LOGOUT'),
                        ),
                    ),
                ),
            ),
            'components' => array(

                // 1. Saludo y operador autenticado.
                array(
                    'type' => 'Container',
                    'id' => 'card-sesion-usuario',
                    'style' => array(
                        'gap' => 4,
                        'marginBottom' => 24,
                    ),
                    'children' => array(
                        array(
                            'type' => 'Text',
                            'id' => 'txt-home-titulo',
                            'content' => 'HOLA, ' . mb_strtoupper($usuario, 'UTF-8'),
                            'style' => array(
                                'fontSize' => 26,
                                'fontWeight' => '800',
                                'color' => $azul_oscuro,
                                'letterSpacing' => -0.5,
                                'dark' => array(
                                    'color' => '#F4F7FA',
                                ),
                            ),
                        ),
                        array(
                            'type' => 'Text',
                            'id' => 'lbl-sesion-usuario',
                            'content' => 'OPERADOR ACTIVO',
                            'style' => array(
                                'fontSize' => 11,
                                'fontWeight' => '600',
                                'letterSpacing' => 1,
                                'color' => $gris_texto,
                                'dark' => array(
                                    'color' => '#94A3B8',
                                ),
                            ),
                        ),
                    ),
                ),

                // 2. Accesos rápidos.
                array(
                    'type' => 'Container',
                    'id' => 'cnt-home-acciones',
                    'style' => array(
                        'flexDirection' => 'row',
                        'alignItems' => 'center',
                        'justifyContent' => 'center',
                        'width' => '100%',
                        'gap' => 10,
                        'marginBottom' => 24,
                    ),
                    'children' => array(
                        array(
                            'type' => 'Button',
                            'id' => 'btn-home-captura-ocr',
                            'label' => 'LECTURA',
                            'style' => $estilo_acceso,
                            'action' => array(
                                'type' => 'NAVIGATE',
                                'screenId' => 'captura_lectura',
                            ),
                        ),
                        array(
                            'type' => 'Button',
                            'id' => 'btn-home-cisterna-pozo',
                            'label' => 'CISTERNA / POZO',
                            'style' => $estilo_acceso,
                            'action' => array(
                                'type' => 'NAVIGATE',
                                'screenId' => 'captura_cisterna_pozo',
                            ),
                        ),
                    ),
                ),

                // 3. Tarjeta dinámica de avance diario.
                array(
                    'type' => 'AguabanResumenDia',
                    'id' => 'resumen-avance-dia',
                    'props' => array(
                        'version' => 1,
                        'titulo' => 'AVANCE DEL DÍA',
                        'mostrarFecha' => true,
                        'origen' => 'sqlite',

                        // El backend define los indicadores,
                        // sus etiquetas y su orden.
                        'metricas' => array(
                            array(
                                'key' => 'lecturas_hoy',
                                'label' => 'Lecturas realizadas:',
                            ),
                            array(
                                'key' => 'cisternas_hoy',
                                'label' => 'Cisternas visitadas:',
                            ),
                            array(
                                'key' => 'pozos_hoy',
                                'label' => 'Pozos visitados:',
                            ),
                            array(
                                'key' => 'pendientes_sync',
                                'label' => 'Lecturas pendientes:',
                            ),
                            array(
                                'key' => 'evidencias_pendientes_sync',
                                'label' => 'Evidencias pendientes:',
                            ),
                        ),

                        // Información complementaria.
                        'nota' => 'Pendientes de envío de todas las jornadas.',

                        // Estilos internos de la tarjeta.
                        'estilos' => array(
                            'titulo' => array(
                                'color' => $blanco,
                                'fontSize' => 13,
                                'fontWeight' => '700',
                                'textAlign' => 'center',
                                'letterSpacing' => 0.5,
                                'marginBottom' => 6,
                            ),
                            'lista' => array(
                                'gap' => 8,
                            ),
                            'fila' => array(
                                'flexDirection' => 'row',
                                'alignItems' => 'center',
                                'justifyContent' => 'space-between',
                                'paddingVertical' => 8,
                                'gap' => 10,
                                'borderBottomWidth' => 0,
                            ),
                            'etiqueta' => array(
                                'color' => $blanco,
                                'fontSize' => 14,
                                'fontWeight' => '500',
                            ),
                            'valor' => array(
                                'color' => $blanco,
                                'fontSize' => 16,
                                'fontWeight' => '700',
                            ),
                            'valorPendiente' => array(
                                'color' => '#FFCC80',
                            ),
                            'valorOk' => array(
                                'color' => $blanco,
                            ),
                            'separador' => array(
                                'height' => 1,
                                'backgroundColor' => $color_separador,
                            ),
                            'estado' => array(
                                'color' => $blanco,
                                'fontSize' => 13,
                                'textAlign' => 'center',
                                'paddingVertical' => 16,
                            ),
                            'nota' => array(
                                'color' => '#D5E2F2',
                                'fontSize' => 11,
                                'lineHeight' => 16,
                                'textAlign' => 'center',
                                'marginTop' => 6,
                            ),
                        ),
                    ),

                    // Estilo exterior de la tarjeta.
                    'style' => array(
                        'backgroundColor' => $azul_oscuro,
                        'borderWidth' => 0,
                        'borderRadius' => 28,
                        'padding' => 20,
                        'gap' => 16,
                        'width' => '100%',
                        'maxWidth' => 360,
                        'alignSelf' => 'center',
                        'marginBottom' => 24,
                        'dark' => array(
                            'backgroundColor' => '#102D50',
                        ),
                    ),
                ),

                // 4. Acceso a sincronización.
                array(
                    'type' => 'Button',
                    'id' => 'btn-home-sincronizacion',
                    'label' => 'SINCRONIZACIÓN',
                    'style' => array(
                        'backgroundColor' => $azul_oscuro,
                        'color' => $blanco,
                        'borderRadius' => 28,
                        'minHeight' => 48,
                        'paddingHorizontal' => 24,
                        'paddingVertical' => 12,
                        'fontSize' => 12,
                        'fontWeight' => '700',
                        'textAlign' => 'center',
                        'justifyContent' => 'center',
                        'alignItems' => 'center',
                        'alignSelf' => 'center',
                        'marginBottom' => 20,
                        'dark' => array(
                            'backgroundColor' => '#146DA5',
                            'color' => $blanco,
                        ),
                    ),
                    'action' => array(
                        'type' => 'NAVIGATE',
                        'screenId' => 'sincronizacion',
                    ),
                ),
            ),
        );
    }

    protected function pantalla_captura_lectura(): array
    {
        return array(
            'screenId' => 'captura_lectura',
            'title' => 'Capturar Lectura',
            'ttl' => 300,
            'components' => array(
                $this->boton_regresar_home('btn-regresar-home-captura'),
                array(
                    'type' => 'Text',
                    'id' => 'txt-captura-titulo',
                    'content' => 'Captura de Lectura en Campo',
                    'style' => array(
                        'fontSize' => 22,
                        'fontWeight' => '800',
                        'color' => '#0A3156',
                        'marginBottom' => 6,
                        'dark' => array('color' => '#F4F7FA'),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-captura-subtitulo',
                    'content' => 'Escanea el medidor con la cámara OCR o ingresa los datos manualmente para guardar en el dispositivo.',
                    'style' => array(
                        'fontSize' => 13,
                        'lineHeight' => 19,
                        'color' => '#708391',
                        'marginBottom' => 16,
                        'dark' => array('color' => '#A2B2BB'),
                    ),
                ),
                array(
                    'type' => 'Container',
                    'id' => 'cnt-captura-tarjeta',
                    'style' => array(
                        'backgroundColor' => '#FFFFFF',
                        'borderWidth' => 1,
                        'borderColor' => '#E0E9EE',
                        'borderRadius' => 16,
                        'padding' => 16,
                        'dark' => array('backgroundColor' => '#1E1E1E', 'borderColor' => '#2E3A44'),
                    ),
                    'children' => array(
                        array(
                            'type' => 'Form',
                            'id' => 'form-captura-lectura',
                            'style' => array('gap' => 14),
                            'children' => array(
                                array(
                                    'type' => 'Input',
                                    'id' => 'in-captura-codigo-toma',
                                    'name' => 'codigo_toma',
                                    'label' => 'Punto de Medición *',
                                    'inputType' => 'text',
                                    'required' => true,
                                    'placeholder' => 'Ej: TOMA-001, MED GEN TORTUGAS o serie',
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Select',
                                    'id' => 'sel-captura-turno',
                                    'name' => 'turno',
                                    'label' => 'Turno *',
                                    'required' => true,
                                    'placeholder' => 'Selecciona un turno',
                                    'options' => $this->opciones_turno(),
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Input',
                                    'id' => 'in-captura-lectura-actual',
                                    'name' => 'lectura_actual',
                                    'inputType' => 'text',
                                    'label' => 'Lectura Medidor Aguaban (m³) *',
                                    'placeholder' => 'Lectura detectada o manual',
                                    'required' => true,
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Input',
                                    'id' => 'in-captura-lectura-cliente',
                                    'name' => 'lectura_cliente',
                                    'inputType' => 'text',
                                    'label' => 'Lectura Medidor Cliente (m³)',
                                    'placeholder' => 'Opcional: lectura del medidor cliente',
                                    'required' => false,
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'OcrCameraField',
                                    'id' => 'ocr-captura-medidor',
                                    'label' => 'Escanear Medidor con Cámara',
                                    'props' => array(
                                        'label' => 'Escanear Medidor con Cámara',
                                        'campoLecturaActual' => 'lectura_actual',
                                        'campoFotoUri' => 'foto_uri',
                                        'campoMetodoCaptura' => 'metodo_captura',
                                        'campoConfianzaOcr' => 'confianza_ocr',
                                    ),
                                ),
                                array(
                                    'type' => 'Button',
                                    'id' => 'btn-guardar-lectura-offline',
                                    'label' => 'Guardar en Dispositivo',
                                    'style' => $this->estilo_boton(),
                                    'action' => array(
                                        'type' => 'SUBMIT',
                                        'method' => 'guardar_lectura_offline',
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        );
    }

    protected function pantalla_captura_cisterna_pozo(): array
    {
        return array(
            'screenId' => 'captura_cisterna_pozo',
            'title' => 'Capturar Cisterna / Pozo',
            'ttl' => 300,
            'components' => array(
                $this->boton_regresar_home('btn-regresar-home-cisterna-pozo'),
                array(
                    'type' => 'Text',
                    'id' => 'txt-cisterna-pozo-titulo',
                    'content' => 'Registro de Niveles y Pozos',
                    'style' => array(
                        'fontSize' => 22,
                        'fontWeight' => '800',
                        'color' => '#0A3156',
                        'marginBottom' => 6,
                        'dark' => array('color' => '#F4F7FA'),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-cisterna-pozo-subtitulo',
                    'content' => 'Captura alturas de cisternas por turno o lecturas de pozos en campo.',
                    'style' => array(
                        'fontSize' => 13,
                        'lineHeight' => 19,
                        'color' => '#708391',
                        'marginBottom' => 16,
                        'dark' => array('color' => '#A2B2BB'),
                    ),
                ),
                array(
                    'type' => 'Container',
                    'id' => 'cnt-cisterna-pozo-tarjeta',
                    'style' => array(
                        'backgroundColor' => '#FFFFFF',
                        'borderWidth' => 1,
                        'borderColor' => '#E0E9EE',
                        'borderRadius' => 16,
                        'padding' => 16,
                        'dark' => array('backgroundColor' => '#1E1E1E', 'borderColor' => '#2E3A44'),
                    ),
                    'children' => array(
                        array(
                            'type' => 'Form',
                            'id' => 'form-captura-cisterna-pozo',
                            'style' => array('gap' => 14),
                            'children' => array(
                                array(
                                    'type' => 'Select',
                                    'id' => 'sel-cisterna-pozo-tipo',
                                    'name' => 'tipo_punto',
                                    'label' => 'Tipo de Registro *',
                                    'required' => true,
                                    'placeholder' => 'Selecciona tipo de registro',
                                    'options' => array(
                                        array('value' => 'cisterna', 'label' => 'Cisterna'),
                                        array('value' => 'pozo', 'label' => 'Pozo'),
                                    ),
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Select',
                                    'id' => 'sel-cisterna-pozo-ubicacion',
                                    'name' => 'codigo_toma',
                                    'label' => 'Ubicación *',
                                    'required' => true,
                                    'placeholder' => 'Selecciona ubicación operativa',
                                    'options' => $this->opciones_ubicaciones_cisterna_pozo(),
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Select',
                                    'id' => 'sel-cisterna-pozo-turno',
                                    'name' => 'turno',
                                    'label' => 'Turno *',
                                    'required' => true,
                                    'placeholder' => 'Selecciona un turno',
                                    'options' => $this->opciones_turno(),
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Input',
                                    'id' => 'in-cisterna-pozo-lectura',
                                    'name' => 'lectura_actual',
                                    'inputType' => 'text',
                                    'label' => 'Altura Registrada (m) / Lectura (m³) *',
                                    'placeholder' => 'Ingresa la altura o lectura registrada',
                                    'required' => true,
                                    'style' => $this->estilo_campo(),
                                ),
                                array(
                                    'type' => 'Button',
                                    'id' => 'btn-guardar-cisterna-pozo',
                                    'label' => 'Guardar en Dispositivo',
                                    'style' => $this->estilo_boton(),
                                    'action' => array(
                                        'type' => 'SUBMIT',
                                        'method' => 'guardar_lectura_offline',
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        );
    }

    protected function pantalla_sincronizacion(): array
    {
        return array(
            'screenId' => 'sincronizacion',
            'title' => 'Resumen y Sincronización',
            'ttl' => 300,
            'components' => array(
                $this->boton_regresar_home('btn-regresar-home-sync'),
                array(
                    'type' => 'AguabanCorteDiario',
                    'id' => 'resumen-corte-diario',
                    'props' => array(
                        'titulo' => 'CORTE DIARIO',
                        'origen' => 'sqlite',
                        'etiquetaTotal' => 'Consumo Total Día',
                        'unidadTotal' => 'm³',
                        'mostrarBannerPendientes' => true,
                        'mensajePendientes' => 'Hay tomas o evidencias pendientes por completar en la jornada.',
                    ),
                    'style' => array(
                        'backgroundColor' => '#FFFFFF',
                        'borderWidth' => 1,
                        'borderColor' => '#E0E9EE',
                        'borderRadius' => 16,
                        'padding' => 16,
                        'marginBottom' => 12,
                        'dark' => array('backgroundColor' => '#1E1E1E', 'borderColor' => '#2E3A44'),
                    ),
                ),
                array(
                    'type' => 'Container',
                    'id' => 'cnt-sincronizacion-tarjeta',
                    'style' => array(
                        'backgroundColor' => '#FFFFFF',
                        'borderWidth' => 1,
                        'borderColor' => '#E0E9EE',
                        'borderRadius' => 16,
                        'padding' => 18,
                        'gap' => 12,
                        'dark' => array('backgroundColor' => '#1E1E1E', 'borderColor' => '#2E3A44'),
                    ),
                    'children' => array(
                        array(
                            'type' => 'Text',
                            'id' => 'txt-sincronizacion-eyebrow',
                            'content' => 'TRANSMISIÓN DE LOTE',
                            'style' => array(
                                'fontSize' => 11,
                                'fontWeight' => '800',
                                'letterSpacing' => 1.5,
                                'color' => '#1679B8',
                                'dark' => array('color' => '#5AAEC8'),
                            ),
                        ),
                        array(
                            'type' => 'Text',
                            'id' => 'txt-sincronizacion-titulo',
                            'content' => 'Sincronizar lecturas acumuladas',
                            'style' => array(
                                'fontSize' => 22,
                                'fontWeight' => '800',
                                'color' => '#0A3156',
                                'dark' => array('color' => '#F4F7FA'),
                            ),
                        ),
                        array(
                            'type' => 'Text',
                            'id' => 'txt-sincronizacion-info',
                            'content' => 'Las lecturas guardadas en el almacenamiento local SQLite en estado pendiente se transmitirán hacia la base de datos central MySQL y quedarán en estado sincronizado.',
                            'style' => array(
                                'fontSize' => 14,
                                'lineHeight' => 20,
                                'color' => '#708391',
                                'marginBottom' => 8,
                                'dark' => array('color' => '#A2B2BB'),
                            ),
                        ),
                        array(
                            'type' => 'Button',
                            'id' => 'btn-ejecutar-sync',
                            'label' => 'Sincronizar Lote Ahora',
                            'style' => $this->estilo_boton(),
                            'action' => array(
                                'type' => 'CALL',
                                'function' => 'ejecutar_sincronizacion_lecturas',
                            ),
                        ),
                        array(
                            'type' => 'Button',
                            'id' => 'btn-sincronizacion-inicio',
                            'label' => 'Volver al Inicio',
                            'style' => $this->estilo_boton_secundario(),
                            'action' => array(
                                'type' => 'NAVIGATE',
                                'screenId' => 'home',
                            ),
                        ),
                    ),
                ),
            ),
        );
    }

    protected function pantalla_puntos_medicion(): array
    {
        if ($this->link === null) {
            return array(
                'error' => 'No hay conexión disponible para consultar puntos de medición'
            );
        }

        $modelo = new aguaban_punto_medicion($this->link);
        $puntos = $modelo->puntos_consulta_movil();

        $componentes = array(
            array(
                'type' => 'Button',
                'id' => 'btn-regresar-home-puntos',
                'label' => 'Volver al menú',
                'style' => array(
                    'backgroundColor' => 'transparent',
                    'color' => '#087CCA',
                    'fontSize' => 15,
                    'fontWeight' => '600',
                    'alignSelf' => 'flex-start',
                    'marginBottom' => 12,
                    'dark' => array(
                        'color' => '#5AAEC8',
                    ),
                ),
                'action' => array(
                    'type' => 'NAVIGATE',
                    'screenId' => 'home',
                ),
            ),
            array(
                'type' => 'Container',
                'id' => 'puntos-resumen',
                'style' => array(
                    'marginBottom' => 18,
                    'gap' => 4,
                ),
                'children' => array(
                    array(
                        'type' => 'Text',
                        'id' => 'txt-puntos-total-label',
                        'content' => 'Puntos disponibles',
                        'style' => array(
                            'fontSize' => 14,
                            'fontWeight' => '500',
                            'color' => '#64748B',
                            'dark' => array(
                                'color' => '#A2B2BB',
                            ),
                        ),
                    ),
                    array(
                        'type' => 'Text',
                        'id' => 'txt-puntos-total',
                        'content' => (string) count($puntos),
                        'style' => array(
                            'fontSize' => 32,
                            'fontWeight' => '700',
                            'color' => '#082D61',
                            'dark' => array(
                                'color' => '#FFFFFF',
                            ),
                        ),
                    ),
                ),
            ),
        );

        if ($puntos === array()) {
            $componentes[] = array(
                'type' => 'Text',
                'id' => 'txt-puntos-vacio',
                'content' => 'No hay puntos de medición disponibles.',
                'style' => array(
                    'fontSize' => 15,
                    'color' => '#64748B',
                    'textAlign' => 'center',
                    'padding' => 16,
                    'dark' => array(
                        'color' => '#A2B2BB',
                    ),
                ),
            );
        }

        foreach ($puntos as $punto) {
            $componentes[] = $this->tarjeta_punto_medicion($punto);
        }

        return array(
            'screenId' => 'puntos_medicion',
            'title' => 'Puntos de medición',
            'ttl' => 0,
            'components' => $componentes,
        );
    }

    private function tarjeta_punto_medicion(array $punto): array
    {
        $id = 'punto-' . $punto['id'];

        $estilo_etiqueta = array(
            'fontSize' => 11,
            'fontWeight' => '600',
            'color' => '#64748B',
            'marginTop' => 6,
            'dark' => array(
                'color' => '#A2B2BB',
            ),
        );

        $estilo_texto = array(
            'fontSize' => 14,
            'color' => '#475569',
            'dark' => array(
                'color' => '#CBD5E1',
            ),
        );

        $direccion = trim((string) $punto['direccion_servicio']);
        $referencia = trim((string) $punto['referencia_ubicacion']);

        $campos = array(
            'direccion' => array(
                'etiqueta' => 'DIRECCIÓN',
                'valor' => $direccion !== ''
                    ? $direccion
                    : 'No registrada',
            ),
            'referencia' => array(
                'etiqueta' => 'REFERENCIA',
                'valor' => $referencia !== ''
                    ? $referencia
                    : 'No registrada',
            ),
        );

        $hijos = array(
            array(
                'type' => 'Text',
                'id' => $id . '-codigo',
                'content' => (string) $punto['codigo'],
                'style' => array(
                    'fontSize' => 20,
                    'fontWeight' => '700',
                    'color' => '#087CCA',
                    'dark' => array(
                        'color' => '#5AAEC8',
                    ),
                ),
            ),
            array(
                'type' => 'Text',
                'id' => $id . '-descripcion',
                'content' => (string) $punto['descripcion'],
                'style' => array(
                    'fontSize' => 16,
                    'fontWeight' => '600',
                    'color' => '#082D61',
                    'dark' => array(
                        'color' => '#F4F7FA',
                    ),
                ),
            ),
            array(
                'type' => 'Text',
                'id' => $id . '-tipo',
                'content' => ucfirst($punto['tipo_punto']),
                'style' => array(
                    'fontSize' => 13,
                    'fontWeight' => '600',
                    'color' => '#087CCA',
                    'marginTop' => 4,
                    'marginBottom' => 8,
                    'dark' => array(
                        'color' => '#5AAEC8',
                    ),
                ),
            ),
            array(
                'type' => 'Container',
                'id' => $id . '-separador',
                'style' => array(
                    'height' => 1,
                    'backgroundColor' => '#E0E9EE',
                    'marginBottom' => 4,
                    'dark' => array(
                        'backgroundColor' => '#334155',
                    ),
                ),
                'children' => array(),
            ),
        );

        foreach ($campos as $campo => $datos) {
            $hijos[] = array(
                'type' => 'Text',
                'id' => $id . '-' . $campo . '-etiqueta',
                'content' => $datos['etiqueta'],
                'style' => $estilo_etiqueta,
            );

            $hijos[] = array(
                'type' => 'Text',
                'id' => $id . '-' . $campo,
                'content' => $datos['valor'],
                'style' => $estilo_texto,
            );
        }

        return array(
            'type' => 'Container',
            'id' => $id,
            'style' => array(
                'backgroundColor' => '#FFFFFF',
                'borderWidth' => 1,
                'borderColor' => '#E0E9EE',
                'borderRadius' => 16,
                'padding' => 18,
                'marginBottom' => 12,
                'gap' => 5,
                'dark' => array(
                    'backgroundColor' => '#1E293B',
                    'borderColor' => '#334155',
                ),
            ),
            'children' => $hijos,
        );
    }

    private function opciones_turno(): array
    {
        return array(
            array('value' => 'manana', 'label' => 'Mañana (8:00 - 10:00 AM)'),
            array('value' => 'tarde', 'label' => 'Tarde (2:00 - 5:00 PM)'),
        );
    }

    private function opciones_ubicaciones_cisterna_pozo(): array
    {
        return array(
            array('value' => 'CIST-PONTOQUE', 'label' => 'Cisterna PONTOQUE (Cap. 1,150.00 m³)'),
            array('value' => 'CIST-ANTENA', 'label' => 'Cisterna ANTENA (Cap. 500.00 m³)'),
            array('value' => 'CIST-PALADIUM', 'label' => 'Cisterna PALADIUM (Cap. 400.00 m³)'),
            array('value' => 'CIST-TORTUGAS', 'label' => 'Cisterna TORTUGAS (Cap. 40.00 m³)'),
            array('value' => 'CIST-LA-HUERTA', 'label' => 'Cisterna LA HUERTA (Cap. 267.00 m³)'),
            array('value' => 'CIST-COSTA', 'label' => 'Cisterna COSTA (Cap. 110.00 m³)'),
            array('value' => 'POZO-PONTOQUE-2', 'label' => 'Pozo PONTOQUE 2'),
            array('value' => 'POZO-BURRO', 'label' => 'Pozo BURRO'),
            array('value' => 'POZO-PONTOQUE-3', 'label' => 'Pozo PONTOQUE 3'),
            array('value' => 'POZO-PONTOQUE-5', 'label' => 'Pozo PONTOQUE 5'),
            array('value' => 'POZO-LA-ANTENA', 'label' => 'Pozo LA ANTENA'),
            array('value' => 'POZO-LA-HUERTA', 'label' => 'Pozo LA HUERTA'),
            array('value' => 'POZO-BURRO-2', 'label' => 'Pozo BURRO 2'),
        );
    }

    private function boton_regresar_home(string $id): array
    {
        return array(
            'type'   => 'Button',
            'id'     => $id,
            'label'  => 'Volver al Menú',
            'style'  => array(
                'backgroundColor' => 'transparent',
                'color'           => '#14527F',
                'fontSize'        => 15,
                'fontWeight'      => '700',
                'alignSelf'       => 'flex-start',
                'marginBottom'    => 10,
            ),
            'action' => array('type' => 'NAVIGATE', 'screenId' => 'home'),
        );
    }

    private function usuario_autenticado(string $fallback = ''): string
    {
        if ($fallback !== '') {
            return $fallback;
        }

        if (isset($_SESSION['usuario']) && is_string($_SESSION['usuario']) && trim($_SESSION['usuario']) !== '') {
            return trim($_SESSION['usuario']);
        }

        if (isset($_SESSION['user']) && is_string($_SESSION['user']) && trim($_SESSION['user']) !== '') {
            return trim($_SESSION['user']);
        }

        $token = $this->token_autorizacion();
        if ($token !== '') {
            $payload = $this->payload_jwt($token);
            if (isset($payload['usuario']) && is_string($payload['usuario']) && trim($payload['usuario']) !== '') {
                return trim($payload['usuario']);
            }
            if (isset($payload['user']) && is_string($payload['user']) && trim($payload['user']) !== '') {
                return trim($payload['user']);
            }
        }

        return 'admin';
    }

    private function token_autorizacion(): string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($header === '' && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }
        if (is_string($header) && preg_match('/^Bearer\s+(.+)$/i', $header, $matches) === 1) {
            return trim($matches[1]);
        }
        return '';
    }

    private function payload_jwt(string $token): array
    {
        $partes = explode('.', $token);
        if (count($partes) < 2) {
            return array();
        }
        $json = base64_decode(strtr($partes[1], '-_', '+/'));
        if (!is_string($json) || $json === '') {
            return array();
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return array();
        }
        return $data;
    }

    private function estilo_boton(): array
    {
        return array(
            'backgroundColor' => '#14527F',
            'color'           => '#FFFFFF',
            'minHeight'       => 52,
            'padding'         => 14,
            'borderRadius'    => 12,
            'fontWeight'      => '800',
            'fontSize'        => 15,
            'textAlign'       => 'center',
            'justifyContent'  => 'center',
            'alignItems'      => 'center',
            'marginTop'       => 12,
            'dark'            => array('backgroundColor' => '#5AAEC8', 'color' => '#0A3156'),
        );
    }

    private function estilo_boton_secundario(): array
    {
        return array(
            'backgroundColor' => '#FFFFFF',
            'color'           => '#14527F',
            'borderWidth'     => 1,
            'borderColor'     => '#14527F',
            'minHeight'       => 52,
            'padding'         => 14,
            'borderRadius'    => 12,
            'fontWeight'      => '800',
            'fontSize'        => 15,
            'textAlign'       => 'center',
            'justifyContent'  => 'center',
            'alignItems'      => 'center',
            'marginTop'       => 4,
            'dark'            => array(
                'backgroundColor' => '#1E293B',
                'color'           => '#5AAEC8',
                'borderColor'     => '#5AAEC8',
            ),
        );
    }

    private function estilo_campo(): array
    {
        return array(
            'borderColor'     => '#E0E9EE',
            'borderRadius'    => 12,
            'minHeight'       => 52,
            'borderWidth'     => 1,
            'padding'         => 12,
            'fontSize'        => 14,
            'color'           => '#0A3156',
            'backgroundColor' => '#FFFFFF',
            'dark'            => array(
                'borderColor'     => '#334155',
                'backgroundColor' => '#1E293B',
                'color'           => '#F4F7FA',
            ),
        );
    }
}
<?php
namespace base_movil\v1\proyectos\aguaban;

use base_movil\v1\src\proyecto;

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

        return array(
            'screenId' => 'home',
            'title' => 'Bienvenida',
            'ttl' => 60,
            'components' => array(
                array(
                    'type' => 'Text',
                    'id' => 'txt-home-subtitulo',
                    'content' => 'OPERACIÓN EN CAMPO · AGUABAN',
                    'style' => array(
                        'fontSize' => 11,
                        'fontWeight' => '800',
                        'letterSpacing' => 1.5,
                        'textAlign' => 'center',
                        'color' => '#1679B8',
                        'marginTop' => 12,
                        'marginBottom' => 8,
                        'dark' => array('color' => '#5AAEC8'),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-home-titulo',
                    'content' => '¡Bienvenidos!',
                    'style' => array(
                        'fontSize' => 30,
                        'fontWeight' => '800',
                        'textAlign' => 'center',
                        'color' => '#0A3156',
                        'marginBottom' => 8,
                        'dark' => array('color' => '#F4F7FA'),
                    ),
                ),
                array(
                    'type' => 'Text',
                    'id' => 'txt-home-descripcion',
                    'content' => 'Selecciona una operación para capturar lecturas de campo o revisar reportes.',
                    'style' => array(
                        'fontSize' => 14,
                        'lineHeight' => 20,
                        'color' => '#708391',
                        'textAlign' => 'center',
                        'marginBottom' => 20,
                        'dark' => array('color' => '#A2B2BB'),
                    ),
                ),
                array(
                    'type' => 'Container',
                    'id' => 'card-sesion-usuario',
                    'style' => array(
                        'backgroundColor' => '#F1F7FA',
                        'borderRadius' => 14,
                        'padding' => 14,
                        'marginBottom' => 16,
                        'dark' => array('backgroundColor' => '#1A2634'),
                    ),
                    'children' => array(
                        array(
                            'type' => 'Text',
                            'id' => 'lbl-sesion-usuario',
                            'content' => 'OPERADOR ACTIVO',
                            'style' => array(
                                'fontSize' => 11,
                                'fontWeight' => '700',
                                'color' => '#708391',
                                'marginBottom' => 4,
                                'dark' => array('color' => '#94A3B8'),
                            ),
                        ),
                        array(
                            'type' => 'Text',
                            'id' => 'val-sesion-usuario',
                            'content' => $usuario,
                            'style' => array(
                                'fontSize' => 16,
                                'fontWeight' => 'bold',
                                'color' => '#0A3156',
                                'dark' => array('color' => '#F4F7FA'),
                            ),
                        ),
                    ),
                ),
                array(
                    'type' => 'AguabanResumenDia',
                    'id' => 'resumen-avance-dia',
                    'props' => array(
                        'titulo' => 'AVANCE DEL DÍA',
                        'origen' => 'sqlite',
                        'metricas' => array(
                            array('key' => 'tomas_leidas', 'label' => 'Tomas leídas'),
                            array('key' => 'cisternas', 'label' => 'Cisternas'),
                            array('key' => 'pozos', 'label' => 'Pozos'),
                            array('key' => 'pendientes_envio', 'label' => 'Pendientes de envío'),
                        ),
                    ),
                    'style' => array(
                        'backgroundColor' => '#FFFFFF',
                        'borderWidth' => 1,
                        'borderColor' => '#E0E9EE',
                        'borderRadius' => 16,
                        'padding' => 16,
                        'marginBottom' => 20,
                        'dark' => array('backgroundColor' => '#1E1E1E', 'borderColor' => '#2E3A44'),
                    ),
                ),
                array(
                    'type' => 'Container',
                    'id' => 'cnt-home-acciones',
                    'style' => array('gap' => 12),
                    'children' => array(
                        array(
                            'type' => 'Button',
                            'id' => 'btn-home-captura-ocr',
                            'label' => 'Capturar Lectura (OCR)',
                            'style' => $this->estilo_boton(),
                            'action' => array(
                                'type' => 'NAVIGATE',
                                'screenId' => 'captura_lectura',
                            ),
                        ),
                        array(
                            'type' => 'Button',
                            'id' => 'btn-home-cisterna-pozo',
                            'label' => 'Capturar Cisterna / Pozo',
                            'style' => $this->estilo_boton_secundario(),
                            'action' => array(
                                'type' => 'NAVIGATE',
                                'screenId' => 'captura_cisterna_pozo',
                            ),
                        ),
                        array(
                            'type' => 'Button',
                            'id' => 'btn-home-sincronizacion',
                            'label' => 'Sincronización de Datos',
                            'style' => $this->estilo_boton_secundario(),
                            'action' => array(
                                'type' => 'NAVIGATE',
                                'screenId' => 'sincronizacion',
                            ),
                        ),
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
            'label'  => '← Volver al Menú',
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

-- Esquema de medición legado de Aguabán pruebas. Solo incluye definiciones propias y tres catálogos mínimos.

CREATE DATABASE aguaban_qa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE aguaban_qa;

CREATE TABLE adm_usuario (id BIGINT NOT NULL PRIMARY KEY) ENGINE=InnoDB;

CREATE TABLE com_cliente (id BIGINT NOT NULL PRIMARY KEY) ENGINE=InnoDB;

CREATE TABLE dp_colonia_postal (id BIGINT NOT NULL PRIMARY KEY) ENGINE=InnoDB;

CREATE TABLE `aguaban_ruta` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `codigo` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Ej: RUTA-CENTRO-01',
  `descripcion` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `dp_colonia_postal_id` bigint NOT NULL COMMENT 'Relación a Colonia y Código Postal (SEPOMEX)',
  `hash_version` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Control de sincronización 304',
  `adm_usuario_id` bigint DEFAULT NULL COMMENT 'Operador/checador asignado',
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activo',
  `usuario_alta_id` bigint DEFAULT NULL,
  `usuario_update_id` bigint DEFAULT NULL,
  `fecha_alta` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_update` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aguaban_ruta_codigo` (`codigo`),
  KEY `idx_aguaban_ruta_dp_colonia_postal` (`dp_colonia_postal_id`),
  KEY `idx_aguaban_ruta_adm_usuario` (`adm_usuario_id`),
  KEY `idx_aguaban_ruta_status` (`status`),
  CONSTRAINT `fk_aguaban_ruta_adm_usuario` FOREIGN KEY (`adm_usuario_id`) REFERENCES `adm_usuario` (`id`),
  CONSTRAINT `fk_aguaban_ruta_dp_colonia_postal` FOREIGN KEY (`dp_colonia_postal_id`) REFERENCES `dp_colonia_postal` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rutas de medición y asignación de cuadrillas';

CREATE TABLE `aguaban_medidor` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `numero_serie` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Serie troquelada visible en carátula',
  `codigo_qr` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Valor de escaneo por cámara',
  `marca` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `modelo` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diametro_pulgadas` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1/2"',
  `digitos` tinyint unsigned NOT NULL DEFAULT '5',
  `decimales` tinyint unsigned NOT NULL DEFAULT '0',
  `lectura_acumulada_actual` decimal(12,3) NOT NULL DEFAULT '0.000',
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activo',
  `usuario_alta_id` bigint DEFAULT NULL,
  `usuario_update_id` bigint DEFAULT NULL,
  `fecha_alta` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_update` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aguaban_medidor_serie` (`numero_serie`),
  UNIQUE KEY `uq_aguaban_medidor_qr` (`codigo_qr`),
  KEY `idx_aguaban_medidor_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catálogo de medidores instalados o en stock';

CREATE TABLE `aguaban_cat_anomalia` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `codigo` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Ej: MED_ROTO, FUGA, ACCESO_IMPOSIBLE',
  `descripcion` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `requiere_foto` tinyint(1) NOT NULL DEFAULT '1',
  `permite_lectura` tinyint(1) NOT NULL DEFAULT '1',
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activo',
  `usuario_alta_id` bigint DEFAULT NULL,
  `usuario_update_id` bigint DEFAULT NULL,
  `fecha_alta` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_update` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aguaban_cat_anomalia_codigo` (`codigo`),
  KEY `idx_aguaban_cat_anomalia_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catálogo de anomalías operativas de medición';

CREATE TABLE `aguaban_toma` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `codigo_toma` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Número de cuenta o contrato',
  `tipo_punto` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'toma' COMMENT 'toma, pozo, cisterna',
  `com_cliente_id` bigint NOT NULL COMMENT 'FK hacia tabla com_cliente',
  `cliente_nombre` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Desnormalizado para carga offline rápida',
  `aguaban_medidor_id` bigint DEFAULT NULL COMMENT 'NULL si es toma directa sin medidor',
  `numero_serie_medidor` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Desnormalizado para búsqueda offline',
  `aguaban_ruta_id` bigint NOT NULL,
  `secuencia_ruta` int unsigned NOT NULL DEFAULT '0' COMMENT 'Orden consecutivo de visita',
  `direccion_servicio` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `referencia_ubicacion` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitud` decimal(10,8) DEFAULT NULL COMMENT 'Coordenada satelital fija esperada',
  `longitud` decimal(11,8) DEFAULT NULL COMMENT 'Coordenada satelital fija esperada',
  `promedio_consumo_m3` decimal(10,2) NOT NULL DEFAULT '0.00',
  `lectura_anterior` decimal(12,3) NOT NULL DEFAULT '0.000',
  `fecha_lectura_anterior` date DEFAULT NULL,
  `status_servicio` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activo' COMMENT 'activo, cortado, suspendido, baja',
  `status_lectura` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pendiente' COMMENT 'pendiente, leida, anomalia',
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activo',
  `usuario_alta_id` bigint DEFAULT NULL,
  `usuario_update_id` bigint DEFAULT NULL,
  `fecha_alta` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_update` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aguaban_toma_codigo` (`codigo_toma`),
  KEY `idx_aguaban_toma_ruta_secuencia` (`aguaban_ruta_id`,`secuencia_ruta`),
  KEY `idx_aguaban_toma_cliente` (`com_cliente_id`),
  KEY `idx_aguaban_toma_medidor` (`aguaban_medidor_id`),
  KEY `idx_aguaban_toma_medidor_serie` (`numero_serie_medidor`),
  KEY `idx_aguaban_toma_status_lectura` (`status_lectura`),
  KEY `idx_aguaban_toma_status` (`status`),
  CONSTRAINT `fk_aguaban_toma_cliente` FOREIGN KEY (`com_cliente_id`) REFERENCES `com_cliente` (`id`),
  CONSTRAINT `fk_aguaban_toma_medidor` FOREIGN KEY (`aguaban_medidor_id`) REFERENCES `aguaban_medidor` (`id`),
  CONSTRAINT `fk_aguaban_toma_ruta` FOREIGN KEY (`aguaban_ruta_id`) REFERENCES `aguaban_ruta` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Padrón de puntos de suministro y tomas';

CREATE TABLE `aguaban_lectura` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'UUID v4 generado en el móvil para idempotencia',
  `aguaban_toma_id` bigint NOT NULL,
  `adm_usuario_id` bigint NOT NULL COMMENT 'Operador de campo que capturó',
  `aguaban_cat_anomalia_id` bigint DEFAULT NULL,
  `periodo_anio` smallint unsigned NOT NULL,
  `periodo_mes` tinyint unsigned NOT NULL,
  `lectura_anterior` decimal(12,3) NOT NULL,
  `lectura_actual` decimal(12,3) DEFAULT NULL,
  `consumo_calculado_m3` decimal(10,2) DEFAULT NULL,
  `metodo_captura` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual' COMMENT 'manual, ocr, qr',
  `confianza_ocr` decimal(5,2) DEFAULT NULL COMMENT 'Porcentaje de confianza del escaneo OCR',
  `latitud_captura` decimal(10,8) DEFAULT NULL,
  `longitud_captura` decimal(11,8) DEFAULT NULL,
  `precision_gps_metros` decimal(6,2) DEFAULT NULL,
  `distancia_calculada_metros` decimal(8,2) DEFAULT NULL COMMENT 'Distancia entre toma y punto de captura',
  `fecha_lectura_campo` datetime NOT NULL COMMENT 'Fecha/hora real en el dispositivo móvil',
  `fecha_sincronizacion` datetime DEFAULT NULL,
  `ip_sincronizacion` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `observaciones` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status_sync` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sincronizado',
  `reintentos_sync` int unsigned NOT NULL DEFAULT '0',
  `sync_error_mensaje` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status_proceso` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'valida' COMMENT 'valida, observada, rechazada',
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activo',
  `usuario_alta_id` bigint DEFAULT NULL,
  `usuario_update_id` bigint DEFAULT NULL,
  `fecha_alta` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_update` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aguaban_lectura_uuid` (`uuid`),
  UNIQUE KEY `uq_aguaban_toma_periodo` (`aguaban_toma_id`,`periodo_anio`,`periodo_mes`),
  KEY `idx_aguaban_lectura_toma` (`aguaban_toma_id`),
  KEY `idx_aguaban_lectura_adm_usuario` (`adm_usuario_id`),
  KEY `idx_aguaban_lectura_anomalia` (`aguaban_cat_anomalia_id`),
  KEY `idx_aguaban_lectura_periodo` (`periodo_anio`,`periodo_mes`),
  KEY `idx_aguaban_lectura_status` (`status`),
  CONSTRAINT `fk_aguaban_lectura_adm_usuario` FOREIGN KEY (`adm_usuario_id`) REFERENCES `adm_usuario` (`id`),
  CONSTRAINT `fk_aguaban_lectura_anomalia` FOREIGN KEY (`aguaban_cat_anomalia_id`) REFERENCES `aguaban_cat_anomalia` (`id`),
  CONSTRAINT `fk_aguaban_lectura_toma` FOREIGN KEY (`aguaban_toma_id`) REFERENCES `aguaban_toma` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Transacciones de lectura e incidencias capturadas';

CREATE TABLE `aguaban_lectura_evidencia` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'UUID v4 de la evidencia',
  `aguaban_lectura_id` bigint NOT NULL,
  `aguaban_lectura_uuid` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Enlace directo para cargas multipart',
  `tipo_evidencia` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'caratula' COMMENT 'caratula, predio, fuga, anomalia',
  `sha256_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Hash del binario para validar integridad',
  `ruta_almacenamiento` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Ruta física en el servidor',
  `tamano_bytes` bigint NOT NULL DEFAULT '0',
  `mimetype` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'image/jpeg',
  `status_sync` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sincronizado',
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'activo',
  `usuario_alta_id` bigint DEFAULT NULL,
  `usuario_update_id` bigint DEFAULT NULL,
  `fecha_alta` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_update` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aguaban_evidencia_uuid` (`uuid`),
  KEY `idx_aguaban_evidencia_lectura` (`aguaban_lectura_id`),
  KEY `idx_aguaban_evidencia_lectura_uuid` (`aguaban_lectura_uuid`),
  KEY `idx_aguaban_evidencia_status` (`status`),
  CONSTRAINT `fk_aguaban_evidencia_lectura` FOREIGN KEY (`aguaban_lectura_id`) REFERENCES `aguaban_lectura` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Evidencias fotográficas asociadas a lecturas y anomalías';

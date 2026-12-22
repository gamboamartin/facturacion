<?php
require __DIR__ . '/_inicio.php';

$am_hoja = $am['hoja'] ?? null;
$am_columnas = $am_hoja['columnas'] ?? [];
$am_filas = $am_hoja['filas'] ?? [];
$am_formatos = ['diario' => 'Diario', 'semanal' => 'Semanal', 'mensual' => 'Mensual'];
$am_formato = $am['formato'] ?? ($am_hoja['formato'] ?? 'diario');
$am_periodo = [
    'formato' => $am_formato,
    'desde' => $am['desde'] ?? ($am_hoja['desde'] ?? ''),
    'hasta' => $am['hasta'] ?? ($am_hoja['hasta'] ?? ''),
    'q' => $am['q'] ?? ($am_hoja['q'] ?? ''),
];
$am_offset = (int)($am_hoja['offset'] ?? 0);
$am_formulario_url = $am_url('reporte');
$am_puede_abrir = $am_permite('consulta');
$am_modo_reporte = $am_hoja['modo'] ?? (['diario' => 'diurno', 'semanal' => 'diario', 'mensual' => 'mensual'][$am_formato] ?? 'diurno');
$am_resumen = $am_hoja['resumen'] ?? null;
$am_hoy = DateTimeImmutable::createFromFormat('!Y-m-d', $am_texto($am['fecha_hoy'] ?? ''));
$am_atajos = $am_hoy === false ? [] : [
    'Hoy' => ['diario', $am_hoy],
    'Semana en curso' => ['semanal', $am_hoy->modify('monday this week')],
    'Mes en curso' => ['mensual', $am_hoy->modify('first day of this month')],
];
$am_niveles = ['revision' => 'Revisar', 'critico' => 'Grave'];
$am_encabezados = array_column($am_columnas, 'etiqueta', 'clave');
$am_avisos = ['critico' => [], 'revision' => []];
$am_capta_fila = static fn(array $fila): bool => ($fila['tipo_punto'] ?? '') === 'cisterna'
    || !empty($fila['celdas']['serie']);
foreach ($am_filas as $fila) {
    foreach ($fila['alertas'] as $clave => $alerta) {
        $nivel = $alerta['nivel'];
        if (isset($am_avisos[$nivel])) {
            $am_avisos[$nivel][] = [
                'alerta' => $alerta,
                'punto_id' => (int)$fila['punto_id'],
                'capturable' => $am_capta_fila($fila),
                'punto' => $fila['celdas']['punto'] ?? $fila['celdas']['codigo'] ?? '',
                'columna' => $am_encabezados[$clave] ?? '',
            ];
        }
    }
}
$am_acciones = [
    'capturar' => ['registrar_lectura', 'Abrir captura', '#am-captura'],
    'aclarar' => ['resolver_intervalo', 'Aclarar diferencia', '#am-consumo'],
    'revisar' => ['revisar_lectura', 'Revisar lecturas', '#am-historial'],
    'sustituir' => ['registrar_sustitucion', 'Revisar sustitución', '#am-consumo'],
];

$am_accion_celda = static function (array $alerta, int $punto, bool $capturable) use (
    $am_acciones, $am_puede_abrir, $am_permite, $am_url, $am_periodo, $am_modo_reporte
): ?array {
    if (!$am_puede_abrir) {
        return null;
    }

    [$permiso, $etiqueta, $ancla] = $am_acciones[$alerta['accion'] ?? ''] ?? ['', 'Ver punto', ''];
    if (($permiso !== '' && !$am_permite($permiso)) || ($ancla === '#am-captura' && !$capturable)) {
        [$etiqueta, $ancla] = ['Ver punto', ''];
    }

    $rango = ['desde' => $am_periodo['desde'], 'hasta' => $am_periodo['hasta'], 'modo' => $am_modo_reporte];
    $fecha = $ancla === '#am-captura' ? ($alerta['fecha_captura'] ?? $alerta['fecha'] ?? '') : ($alerta['fecha'] ?? '');
    if (is_string($fecha) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $fecha)) {
        $rango['desde'] = $rango['hasta'] = $fecha;
        if ($ancla === '#am-captura') {
            $rango['fecha_captura'] = $fecha;
            if (isset($alerta['turno_captura'])) {
                $rango['turno_captura'] = $alerta['turno_captura'];
            }
        }
    }
    if ($ancla === '#am-historial' && (int)($alerta['lectura_id'] ?? 0) > 0) {
        $rango['lectura_id'] = (int)$alerta['lectura_id'];
        $ancla = '#am-evidencias';
    }
    return [$etiqueta, $am_url('consulta', $punto, $rango).$ancla];
};

$am_valor_celda = static fn(mixed $valor, string $tipo): string => match (true) {
    $valor === null || $valor === '' => '—',
    $tipo === 'numero' => $am_decimal($valor),
    $tipo === 'fecha' => $am_fecha($valor),
    default => $am_texto($valor),
};
?>
    <link rel="stylesheet" href="css/aguaban_medicion/reporte.css?v=1">
    <script src="js/aguaban_medicion/reporte.js?v=1" defer></script>

    <header class="am-reporte-cabecera">
        <div>
            <p class="am-reporte-ruta">Aguabán / Medición</p>
            <h1 id="am-titulo">Reportes de lecturas</h1>
            <p>Consulta las lecturas y el consumo por punto. Abre los avisos para atenderlos en Medición.</p>
        </div>
        <a class="am-boton am-secundario" href="<?= $am_e($am_url('lista')) ?>">Volver a puntos</a>
    </header>

    <section class="am-panel am-reporte-panel" aria-labelledby="am-r-filtros">
        <h2 id="am-r-filtros">Filtros</h2>
        <form method="get" action="index.php" class="am-reporte-filtros" aria-label="Filtrar reportes de lecturas" data-am-reporte>
            <?php require __DIR__ . '/_filtros_ocultos.php'; ?>
            <div class="am-campo"><label for="am-r-formato">Reporte</label>
                <select id="am-r-formato" name="formato" aria-describedby="am-reporte-periodo-ayuda">
                    <?php foreach ($am_formatos as $am_clave => $am_nombre): ?>
                        <option value="<?= $am_e($am_clave) ?>" <?= $am_formato === $am_clave ? 'selected' : '' ?>><?= $am_e($am_nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="am-campo"><label for="am-r-desde">Desde</label>
                <input id="am-r-desde" type="date" name="desde" required value="<?= $am_e($am_periodo['desde']) ?>">
            </div>
            <div class="am-campo"><label for="am-r-hasta">Hasta</label>
                <input id="am-r-hasta" type="date" name="hasta" required value="<?= $am_e($am_periodo['hasta']) ?>">
            </div>
            <div class="am-campo am-reporte-busqueda"><label for="am-r-punto">Punto, cliente, serie o ruta</label>
                <input id="am-r-punto" name="q" type="search" maxlength="100" value="<?= $am_e($am_periodo['q']) ?>">
            </div>
            <button type="submit" class="am-boton am-primario">Consultar</button>
        </form>
        <p class="am-reporte-ayuda" id="am-reporte-periodo-ayuda">
            <?php if ($am_formato === 'semanal'): ?>
                Selecciona hasta siete días para comparar los acumulados de cierre.
            <?php elseif ($am_formato === 'mensual'): ?>
                El acumulado anterior corresponde al corte previo al inicio del periodo.
            <?php else: ?>
                Selecciona un día para comparar las lecturas de mañana y tarde.
            <?php endif; ?>
        </p>
        <?php if ($am_atajos !== []): ?>
            <nav class="am-reporte-atajos" aria-label="Periodos rápidos">
                <?php foreach ($am_atajos as $am_etiqueta => [$am_corte, $am_desde]): ?>
                    <a href="<?= $am_e($am_url('reporte', null, [
                        'formato' => $am_corte, 'desde' => $am_desde->format('Y-m-d'), 'hasta' => $am_hoy->format('Y-m-d'),
                        'q' => $am_periodo['q'],
                    ])) ?>"><?= $am_e($am_etiqueta) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </section>

    <section class="am-panel am-reporte-panel" aria-labelledby="am-r-hoja">
        <div class="am-reporte-hoja-encabezado">
            <div>
                <h2 id="am-r-hoja">Hoja de lecturas</h2>
                <?php if (is_array($am_hoja)): ?>
                    <p><?= $am_e($am_formatos[$am_formato] ?? 'Reporte') ?> · <?= $am_e($am_fecha($am_periodo['desde'])) ?>
                        <?php if ($am_periodo['hasta'] !== $am_periodo['desde']): ?>
                            al <?= $am_e($am_fecha($am_periodo['hasta'])) ?>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
            <?php if (is_array($am_hoja) && $am_error === []): ?>
                <a class="am-boton am-secundario am-reporte-excel"
                   href="<?= $am_e($am_url('reporte', null, $am_periodo + ['xlsx' => 1])) ?>">Descargar Excel (.xlsx)</a>
            <?php endif; ?>
        </div>

        <?php if ($am_filas !== [] && $am_columnas !== []): ?>
            <?php if (is_array($am_resumen)): ?>
                <?php if (array_key_exists('hasta_cubierto', $am_hoja) && $am_hoja['hasta_cubierto'] !== $am_periodo['hasta']): ?>
                    <p class="am-reporte-ayuda"><?= $am_hoja['hasta_cubierto'] === null
                        ? 'El periodo solicitado aún no comienza'
                        : 'Cortes considerados hasta el '.$am_e($am_fecha($am_hoja['hasta_cubierto'])) ?>.</p>
                <?php endif; ?>
                <p class="am-reporte-resumen">
                    <strong><?= ($am_resumen['parcial_periodo'] ?? (($am_resumen['pendientes'] ?? 0) > 0)) ? 'Consumo parcial' : 'Consumo' ?> de esta página</strong>
                    <span><?= isset($am_resumen['total_m3']) ? $am_e($am_decimal($am_resumen['total_m3'])).' m³' : 'Sin datos de consumo' ?></span>
                    <span><?= (int)($am_resumen['completos'] ?? 0) ?> <?= ($am_resumen['completos'] ?? 0) === 1 ? 'punto completo' : 'puntos completos' ?></span>
                    <span><?= (int)($am_resumen['pendientes'] ?? 0) ?> <?= ($am_resumen['pendientes'] ?? 0) === 1 ? 'punto pendiente' : 'puntos pendientes' ?></span>
                </p>
                <?php if (!empty($am_resumen['dias'])): ?>
                    <details class="am-reporte-comparacion">
                        <summary>Consumo y caudal diario de esta página</summary>
                        <table class="am-reporte-total" aria-label="Consumo y caudal diario">
                            <thead><tr><th scope="col">Fecha</th><th scope="col">Consumo (m³)</th>
                                <th scope="col">Caudal equiv. (L/s)</th><th scope="col">Pendientes</th></tr></thead>
                            <tbody>
                            <?php foreach ($am_resumen['dias'] as $am_dia): ?>
                                <tr>
                                    <th scope="row"><?= $am_e($am_fecha($am_dia['fecha'])) ?></th>
                                    <td><?= $am_e($am_decimal($am_dia['consumo_m3'] ?? null)) ?></td>
                                    <td><?= $am_e($am_decimal($am_dia['caudal_lps'] ?? null)) ?></td>
                                    <td><?= (int)($am_dia['pendientes'] ?? 0) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="am-reporte-ayuda">El caudal equivalente distribuye el consumo en 24 horas. Los totales con puntos pendientes son parciales.</p>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($am_avisos['critico'] !== [] || $am_avisos['revision'] !== []): ?>
                <details class="am-reporte-comparacion am-reporte-cola">
                    <summary>Avisos de esta página <span><?= count($am_avisos['critico']) ?> graves · <?= count($am_avisos['revision']) ?> para revisar</span></summary>
                    <ul aria-label="Avisos y acciones">
                        <?php foreach ($am_avisos as $am_nivel => $am_casos): ?>
                            <?php foreach ($am_casos as $am_caso): ?>
                                <?php $am_alerta = $am_caso['alerta']; ?>
                                <li class="am-reporte-<?= $am_e($am_nivel) ?>">
                                    <div>
                                        <strong><?= $am_e($am_niveles[$am_nivel]) ?> · <?= $am_e($am_caso['punto']) ?></strong>
                                        <small><?= $am_e($am_caso['columna']) ?><?= !empty($am_alerta['fecha']) ? ' · '.$am_e($am_fecha($am_alerta['fecha'])) : '' ?></small>
                                        <span><?= $am_e($am_alerta['motivo']) ?></span>
                                    </div>
                                    <?php if (($am_enlace = $am_accion_celda($am_alerta, $am_caso['punto_id'], $am_caso['capturable'])) !== null): ?>
                                        <a href="<?= $am_e($am_enlace[1]) ?>"><?= $am_e($am_enlace[0]) ?></a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
            <ul class="am-reporte-leyenda" aria-label="Estados de la hoja">
                <li><span class="am-reporte-indicador" aria-hidden="true"></span>Sin aviso</li>
                <li><span class="am-reporte-indicador am-reporte-revision" aria-hidden="true"></span>Revisar</li>
                <li><span class="am-reporte-indicador am-reporte-critico" aria-hidden="true"></span>Grave</li>
            </ul>
            <p id="am-reporte-ayuda-tabla" class="am-reporte-ayuda">El guion indica un dato no disponible o no aplicable. Una lectura igual a cero se muestra como 0. Desplázate en la tabla para ver todas las columnas.</p>
            <div class="am-reporte-scroll" role="region" aria-label="Tabla de lecturas"
                 aria-describedby="am-reporte-ayuda-tabla" tabindex="0">
                <table class="am-reporte-tabla" aria-label="Lecturas de <?= $am_e($am_formatos[$am_formato] ?? 'Medición') ?>">
                    <thead><tr>
                        <?php foreach ($am_columnas as $am_columna): ?>
                            <th scope="col"><?= $am_e($am_columna['etiqueta']) ?></th>
                        <?php endforeach; ?>
                        <?php if ($am_puede_abrir): ?><th scope="col">Acciones</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($am_filas as $am_fila): ?>
                        <tr>
                            <?php foreach ($am_columnas as $am_indice => $am_columna): ?>
                                <?php
                                $am_clave = $am_columna['clave'];
                                $am_alerta = $am_fila['alertas'][$am_clave] ?? null;
                                $am_nivel = $am_alerta['nivel'] ?? '';
                                $am_clase = isset($am_niveles[$am_nivel]) ? ' am-reporte-'.$am_nivel : '';
                                $am_es_numero = $am_columna['tipo'] === 'numero';
                                $am_etiqueta_celda = $am_indice === 0 ? 'th' : 'td';
                                ?>
                                <<?= $am_etiqueta_celda ?><?= $am_indice === 0 ? ' scope="row"' : '' ?> class="<?= $am_e(($am_es_numero ? 'am-reporte-numero' : 'am-reporte-texto').$am_clase) ?>">
                                    <span class="am-reporte-valor"><?= $am_e($am_valor_celda($am_fila['celdas'][$am_clave] ?? null, $am_columna['tipo'])) ?></span>
                                    <?php if ($am_clase !== ''): ?>
                                        <div class="am-reporte-aviso">
                                            <strong><?= $am_e($am_niveles[$am_nivel]) ?></strong>
                                            <span><?= $am_e($am_alerta['motivo']) ?></span>
                                            <?php if (($am_enlace = $am_accion_celda($am_alerta, (int)$am_fila['punto_id'], $am_capta_fila($am_fila))) !== null): ?>
                                                <a href="<?= $am_e($am_enlace[1]) ?>"><?= $am_e($am_enlace[0]) ?></a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </<?= $am_etiqueta_celda ?>>
                            <?php endforeach; ?>
                            <?php if ($am_puede_abrir): ?>
                                <td><a href="<?= $am_e($am_url('consulta', (int)$am_fila['punto_id'], [
                                    'desde' => $am_periodo['desde'], 'hasta' => $am_periodo['hasta'], 'modo' => $am_modo_reporte,
                                ])) ?>">Ver punto</a></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($am_error === []): ?>
            <div class="am-vacio"><strong>No hay puntos para los filtros seleccionados.</strong>
                <p>Comprueba el código, nombre, serie o ruta y vuelve a consultar.</p>
            </div>
        <?php endif; ?>

        <?php if ($am_offset > 0 || isset($am_hoja['siguiente'])): ?>
            <nav class="am-paginas" aria-label="Páginas del reporte">
                <?php if ($am_offset > 0): ?><a class="am-boton am-secundario" rel="prev"
                    href="<?= $am_e($am_url('reporte', null, $am_periodo + ['offset' => max(0, $am_offset - 25)])) ?>">Anterior</a><?php endif; ?>
                <?php if (isset($am_hoja['siguiente'])): ?><a class="am-boton am-secundario" rel="next"
                    href="<?= $am_e($am_url('reporte', null, $am_periodo + ['offset' => $am_hoja['siguiente']])) ?>">Siguiente</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</section>

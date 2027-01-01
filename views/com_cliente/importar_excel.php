<?php
/** @var \gamboamartin\facturacion\controllers\controlador_com_cliente $controlador */
$importador = $controlador->importador_cliente;
$esc = static fn(mixed $texto): string => htmlspecialchars((string)$texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$url = $esc($importador['url']);
$csrf = $esc($importador['csrf']);
$empresa = $esc($importador['empresa']);
$vista = $importador['vista'];
$resultado = $importador['resultado'];
$permitir = $vista && $vista['filas'] > 0 && $vista['listas'] === $vista['filas']
    && !$vista['duplicadas'] && !$vista['errores'] && !empty($vista['token']);
$estados = ['lista' => 'Lista', 'duplicada' => 'Duplicada', 'error' => 'Con errores'];
$token = $esc($vista['token'] ?? '');
$limite = number_format($importador['maxBytes'] / 1048576, 2, '.', '');
?>
<section class="com-cliente cliente-excel" aria-label="Importación de clientes">
    <?php require __DIR__ . '/_encabezado.php'; ?>
    <link rel="stylesheet" href="css/com_cliente/importar_excel.css?v=<?= filemtime(dirname(__DIR__, 2) . '/css/com_cliente/importar_excel.css') ?>">
    <script defer src="js/com_cliente/importar_excel.js?v=<?= filemtime(dirname(__DIR__, 2) . '/js/com_cliente/importar_excel.js') ?>"></script>

    <div class="excel-destino">
        <span>Empresa destino</span>
        <strong><?= $empresa ?></strong>
    </div>
    <?php if ($importador['error'] !== ''): ?>
        <p class="com-cliente-form-status" role="alert"><?= $esc($importador['error']) ?></p>
    <?php endif; ?>

    <?php if ($resultado): ?>
        <div class="com-cliente-card excel-fin" role="status">
            <h2><?= $resultado['repetida'] ? 'Este lote ya se registró' : 'Importación completa' ?></h2>
            <p>El lote contiene <?= (int)$resultado['altas'] ?> clientes nuevos y <?= (int)$resultado['correos'] ?> correos registrados.</p>
            <?php if ($resultado['repetida']): ?><p>Se recuperó el resultado anterior sin duplicar registros.</p><?php endif; ?>
            <a class="com-cliente-button com-cliente-button-secondary" href="<?= $url ?>">Importar otro archivo</a>
        </div>
    <?php elseif (!$vista): ?>
        <div class="excel-inicio">
            <section class="com-cliente-card excel-guia" aria-labelledby="excel-formato">
                <h2 id="excel-formato">Prepara tu archivo</h2>
                <p>En la hoja <strong>Clientes</strong>, conserva los 18 encabezados y pega solo valores desde la fila 2. Usa una fila por cliente.</p>
                <p>Guarda el código postal y la forma de pago como texto para conservar los ceros iniciales.</p>
                <a class="com-cliente-button com-cliente-button-secondary" href="<?= $url ?>&amp;formato=plantilla">
                    <i class="bi bi-download" aria-hidden="true"></i> Descargar plantilla
                </a>
            </section>
            <form class="com-cliente-card excel-carga" action="<?= $url ?>" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="paso" value="validar">
                <h2>Revisa el archivo</h2>
                <p>La revisión detecta errores y duplicados antes de guardar.</p>
                <label class="excel-archivo" for="excel-archivo">Archivo de clientes
                    <input type="file" id="excel-archivo" name="archivo" required accept=".xlsx"
                           data-limite="<?= (int)$importador['maxBytes'] ?>" aria-describedby="excel-limite">
                    <span id="excel-limite">XLSX de hasta <?= $limite ?> MiB y <?= (int)$importador['maxFilas'] ?> clientes. Pega valores sin fórmulas.</span>
                </label>
                <button type="submit" class="com-cliente-button com-cliente-button-primary">Revisar archivo</button>
            </form>
        </div>
    <?php else: ?>
        <section class="com-cliente-card excel-revision" aria-labelledby="excel-resumen">
            <div class="excel-fila">
                <h2 id="excel-resumen">Vista previa</h2>
                <?php if ($token !== ''): ?>
                    <form action="<?= $url ?>" method="post">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="paso" value="reporte">
                        <input type="hidden" name="token" value="<?= $token ?>">
                        <button type="submit" class="com-cliente-button com-cliente-button-secondary">
                            <i class="bi bi-download" aria-hidden="true"></i> Descargar reporte
                        </button>
                    </form>
                <?php endif; ?>
            </div>
            <dl class="excel-conteos">
                <?php foreach (['filas' => 'Filas leídas', 'listas' => 'Listas', 'duplicadas' => 'Duplicadas', 'errores' => 'Con errores'] as $clave => $etiqueta): ?>
                    <div class="excel-<?= $clave ?>"><dt><?= $etiqueta ?></dt><dd><?= (int)$vista[$clave] ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <?php if ($permitir): ?>
                <p class="excel-listo" role="status">Todas las filas están listas. Revisa los valores predeterminados y confirma el lote completo.</p>
            <?php else: ?>
                <p class="excel-aviso" role="status">Corrige las filas señaladas y vuelve a revisar el archivo. La carga requiere que todas las filas estén listas.</p>
            <?php endif; ?>
            <div class="excel-fila excel-filtros" hidden>
                <label for="excel-estado">Mostrar filas
                    <select id="excel-estado">
                        <option value="">Todas</option>
                        <option value="pendientes">Por corregir</option>
                        <?php foreach ($estados as $estado => $etiqueta): ?>
                            <option value="<?= $estado ?>"><?= $etiqueta ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label for="excel-buscar">Fila de Excel
                    <input id="excel-buscar" type="search" inputmode="numeric" placeholder="Ej. 25">
                </label>
                <span id="excel-rango" role="status"></span>
            </div>
            <div class="excel-filas">
                <?php foreach ($vista['detalle'] as $fila): ?>
                    <?php $estado = $fila['estado']; ?>
                    <details data-fila="<?= (int)$fila['fila'] ?>" data-estado="<?= $esc($estado) ?>">
                        <summary>
                            <strong>Fila <?= (int)$fila['fila'] ?></strong>
                            <span class="excel-estado"><?= $esc($estados[$estado] ?? 'Revisar') ?></span>
                            <span><?= $esc($fila['mensajes'][0]['campo'] ?? $fila['nombre'] ?? (!empty($fila['defectos']) ? 'Ver valores predeterminados' : 'Revisar detalle')) ?></span>
                        </summary>
                        <?php if (isset($fila['nombre']) && $fila['mensajes']): ?>
                            <h3><?= $esc($fila['nombre']) ?></h3>
                        <?php endif; ?>
                        <?php foreach ($fila['mensajes'] as $mensaje): ?>
                            <div class="excel-mensaje">
                                <strong><?= $esc($mensaje['campo']) ?></strong>
                                <span><?= $esc($mensaje['causa']) ?></span>
                                <span><?= $esc($mensaje['correccion']) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!empty($fila['defectos'])): ?>
                            <h3>Valores predeterminados</h3>
                            <dl class="excel-valores">
                                <?php foreach ($fila['defectos'] as $campo => $valor): ?>
                                    <div><dt><?= $esc($campo) ?></dt><dd><?= $esc($valor) ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                        <?php endif; ?>
                    </details>
                <?php endforeach; ?>
            </div>
            <nav class="excel-paginas" aria-label="Páginas de la revisión" hidden>
                <button type="button" class="com-cliente-button com-cliente-button-secondary" data-pagina="-1">Anterior</button>
                <button type="button" class="com-cliente-button com-cliente-button-secondary" data-pagina="1">Siguiente</button>
            </nav>
        </section>
        <?php if ($permitir): ?>
            <form class="com-cliente-card excel-carga excel-confirmar" action="<?= $url ?>" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="paso" value="confirmar">
                <input type="hidden" name="token" value="<?= $token ?>">
                <h2>Confirma la importación</h2>
                <p>Elige el mismo archivo que revisaste. Si lo modificaste, vuelve a revisarlo antes de confirmar.</p>
                <label class="excel-archivo" for="excel-archivo">Archivo revisado
                    <input type="file" id="excel-archivo" name="archivo" required accept=".xlsx" data-limite="<?= (int)$importador['maxBytes'] ?>">
                </label>
                <label class="excel-aceptar">
                    <input type="checkbox" required>
                    <span>Confirmo el alta de <?= (int)$vista['listas'] ?> clientes en <strong><?= $empresa ?></strong>.</span>
                </label>
                <button type="submit" class="com-cliente-button com-cliente-button-primary">Confirmar importación</button>
                <a class="com-cliente-button com-cliente-button-secondary" href="<?= $url ?>">Revisar otro archivo</a>
            </form>
        <?php else: ?>
            <a class="com-cliente-button com-cliente-button-primary" href="<?= $url ?>">Revisar archivo corregido</a>
        <?php endif; ?>
    <?php endif; ?>
</section>

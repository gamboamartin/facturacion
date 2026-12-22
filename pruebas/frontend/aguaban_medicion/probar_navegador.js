'use strict';

const assert = require('assert').strict;
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE
    || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');

const datos = JSON.parse(fs.readFileSync(0, 'utf8'));
const base = 'http://aguaban-medicion.test';
const casos = [];
const errores = [];
const lecturasOcr = [];
let externas = 0;

async function abrir(contexto, modo, ancho = 1280) {
    const pagina = await contexto.newPage({ viewport: { width: ancho, height: 950 } });
    await pagina.setViewportSize({ width: ancho, height: 950 });
    pagina.on('pageerror', (error) => errores.push(error.message));
    await pagina.goto(`${base}/index.php?modo_fixture=${modo}`);
    return pagina;
}

async function comprobarDesborde(pagina, modo) {
    const dimensiones = await pagina.evaluate(() => [document.documentElement.scrollWidth, innerWidth]);
    assert.ok(dimensiones[0] <= dimensiones[1] + 1, `Desborde de ${modo}: ${dimensiones.join(', ')}`);
}

async function enviarFormulario(pagina, selector, etiqueta) {
    await pagina.locator(selector).evaluate((formulario) => {
        formulario.addEventListener('submit', (evento) => {
            evento.preventDefault();
            window.operacion = Object.fromEntries(Array.from(new FormData(formulario)).map(([campo, valor]) =>
                [campo, typeof valor === 'string' ? valor : valor.name]));
        }, { once: true });
    });
    await pagina.locator(selector).getByRole('button', { name: etiqueta }).click();
    return pagina.evaluate(() => window.operacion);
}

async function pruebaLista(contexto) {
    const lista = await abrir(contexto, 'lista');
    const enlace = new URL(await lista.getByRole('link', { name: /Punto Costa Norte/ }).getAttribute('href'), base);
    assert.equal(enlace.searchParams.get('registro_id'), '7');
    assert.equal(enlace.searchParams.get('accion'), 'consulta');
    assert.equal(await lista.getByRole('search').locator('[name=session_id]').inputValue(), 'prueba');
    assert.equal(await lista.getByRole('link', { name: 'Más puntos' }).count(), 1);
    const vacio = await abrir(contexto, 'vacio');
    assert.ok(await vacio.getByText('Aún no hay puntos disponibles.').isVisible());
    await lista.setViewportSize({ width: 390, height: 950 });
    await comprobarDesborde(lista, 'lista');
    await lista.screenshot({ path: path.join(datos.salida, 'lista-390.png'), fullPage: true });
    casos.push('lista_nativa_busqueda_paginacion_y_sin_desborde');
    await vacio.close();
    await lista.close();
}

async function pruebaCaptura(contexto) {
    const pagina = await abrir(contexto, 'consulta');
    await pagina.screenshot({ path: path.join(datos.salida, 'consulta-1280.png'), fullPage: true });
    await pagina.locator('#am-medidor').selectOption('42');
    await pagina.getByRole('radio', { name: 'Mañana' }).check();
    await pagina.locator('#am-dia-operacion').fill('2026-11-28');
    await pagina.locator('#am-dia-operacion').dispatchEvent('change');
    assert.equal(await pagina.locator('#am-hora-operacion').inputValue(), '2026-11-28T16:00');
    await pagina.locator('#am-valor').fill('120,205');
    const datosPost = await enviarFormulario(pagina, '[data-am-captura]', 'Guardar lectura');
    assert.equal(datosPost.medidor_id, '42');
    assert.equal(datosPost.turno, 'manana');
    assert.equal(datosPost.lectura_actual, '120,205');
    assert.equal(datosPost.csrf, 'csrf-ficticio');
    assert.equal(datosPost.fecha_programada, '2026-11-28');
    casos.push('captura_control_contraste_fecha_turno_y_csrf');

    const configuracion = pagina.getByRole('link', { name: 'Configurar cliente y equipos' });
    const destino = new URL(await configuracion.getAttribute('href'), base);
    assert.equal(destino.searchParams.get('seccion'), 'aguaban_punto_medicion');
    assert.equal(destino.searchParams.get('registro_id'), '7');
    casos.push('consulta_autorizada_abre_configuracion_del_mismo_punto');

    await pagina.setViewportSize({ width: 390, height: 950 });
    await comprobarDesborde(pagina, 'consulta');
    const historial = pagina.getByRole('region', { name: 'Historial de lecturas' });
    assert.equal(await historial.locator('table').count(), 1);
    assert.ok(await historial.evaluate((elemento) => elemento.scrollWidth <= elemento.clientWidth + 1));
    assert.ok(await historial.getByRole('link', { name: 'Detalle y evidencias de la lectura 20' }).isVisible());
    assert.ok(await pagina.getByText('Total preliminar. Aún hay intervalos por revisar.').isVisible());
    const diferencia = pagina.locator('.am-aclaracion');
    await diferencia.locator('summary').click();
    assert.equal(await diferencia.locator('[name=huella]').inputValue(), 'a'.repeat(64));
    assert.equal(await diferencia.locator('[name=modo]').inputValue(), 'mensual');
    assert.ok(await pagina.getByText('El cero indica consumo medido').isVisible());
    assert.equal(await pagina.getByRole('button', { name: 'Confirmar cierre' }).count(), 0);
    casos.push('consumo_reconoce_cero_ausencia_y_aclaracion_acotada');
    await pagina.close();

    const cisterna = await abrir(contexto, 'cisterna', 390);
    assert.ok(await cisterna.locator('label[for=am-valor]').getByText('Altura registrada (m)').isVisible());
    assert.ok(await cisterna.getByRole('link', { name: 'Capturar lectura' }).isVisible());
    assert.equal(await cisterna.locator('#am-consumo').count(), 0);
    assert.equal(await cisterna.locator('#am-cierres').count(), 0);
    await comprobarDesborde(cisterna, 'cisterna');
    casos.push('cisterna_captura_altura_sin_cierre_en_metros_cubicos');
    await cisterna.close();
}

async function pruebaEvidencia(contexto) {
    const pagina = await abrir(contexto, 'evidencia', 390);
    await comprobarDesborde(pagina, 'evidencias');
    const seccion = pagina.locator('#am-evidencias');
    assert.equal(await seccion.locator('input[name=lectura_id]').first().inputValue(), '20');
    assert.equal(await seccion.getByRole('link', { name: /Abrir .*otra pestaña/ }).count(), 2);
    assert.equal(await seccion.getByRole('link', { name: /Descargar/ }).count(), 2);
    assert.equal(await seccion.getByText('Archivo no disponible').count(), 1);
    assert.equal(await seccion.locator('img[src=x]').count(), 0);

    const archivo = seccion.locator('input[type=file]');
    await archivo.setInputFiles({ name: 'video-grande.mp4', mimeType: 'video/mp4', buffer: Buffer.alloc(1025) });
    assert.ok(await seccion.getByText('Elige un archivo más pequeño o reduce su tamaño.').isVisible());
    assert.equal(await archivo.evaluate((input) => input.checkValidity()), false);
    await archivo.setInputFiles({ name: 'video.mp4', mimeType: 'video/mp4', buffer: Buffer.alloc(960) });
    const datosPost = await enviarFormulario(pagina, '[data-am-carga]', 'Adjuntar archivo');
    assert.equal(datosPost.archivo, 'video.mp4');
    assert.equal(datosPost.lectura_id, '20');

    await seccion.getByText('Revisar o corregir lectura').click();
    assert.equal(await seccion.locator('#am-valor-corregido').isVisible(), false);
    await seccion.locator('#am-decision').selectOption('corregir');
    assert.ok(await seccion.locator('#am-valor-corregido').isVisible());
    assert.equal(await seccion.locator('#am-valor-corregido').evaluate((input) => input.required), true);
    await pagina.screenshot({ path: path.join(datos.salida, 'evidencia-390.png'), fullPage: true });
    casos.push('evidencia_por_lectura_con_tamano_vista_y_revision');
    await pagina.close();

    const sinPermiso = await abrir(contexto, 'sin_permiso');
    assert.equal(await sinPermiso.getByRole('link', { name: 'Capturar lectura' }).count(), 0);
    assert.equal(await sinPermiso.getByRole('link', { name: 'Configurar cliente y equipos' }).count(), 0);
    assert.equal(await sinPermiso.getByRole('link', { name: /Descargar/ }).count(), 0);
    assert.equal(await sinPermiso.locator('form[method=post]').count(), 0);
    assert.equal(await sinPermiso.locator('img').count(), 0);
    casos.push('interfaz_oculta_mutaciones_y_descarga_sin_permiso');
    await sinPermiso.close();

    const cerrada = await abrir(contexto, 'evidencia_cerrada');
    assert.ok(await cerrada.getByText('Periodo cerrado. Los archivos se conservan para consulta.').isVisible());
    assert.equal(await cerrada.getByRole('link', { name: /Descargar/ }).count(), 2);
    assert.equal(await cerrada.locator('#am-evidencias form').count(), 0);
    casos.push('lectura_de_periodo_cerrado_conserva_consulta_sin_escritura');
    await cerrada.close();
}

async function pruebaError(contexto) {
    const pagina = await abrir(contexto, 'error');
    const alerta = pagina.getByRole('alert');
    assert.ok(await alerta.isVisible());
    assert.equal(await alerta.evaluate((elemento) => document.activeElement === elemento), true);
    assert.equal(await pagina.locator('#am-medidor').inputValue(), '42');
    assert.equal(await pagina.locator('#am-valor').inputValue(), '12,005');
    assert.equal(await pagina.locator('img[src=x]').count(), 0);
    assert.ok((await pagina.locator('#am-nota').inputValue()).startsWith('<img src=x'));
    casos.push('error_recupera_entrada_escapada_y_mueve_el_foco');
    await pagina.close();
}

async function pruebaPrefactura(contexto) {
    const cierreListo = await abrir(contexto, 'cierre_listo');
    const datosCierre = await enviarFormulario(cierreListo, 'form[action*="accion=cerrar_periodo"]', 'Confirmar cierre');
    assert.equal(datosCierre.desde, '2026-11-01');
    assert.equal(datosCierre.hasta, '2026-11-30');
    assert.equal(datosCierre.csrf, 'csrf-ficticio');
    casos.push('cierre_conciliado_confirma_el_rango_con_csrf');
    await cierreListo.close();

    const asociar = await abrir(contexto, 'asociar');
    await asociar.locator('#am-prefactura-id').selectOption('82');
    const primera = asociar.locator('#am-partida optgroup[data-am-grupo="81"]');
    assert.equal(await primera.evaluate((grupo) => grupo.hidden && grupo.disabled), true);
    await asociar.locator('#am-partida').selectOption({ label: '1. Revisión adicional · Cantidad: 1' });
    const datosAsociar = await enviarFormulario(asociar, '[data-am-asociar]', 'Asociar borrador');
    assert.equal(datosAsociar.cierre_id, '30');
    assert.equal(datosAsociar.prefactura_id, '82');
    assert.equal(datosAsociar.partida, '1');
    casos.push('cierre_elige_borrador_y_partida_del_mismo_borrador');
    await asociar.close();

    const enviar = await abrir(contexto, 'enviar', 390);
    assert.ok(await enviar.getByRole('link', { name: 'Abrir prefactura' }).isVisible());
    await enviar.locator('#am-etapa-56').selectOption('contabilidad');
    const primeraEtapa = enviar.locator('#am-documento-56 optgroup[data-am-grupo=operacion]');
    assert.equal(await primeraEtapa.evaluate((grupo) => grupo.hidden && grupo.disabled), true);
    await enviar.locator('#am-documento-56').selectOption('cierre');
    const datosEnviar = await enviarFormulario(enviar, '.am-envio-rf', 'Enviar a revisión RF-04');
    assert.equal(datosEnviar.cierre_id, '31');
    assert.equal(datosEnviar['asignaciones[56][etapa]'], 'contabilidad');
    assert.equal(datosEnviar['asignaciones[56][documento_codigo]'], 'cierre');
    await comprobarDesborde(enviar, 'envío RF-04');
    casos.push('rf04_clasifica_evidencias_por_etapa_autorizada');
    await enviar.close();

    const reenviar = await abrir(contexto, 'reenviar');
    assert.ok(await reenviar.getByText(/La prefactura fue devuelta/).isVisible());
    assert.ok(await reenviar.getByRole('button', { name: 'Reenviar a revisión RF-04' }).isVisible());
    casos.push('rf04_permite_reenviar_una_prefactura_devuelta');
    await reenviar.close();
}

async function fotoFicticia(pagina) {
    const base64 = await pagina.evaluate(() => {
        const lienzo = document.createElement('canvas');
        lienzo.width = 480;
        lienzo.height = 120;
        const dibujo = lienzo.getContext('2d');
        dibujo.fillStyle = '#e3e9e8';
        dibujo.fillRect(0, 0, 480, 120);
        dibujo.font = '70px monospace';
        dibujo.fillStyle = '#111827';
        dibujo.fillText('001234', 108, 85);
        return lienzo.toDataURL('image/png').split(',')[1];
    });
    return { name: 'foto-visor-original.png', mimeType: 'image/png', buffer: Buffer.from(base64, 'base64') };
}

async function esperaValor(pagina, valor) {
    try {
        await pagina.waitForFunction((esperado) => document.querySelector('#am-valor').value === esperado, valor);
    } catch (error) {
        const estado = await pagina.locator('#am-ocr-estado').textContent();
        throw new Error(estado + ' | ' + errores.join(', ') + ' | solicitudes ' + lecturasOcr.length, { cause: error });
    }
}

function jpegDeOcr(cuerpo) {
    const inicio = cuerpo.indexOf('\xff\xd8');
    const final = cuerpo.indexOf('\xff\xd9', inicio);
    assert.ok(inicio >= 0 && final > inicio);
    return cuerpo.slice(inicio, final + 2);
}

async function pruebaOcr(contexto) {
    const pagina = await abrir(contexto, 'ocr');
    const visor = await fotoFicticia(pagina);
    const fotoGrande = { ...visor, buffer: Buffer.concat([visor.buffer, Buffer.alloc(2 * 1024 * 1024)]) };
    await pagina.locator('#am-medidor').selectOption('41');
    await pagina.locator('#am-foto-lectura').setInputFiles(fotoGrande);
    await esperaValor(pagina, '123.4');
    assert.ok(await pagina.getByText('Lectura propuesta 123.4. Compárala con la foto antes de guardar.').isVisible());
    assert.ok(lecturasOcr[0].includes('name="medidor_id"\r\n\r\n41'));
    assert.ok(lecturasOcr[0].includes('csrf-ficticio'));
    assert.ok(lecturasOcr[0].includes('filename="visor.jpg"'));
    assert.ok(!lecturasOcr[0].includes(visor.name));
    assert.ok(await pagina.getByRole('button', { name: 'Guardar lectura' }).isEnabled());
    await pagina.getByRole('radio', { name: 'Mañana' }).check();
    const datosPost = await enviarFormulario(pagina, '[data-am-captura]', 'Guardar lectura');
    assert.equal(datosPost.lectura_actual, '123.4');
    assert.equal(datosPost.foto_lectura, visor.name);
    assert.equal(await pagina.locator('[data-am-captura]').getAttribute('enctype'), 'multipart/form-data');
    casos.push('ocr_precarga_lectura_y_conserva_la_foto_original');
    await pagina.close();

    const edicion = await abrir(contexto, 'ocr');
    await edicion.locator('#am-medidor').selectOption('41');
    await edicion.locator('#am-valor').fill('150.2');
    await edicion.locator('#am-foto-lectura').setInputFiles(visor);
    const aplicar = edicion.getByRole('button', { name: 'Usar 123.4' });
    await aplicar.waitFor();
    assert.equal(await edicion.locator('#am-valor').inputValue(), '150.2');
    await aplicar.click();
    await esperaValor(edicion, '123.4');
    await edicion.locator('#am-medidor').selectOption('42');
    await edicion.getByText('No se pudo confirmar la lectura. Ajusta el recorte o escribe el acumulado.').waitFor();
    assert.equal(await edicion.locator('#am-valor').inputValue(), '');
    await edicion.locator('#am-valor').fill('160.23');
    await edicion.locator('#am-medidor').selectOption('41');
    await edicion.getByRole('button', { name: 'Usar 123.4' }).waitFor();
    assert.equal(await edicion.locator('#am-valor').inputValue(), '160.23');
    casos.push('ocr_conserva_edicion_manual_y_limpia_sugerencia_al_cambiar_medidor');
    await edicion.close();

    const soloLectura = await abrir(contexto, 'ocr_solo_lectura', 390);
    await soloLectura.locator('#am-medidor').selectOption('41');
    await soloLectura.locator('#am-foto-lectura').setInputFiles(visor);
    await esperaValor(soloLectura, '123.4');
    await comprobarDesborde(soloLectura, 'OCR móvil');
    await soloLectura.getByText('Ajustar recorte', { exact: true }).click();
    const margen = soloLectura.getByRole('slider', { name: 'Margen izquierdo' });
    await margen.focus();
    await margen.press('ArrowRight');
    await soloLectura.getByText(/Recorte ajustado/).waitFor();
    const ultimoRecorte = jpegDeOcr(lecturasOcr.at(-1));
    await soloLectura.getByRole('button', { name: 'Leer foto', exact: true }).click();
    await esperaValor(soloLectura, '123.4');
    assert.notEqual(jpegDeOcr(lecturasOcr.at(-1)), ultimoRecorte);
    assert.equal(await soloLectura.locator('#am-foto-lectura').getAttribute('name'), null);
    assert.equal(await soloLectura.locator('[data-am-captura]').getAttribute('enctype'), null);
    await soloLectura.screenshot({ path: path.join(datos.salida, 'ocr-390.png'), fullPage: true });
    casos.push('ocr_permiso_de_captura_sin_adjuntar_y_sin_desborde');
    await soloLectura.close();
}

async function pruebaOcrOpenai(contexto) {
    const pagina = await abrir(contexto, 'ocr', 390);
    const valor = pagina.locator('#am-valor');
    const estado = pagina.locator('#am-ocr-estado');
    const foto = await fotoFicticia(pagina);
    await pagina.route(/ocr=1(?:&|$)/, (ruta) => ruta.fulfill({ json: {
        exito: true,
        estado: 'discrepancia',
        lectura: '123.4',
        proveedor_revision: 'openai',
        candidatos: [
            { origen: 'principal', lectura: '123.4' },
            { origen: 'revision', lectura: '123.8' },
        ],
    } }));
    await pagina.locator('#am-medidor').selectOption('41');
    await pagina.locator('#am-foto-lectura').setInputFiles(foto);
    const aplicar = pagina.getByRole('button', { name: 'Usar 123.4' });
    await aplicar.waitFor();
    assert.equal(await valor.inputValue(), '');
    assert.match(await estado.textContent(), /Las lecturas difieren\. OCR: 123\.4\. OpenAI: 123\.8\. Lectura propuesta 123\.4\./);
    await valor.fill('123.6');
    assert.equal(await valor.inputValue(), '123.6');
    await aplicar.click();
    await esperaValor(pagina, '123.4');
    assert.match(await estado.textContent(), /Las lecturas difieren\..*Compárala con la foto antes de guardar\./);
    await comprobarDesborde(pagina, 'discrepancia OCR y OpenAI');
    casos.push('ocr_openai_discrepancia_muestra_ambas_y_exige_elegir_la_sugerencia');
    await pagina.close();

    const acuerdo = await abrir(contexto, 'ocr');
    await acuerdo.route(/ocr=1(?:&|$)/, (ruta) => ruta.fulfill({ json: {
        exito: true, estado: 'coincide', lectura: '123.4', proveedor_revision: 'openai',
    } }));
    await acuerdo.locator('#am-medidor').selectOption('41');
    await acuerdo.locator('#am-foto-lectura').setInputFiles(foto);
    await esperaValor(acuerdo, '123.4');
    assert.match(await acuerdo.locator('#am-ocr-estado').textContent(), /Coinciden OCR y OpenAI\./);
    casos.push('ocr_openai_coincidencia_precarga_la_lectura_editable');
    await acuerdo.close();
}

async function principal() {
    const navegador = await chromium.launch({
        executablePath: process.env.CHROME_BIN || '/opt/google/chrome/chrome', headless: true,
        args: ['--no-sandbox', '--disable-dev-shm-usage'],
    });
    const contexto = await navegador.newContext();
    contexto.setDefaultTimeout(5500);
    await contexto.route('**/*', async (ruta) => {
        const url = new URL(ruta.request().url());
        const pagina = datos.paginas[url.searchParams.get('modo_fixture')];
        if (url.origin === base && url.pathname === '/index.php' && pagina) {
            return ruta.fulfill({ contentType: 'text/html', body: pagina });
        }
        if (url.origin === base && url.pathname === '/css/aguaban_medicion/operacion.css') {
            return ruta.fulfill({ contentType: 'text/css', body: datos.css });
        }
        if (url.origin === base && url.pathname === '/js/aguaban_medicion/operacion.js') {
            return ruta.fulfill({ contentType: 'application/javascript', body: datos.js });
        }
        if (url.origin === base && url.pathname === '/js/aguaban_medicion/lectura_ocr.js') {
            return ruta.fulfill({ contentType: 'application/javascript', body: datos.ocr });
        }
        if (url.origin === base && url.searchParams.get('ocr') === '1') {
            assert.equal(ruta.request().method(), 'POST');
            const cuerpo = ruta.request().postDataBuffer().toString('latin1');
            lecturasOcr.push(cuerpo);
            const coincide = cuerpo.includes('name="medidor_id"\r\n\r\n41');
            return ruta.fulfill({ json: { exito: true, estado: coincide ? 'coincide' : 'revisar', lectura: coincide ? '123.4' : null } });
        }
        if (url.origin === base && url.searchParams.get('accion') === 'descargar_evidencia') {
            const figura = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/aj/1YUAAAAASUVORK5CYII=', 'base64');
            return ruta.fulfill({ contentType: 'image/png', body: figura });
        }
        externas++;
        return ruta.abort();
    });
    try {
        await pruebaLista(contexto);
        await pruebaCaptura(contexto);
        await pruebaEvidencia(contexto);
        await pruebaError(contexto);
        await pruebaPrefactura(contexto);
        await pruebaOcr(contexto);
        await pruebaOcrOpenai(contexto);
        assert.deepEqual(errores, []);
        console.log(JSON.stringify({ estado: 'PASS_AGUABAN_MEDICION_UI', casos, solicitudes_externas: externas }));
    } finally {
        await navegador.close();
    }
}

principal().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});

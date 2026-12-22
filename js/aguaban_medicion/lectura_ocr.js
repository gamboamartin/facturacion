(() => {
    'use strict';

    const panel = document.querySelector('[data-am-ocr]');
    if (!panel || !window.fetch || !window.AbortController) {
        return;
    }

    const formulario = panel.closest('form');
    const medidor = formulario.elements.medidor_id;
    const valor = formulario.elements.lectura_actual;
    const foto = panel.querySelector('#am-foto-lectura');
    const estado = panel.querySelector('#am-ocr-estado');
    const fotoVista = panel.querySelector('[data-am-ocr-preview]');
    const imagen = panel.querySelector('[data-am-ocr-imagen]');
    const recorte = panel.querySelector('[data-am-ocr-recorte]');
    const leer = panel.querySelector('[data-am-ocr-repetir]');
    const quitar = panel.querySelector('[data-am-ocr-quitar]');
    const aplicar = panel.querySelector('[data-am-ocr-aplicar]');
    const opuesto = { izquierda: 'derecha', derecha: 'izquierda', superior: 'inferior', inferior: 'superior' };
    const margenes = Object.fromEntries(Array.from(panel.querySelectorAll('[data-am-ocr-margen]'))
        .map((campo) => [campo.dataset.amOcrMargen, campo]));
    const maximoRecorte = Number(panel.dataset.amOcrMax);
    const maximoFoto = Number(panel.dataset.amFotoMax);

    let fotoUrl = '';
    let peticion = null;
    let espera = null;
    let secuencia = 0;
    let sugerencia = null;
    let valorAutomatico = null;
    let edicionManual = false;

    function cancelarLectura() {
        secuencia += 1;
        window.clearTimeout(espera);
        peticion?.abort();
        peticion = null;
        sugerencia = null;
        aplicar.hidden = true;
    }

    function limpiarValorAutomatico() {
        if (valorAutomatico !== null && valor.value === valorAutomatico) {
            valor.value = '';
        }
        valorAutomatico = null;
    }

    function retiraFoto() {
        cancelarLectura();
        limpiarValorAutomatico();
        if (fotoUrl) {
            URL.revokeObjectURL(fotoUrl);
            fotoUrl = '';
        }
        imagen.removeAttribute('src');
        fotoVista.hidden = true;
    }

    function actualizaMarco() {
        for (const [lado, campo] of Object.entries(margenes)) {
            recorte.style.setProperty('--am-ocr-' + lado, campo.value + '%');
        }
    }

    function preparaMargen(lado, campo) {
        campo.addEventListener('input', () => {
            campo.value = Math.min(Number(campo.value), 90 - Number(margenes[opuesto[lado]].value));
            actualizaMarco();
            cancelarLectura();
            limpiarValorAutomatico();
            estado.textContent = 'Recorte ajustado. Pulsa «Leer foto» para volver a intentar.';
        });
    }

    function recortaImagen() {
        const ancho = imagen.naturalWidth;
        const alto = imagen.naturalHeight;
        const x = ancho * (Number(margenes.izquierda.value) / 100);
        const y = alto * (Number(margenes.superior.value) / 100);
        const regionAncho = ancho - x - ancho * (Number(margenes.derecha.value) / 100);
        const regionAlto = alto - y - alto * (Number(margenes.inferior.value) / 100);
        const escala = Math.min(1, 1280 / Math.max(regionAncho, regionAlto));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(regionAncho * escala));
        canvas.height = Math.max(1, Math.round(regionAlto * escala));
        const contexto = canvas.getContext('2d', { alpha: false });
        contexto.drawImage(imagen, x, y, regionAncho, regionAlto, 0, 0, canvas.width, canvas.height);
        return new Promise((resuelve) => canvas.toBlob(resuelve, 'image/jpeg', .88));
    }

    function aplicaSugerencia() {
        if (sugerencia === null) {
            return;
        }
        valor.value = sugerencia.lectura;
        valorAutomatico = sugerencia.lectura;
        aplicar.hidden = true;
        estado.textContent = sugerencia.mensaje + ' Compárala con la foto antes de guardar.';
    }

    function esLectura(valor) {
        return typeof valor === 'string' && /^[0-9]{1,9}(?:[.][0-9]{1,3})?$/.test(valor);
    }

    function mensajePropuesta(resultado) {
        const propuesta = 'Lectura propuesta ' + resultado.lectura + '.';
        if (resultado.proveedor_revision !== 'openai') {
            return propuesta;
        }
        if (resultado.estado === 'coincide') {
            return 'Coinciden OCR y OpenAI. ' + propuesta;
        }
        if (resultado.estado === 'discrepancia' && Array.isArray(resultado.candidatos)) {
            const principal = resultado.candidatos.find((candidato) => candidato?.origen === 'principal')?.lectura;
            const revision = resultado.candidatos.find((candidato) => candidato?.origen === 'revision')?.lectura;
            if (esLectura(principal) && esLectura(revision)) {
                return 'Las lecturas difieren. OCR: ' + principal + '. OpenAI: ' + revision + '. ' + propuesta;
            }
        }
        return resultado.estado === 'discrepancia' ? 'Las lecturas difieren. ' + propuesta : propuesta;
    }

    function presentaResultado(resultado) {
        if (!esLectura(resultado.lectura) || resultado.estado === 'revisar' || resultado.estado === 'ilegible') {
            estado.textContent = resultado.estado === 'revisar'
                ? 'No se pudo confirmar la lectura. Ajusta el recorte o escribe el acumulado.'
                : 'No se obtuvo una lectura clara. Ajusta el recorte o escribe el acumulado.';
            return;
        }
        sugerencia = { lectura: resultado.lectura, mensaje: mensajePropuesta(resultado) };
        if (resultado.estado !== 'discrepancia' && !edicionManual && valor.value === '') {
            aplicaSugerencia();
            return;
        }
        aplicar.textContent = 'Usar ' + sugerencia.lectura;
        aplicar.hidden = false;
        estado.textContent = sugerencia.mensaje + (valor.value === ''
            ? ' Compárala con la foto antes de usarla.' : ' Se conserva el valor del formulario.');
    }

    async function solicitaLectura(archivo, control) {
        const datos = new FormData();
        datos.append('csrf', formulario.elements.csrf.value);
        datos.append('medidor_id', medidor.value);
        datos.append('archivo', archivo, 'visor.jpg');
        const respuesta = await fetch(panel.dataset.amOcrUrl, {
            method: 'POST',
            body: datos,
            headers: { Accept: 'application/json' },
            signal: control.signal
        });
        if (respuesta.status === 413) {
            throw new Error('La foto supera el límite de carga.');
        }
        const resultado = await respuesta.json();
        if (!respuesta.ok || resultado.exito !== true) {
            throw new Error(typeof resultado.mensaje === 'string' ? resultado.mensaje : 'No se pudo obtener una lectura.');
        }
        return resultado;
    }

    function informaFalla(error) {
        const mensaje = error instanceof SyntaxError || error instanceof TypeError || error.name === 'AbortError'
            ? 'La lectura automática no está disponible.' : error.message;
        estado.textContent = mensaje + ' Puedes escribir el acumulado.';
    }

    function programaLectura() {
        window.clearTimeout(espera);
        espera = window.setTimeout(analizaFoto, 180);
    }

    async function analizaFoto() {
        cancelarLectura();
        if (!fotoUrl || !imagen.naturalWidth || !medidor.value) {
            estado.textContent = 'Selecciona el medidor para leer la foto.';
            return;
        }
        const turnoSolicitud = secuencia;
        const control = new AbortController();
        peticion = control;
        estado.textContent = 'Leyendo los dígitos…';
        const plazo = window.setTimeout(() => control.abort(), 15000);
        try {
            const archivo = await recortaImagen();
            if (turnoSolicitud !== secuencia) {
                return;
            }
            if (!archivo || archivo.size > maximoRecorte) {
                throw new Error('No se pudo preparar el recorte. Reduce el área o elige otra foto.');
            }
            const resultado = await solicitaLectura(archivo, control);
            if (turnoSolicitud === secuencia) {
                presentaResultado(resultado);
            }
        } catch (error) {
            if (turnoSolicitud === secuencia) {
                informaFalla(error);
            }
        } finally {
            window.clearTimeout(plazo);
            if (peticion === control) {
                peticion = null;
            }
        }
    }

    async function muestraFoto() {
        retiraFoto();
        const archivo = foto.files.item(0);
        if (!archivo) {
            estado.textContent = '';
            return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(archivo.type) || archivo.size > maximoFoto) {
            foto.value = '';
            estado.textContent = 'Elige una foto JPG, PNG o WebP dentro del límite permitido.';
            return;
        }
        for (const margen of Object.values(margenes)) {
            margen.value = 0;
        }
        actualizaMarco();
        const url = URL.createObjectURL(archivo);
        fotoUrl = url;
        imagen.src = url;
        try {
            await imagen.decode();
            if (fotoUrl === url) {
                fotoVista.hidden = false;
                programaLectura();
            }
        } catch {
            if (fotoUrl === url) {
                retiraFoto();
                foto.value = '';
                estado.textContent = 'No se pudo abrir la foto. Elige otro archivo o escribe la lectura.';
            }
        }
    }

    panel.hidden = false;
    foto.addEventListener('change', muestraFoto);
    leer.addEventListener('click', analizaFoto);
    aplicar.addEventListener('click', aplicaSugerencia);
    quitar.addEventListener('click', () => {
        foto.value = '';
        retiraFoto();
        estado.textContent = 'Foto retirada.';
        foto.focus();
    });
    medidor.addEventListener('change', () => {
        cancelarLectura();
        limpiarValorAutomatico();
        if (fotoUrl && imagen.naturalWidth) {
            programaLectura();
        }
    });
    valor.addEventListener('input', () => {
        edicionManual = true;
        valorAutomatico = null;
    });
    formulario.addEventListener('submit', cancelarLectura);
    Object.entries(margenes).forEach(([lado, campo]) => preparaMargen(lado, campo));
})();

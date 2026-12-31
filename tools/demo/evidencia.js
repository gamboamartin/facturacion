'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const { isDeepStrictEqual } = require('node:util');

const fps = 12;

/** Vídeo del viewport mediante CDP. El navegador no graba el formulario de ingreso. */
async function video(page, carpeta) {
    const cdp = await page.context().newCDPSession(page);
    const destino = path.join(carpeta, 'recorrido.mp4');
    const ffmpeg = spawn('ffmpeg', ['-v', 'error', '-nostdin', '-f', 'image2pipe', '-framerate', String(fps),
        '-vcodec', 'mjpeg', '-i', 'pipe:0', '-an', '-c:v', 'libx264', '-preset', 'veryfast',
        '-pix_fmt', 'yuv420p', '-movflags', '+faststart', destino], { stdio: ['pipe', 'ignore', 'ignore'] });
    const fin = once(ffmpeg, 'close').catch(() => [1]);
    let ultimo;
    let tiempo;
    let error = false;
    ffmpeg.stdin.on('error', () => { error = true; });
    function completar() {
        if (!ultimo) return;
        const ahora = performance.now();
        const cuadros = Math.min(24, Math.floor((ahora - tiempo) * fps / 1000));
        for (let i = 0; i < cuadros; i++) ffmpeg.stdin.write(ultimo);
        tiempo += cuadros * 1000 / fps;
    }
    cdp.on('Page.screencastFrame', evento => {
        cdp.send('Page.screencastFrameAck', { sessionId: evento.sessionId }).catch(() => { error = true; });
        if (ffmpeg.stdin.writableEnded) return;
        completar();
        ultimo = Buffer.from(evento.data, 'base64');
        tiempo ??= performance.now();
    });
    try {
        await cdp.send('Page.startScreencast', { format: 'jpeg', quality: 90 });
    } catch (e) {
        ffmpeg.stdin.end();
        await fin;
        throw e;
    }
    return async () => {
        await cdp.send('Page.stopScreencast').catch(() => { error = true; });
        completar();
        ffmpeg.stdin.end();
        const [codigo] = await fin;
        if (codigo !== 0 || error || !ultimo) throw new Error('Grabación incompleta');
    };
}

function registrar(page, carpeta, trabajo, verificar) {
    return async (etiqueta, esperado, observado, selector) => {
        verificar();
        const foco = typeof selector === 'string' ? page.locator(selector) : selector;
        await foco.evaluate(el => el.scrollIntoView({ block: 'center' }));
        await page.waitForTimeout(450);
        // Un valor inesperado podría proceder de un registro ajeno. Solo se conserva la comparación.
        const coincide = isDeepStrictEqual(esperado, observado);
        const paso = { etiqueta, esperado, observado: coincide ? observado : 'Distinto del caso autorizado' };
        trabajo.pasos.push(paso);
        if (!coincide) throw new Error('Resultado inesperado');
        if (trabajo.salidas.includes('png')) {
            paso.archivo = String(trabajo.pasos.length).padStart(2, '0') + '.png';
            await page.screenshot({ path: path.join(carpeta, paso.archivo), animations: 'disabled' });
        }
        await page.waitForTimeout(700);
        verificar();
    };
}

module.exports = { video, registrar };

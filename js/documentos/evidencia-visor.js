(function () {
    'use strict';
    if (window.fcEvidenceViewerReady) return;
    window.fcEvidenceViewerReady = true;
    const dialog = document.querySelector('[data-evidence-dialog]');
    const safeUrl = value => {
        try { const url = new URL(value, location.href); return /^https?:$/.test(url.protocol) && url.origin === location.origin && !url.username && !url.password ? url.href : null; }
        catch (_) { return null; }
    };
    document.querySelectorAll('[data-evidence-group]').forEach(group => {
        const cards = Array.from(group.querySelectorAll('[data-evidence-card]'));
        const search = group.querySelector('[data-evidence-search]');
        const origin = group.querySelector('[data-evidence-origin]');
        const count = group.querySelector('[data-evidence-results]');
        const empty = group.querySelector('[data-evidence-no-results]');
        const normalize = text => String(text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
        const filter = () => {
            const query = normalize(search ? search.value.trim() : '');
            let visible = 0;
            cards.forEach(card => {
                const match = normalize(card.dataset.evidenceSearchText || card.textContent).includes(query) && (!origin || !origin.value || card.dataset.evidenceSource === origin.value);
                card.hidden = !match; if (match) visible++;
            });
            if (count) count.textContent = visible + ' de ' + cards.length + (cards.length === 1 ? ' archivo' : ' archivos');
            if (empty) empty.hidden = visible !== 0 || cards.length === 0;
        };
        if (search) search.addEventListener('input', filter);
        if (origin) origin.addEventListener('change', filter);
        filter();
    });
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const title = dialog.querySelector('[data-evidence-title]');
    const description = dialog.querySelector('[data-evidence-description]');
    const position = dialog.querySelector('[data-evidence-position]');
    const preview = dialog.querySelector('[data-evidence-preview]');
    const download = dialog.querySelector('[data-evidence-download]');
    const newTab = dialog.querySelector('[data-evidence-new-tab]');
    const previous = dialog.querySelector('[data-evidence-previous]');
    const next = dialog.querySelector('[data-evidence-next]');
    const close = dialog.querySelector('[data-evidence-close]');
    let items = [], index = 0, invoker = null, request = null, objectUrl = null, generation = 0;
    const clear = () => {
        generation++;
        if (request) request.abort(); request = null;
        preview.replaceChildren();
        if (objectUrl) URL.revokeObjectURL(objectUrl); objectUrl = null;
        preview.setAttribute('aria-busy', 'false');
    };
    const message = text => { const p = document.createElement('p'); p.className = 'ev-preview-message'; p.setAttribute('role', 'status'); p.textContent = text; preview.replaceChildren(p); };
    const show = async selected => {
        clear(); index = selected;
        const item = items[index]; if (!item) return;
        const url = safeUrl(item.dataset.evidencePreviewUrl || item.href);
        const downloadUrl = safeUrl(item.dataset.evidenceDownloadUrl || item.href);
        title.textContent = item.dataset.evidenceName || item.textContent.trim() || 'Evidencia';
        description.textContent = item.dataset.evidenceMeta || '';
        position.textContent = (index + 1) + ' de ' + items.length + ' evidencias con vista previa';
        previous.disabled = index === 0; next.disabled = index === items.length - 1;
        if (downloadUrl) download.href = downloadUrl; else download.removeAttribute('href');
        if (url) newTab.href = url; else newTab.removeAttribute('href');
        if (!url) { message('No se pudo abrir el archivo. Vuelve a cargar la revisión.'); return; }
        const mime = item.dataset.evidenceMime || '';
        if (!['application/pdf', 'image/jpeg', 'image/png', 'image/webp'].includes(mime)) { message('Este formato se consulta descargándolo. Usa «Descargar archivo» para abrirlo en tu equipo.'); return; }
        message('Cargando evidencia…'); preview.setAttribute('aria-busy', 'true');
        request = new AbortController(); const current = generation;
        try {
            const response = await fetch(url, {credentials:'same-origin', cache:'no-store', redirect:'error', signal:request.signal, headers:{'Accept':mime}});
            if (!response.ok) throw new Error('http');
            const responseMime = (response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase();
            if (responseMime !== mime) throw new Error('type');
            const blob = await response.blob();
            if (current !== generation || !dialog.open) return;
            if (blob.size > 20 * 1024 * 1024 || blob.size === 0) throw new Error('size');
            objectUrl = URL.createObjectURL(blob);
            const element = document.createElement(mime === 'application/pdf' ? 'iframe' : 'img');
            // Solo un blob tipado PDF llega al visor nativo; un sandbox HTML impediría cargarlo en Chrome.
            if (mime === 'application/pdf') { element.title = 'Vista previa de ' + title.textContent; element.referrerPolicy = 'no-referrer'; }
            else element.alt = title.textContent;
            element.addEventListener('error', () => { if (current === generation && dialog.open) message('La vista previa no está disponible en este navegador. Descarga el archivo o ábrelo en otra pestaña.'); }, {once:true});
            element.src = objectUrl; preview.replaceChildren(element);
        } catch (error) {
            if (current === generation && error.name !== 'AbortError') message('No se pudo cargar la vista previa. Tu acceso puede haber cambiado; vuelve a abrir la revisión o descarga el archivo.');
        } finally { if (current === generation) preview.setAttribute('aria-busy', 'false'); }
    };
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-evidence-open]');
        if (!trigger || !safeUrl(trigger.dataset.evidencePreviewUrl || trigger.href)) return;
        event.preventDefault(); invoker = trigger;
        const group = trigger.closest('[data-evidence-group]') || document;
        items = Array.from(group.querySelectorAll('[data-evidence-open]')).filter(item => !item.closest('[hidden]'));
        if (!items.includes(trigger)) return;
        if (!dialog.open) dialog.showModal();
        show(items.indexOf(trigger)); close.focus();
    });
    close.addEventListener('click', () => dialog.close());
    previous.addEventListener('click', () => { if (index > 0) show(index - 1); });
    next.addEventListener('click', () => { if (index < items.length - 1) show(index + 1); });
    dialog.addEventListener('click', event => { if (event.target === dialog) { const rect = dialog.getBoundingClientRect(); if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close(); } });
    dialog.addEventListener('keydown', event => {
        if (event.target.tagName === 'IFRAME') return;
        if (event.key === 'ArrowLeft' && index > 0) { event.preventDefault(); show(index - 1); }
        if (event.key === 'ArrowRight' && index < items.length - 1) { event.preventDefault(); show(index + 1); }
    });
    dialog.addEventListener('close', () => { clear(); items = []; if (invoker && invoker.isConnected) invoker.focus(); });
}());

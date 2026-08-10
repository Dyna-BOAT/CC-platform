{{-- Modal: Anotacija — fullscreen / mobile-friendly popup --}}
<style>
    #anotacijaModal.anot-fs .modal-dialog {
        margin: 0;
        max-width: 100%;
        width: 100%;
        height: 100%;
    }
    #anotacijaModal.anot-fs .modal-content {
        height: 100%;
        max-height: 100dvh;
        border: 0;
        border-radius: 0;
        display: flex;
        flex-direction: column;
    }
    #anotacijaModal .anot-header,
    #anotacijaModal .anot-footer {
        flex: 0 0 auto;
    }
    #anotacijaModal .anot-body {
        flex: 1 1 auto;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        padding: 0.5rem;
        min-height: 0;
    }
    #anotacijaModal .anot-toolbar {
        flex: 0 0 auto;
        position: sticky;
        top: 0;
        z-index: 2;
        background: #fff;
        padding: 0.35rem 0.15rem 0.5rem;
        border-bottom: 1px solid #e5e5e5;
    }
    #anotacijaModal .anot-tool-btn {
        min-width: 44px;
        min-height: 44px;
        padding: 0.35rem 0.55rem;
        font-size: 1.1rem;
        touch-action: manipulation;
    }
    #anotacijaModal .anot-action-btn {
        min-height: 48px;
        font-size: 0.95rem;
        touch-action: manipulation;
    }
    #anotCanvasWrap {
        flex: 1 1 auto;
        overflow: auto;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior: contain;
        background: #f1f3f5;
        border: 1px solid #dee2e6;
        border-radius: 0.35rem;
        text-align: center;
        min-height: 40vh;
        touch-action: pan-x pan-y;
    }
    #anotCanvasWrap .canvas-container {
        margin: 0 auto !important;
        max-width: 100%;
    }
    #anotacijaModal .anot-comment-wrap {
        flex: 0 0 auto;
        margin-top: 0.5rem;
    }
    #anotacijaModal .anot-footer {
        gap: 0.5rem !important;
        padding: 0.65rem 0.75rem calc(0.65rem + env(safe-area-inset-bottom, 0px));
        background: #fff;
        border-top: 1px solid #e5e5e5;
    }
    #anotacijaModal .anot-footer .btn {
        flex: 1 1 auto;
    }
    @media (min-width: 992px) {
        #anotacijaModal.anot-fs .modal-dialog {
            margin: 0.5rem auto;
            max-width: min(1100px, 96vw);
            height: calc(100% - 1rem);
            width: 96vw;
        }
        #anotacijaModal.anot-fs .modal-content {
            border-radius: 0.5rem;
            max-height: calc(100dvh - 1rem);
            height: calc(100dvh - 1rem);
        }
        #anotacijaModal .anot-footer .btn {
            flex: 0 1 auto;
            min-width: 160px;
        }
    }
</style>

<div class="modal fade anot-fs" id="anotacijaModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="modal-header anot-header py-2 px-3">
                <div class="me-2 overflow-hidden">
                    <h5 class="modal-title mb-0 fs-6">Anotacija dokumenta</h5>
                    <div class="small text-muted text-truncate" id="anotacijaDocName" style="max-width:70vw;">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body anot-body">
                <div class="anot-toolbar">
                    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
                        <div class="btn-group" role="group" aria-label="Alati">
                            <button type="button" class="btn btn-outline-dark anot-tool anot-tool-btn active" data-tool="select" title="Selekcija">↖</button>
                            <button type="button" class="btn btn-outline-success anot-tool anot-tool-btn" data-tool="check" title="Stikliraj">✓</button>
                            <button type="button" class="btn btn-outline-danger anot-tool anot-tool-btn" data-tool="strike" title="Precrtaj">✗</button>
                            <button type="button" class="btn btn-outline-primary anot-tool anot-tool-btn" data-tool="text" title="Tekst">T</button>
                            <button type="button" class="btn btn-outline-secondary anot-tool anot-tool-btn" data-tool="draw" title="Olovka">✎</button>
                        </div>
                        <div class="d-flex gap-1 align-items-center">
                            <button type="button" class="btn btn-outline-warning anot-tool-btn" id="anotUndoBtn" title="Undo">↶</button>
                            <button type="button" class="btn btn-outline-secondary anot-tool-btn" id="anotClearBtn" title="Obriši oznake">🗑</button>
                            <button type="button" class="btn btn-outline-dark anot-tool-btn" id="anotPrevPage" title="Prethodna">‹</button>
                            <span class="small px-1" id="anotPageLabel">1 / 1</span>
                            <button type="button" class="btn btn-outline-dark anot-tool-btn" id="anotNextPage" title="Sledeća">›</button>
                        </div>
                    </div>
                    <div id="anotStatus" class="small text-muted mt-1 mb-0">Učitavanje…</div>
                </div>

                <div id="anotCanvasWrap">
                    <canvas id="anotFabricCanvas"></canvas>
                </div>

                <div class="anot-comment-wrap">
                    <label class="form-label small mb-1" for="anotComment">Komentar (za reviziju, opciono)</label>
                    <textarea id="anotComment" class="form-control" rows="2" placeholder="Npr. količine nisu usklađene sa predmerom…"></textarea>
                </div>
            </div>

            <div class="modal-footer anot-footer d-flex flex-column flex-sm-row">
                <button type="button" class="btn btn-outline-secondary anot-action-btn order-3 order-sm-1" data-bs-dismiss="modal">Zatvori</button>
                <button type="button" class="btn btn-warning anot-action-btn order-2" id="anotSaveRevizijaBtn">Sačuvaj za reviziju</button>
                <button type="button" class="btn btn-success anot-action-btn order-1 order-sm-3" id="anotSaveSaglasnostBtn">Sačuvaj kao saglasnost</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/fabric.js/5.3.1/fabric.min.js" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js" crossorigin="anonymous"></script>
<script>
(function () {
    if (typeof pdfjsLib !== 'undefined') {
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    var state = {
        docId: null,
        filename: '',
        previewUrl: '',
        saveUrl: '',
        canvas: null,
        tool: 'select',
        pdfDoc: null,
        page: 1,
        pageCount: 1,
        history: [],
        drawingStrike: false,
        strikeStart: null
    };

    function status(msg, isErr) {
        var el = document.getElementById('anotStatus');
        if (!el) return;
        el.textContent = msg || '';
        el.className = 'small mt-1 mb-0 ' + (isErr ? 'text-danger' : 'text-muted');
    }

    function viewportMaxWidth() {
        var wrap = document.getElementById('anotCanvasWrap');
        var w = wrap ? wrap.clientWidth : window.innerWidth;
        // padding + scrollbar
        return Math.max(280, Math.min(1100, w - 8));
    }

    function lockBodyScroll(lock) {
        document.body.style.overflow = lock ? 'hidden' : '';
    }

    function ensureCanvas() {
        if (state.canvas) return state.canvas;
        state.canvas = new fabric.Canvas('anotFabricCanvas', {
            selection: true,
            preserveObjectStacking: true,
            allowTouchScrolling: true,
            enableRetinaScaling: true
        });
        state.canvas.on('path:created', function () { pushHistory(); });
        state.canvas.on('mouse:down', onMouseDown);
        state.canvas.on('mouse:up', onMouseUp);
        return state.canvas;
    }

    function pushHistory() {
        try {
            state.history.push(JSON.stringify(state.canvas.toJSON()));
            if (state.history.length > 40) state.history.shift();
        } catch (e) {}
    }

    function setTool(tool) {
        state.tool = tool;
        document.querySelectorAll('.anot-tool').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-tool') === tool);
        });
        var c = ensureCanvas();
        c.isDrawingMode = tool === 'draw';
        c.selection = tool === 'select';
        c.defaultCursor = tool === 'select' ? 'default' : 'crosshair';
        c.allowTouchScrolling = tool === 'select';
        if (tool === 'draw') {
            c.freeDrawingBrush.color = '#dc3545';
            c.freeDrawingBrush.width = 3;
        }
        c.forEachObject(function (o) {
            o.selectable = tool === 'select';
            o.evented = tool === 'select' || tool === 'text';
        });
        c.requestRenderAll();
    }

    function onMouseDown(opt) {
        if (!state.canvas) return;
        var p = state.canvas.getPointer(opt.e);
        if (state.tool === 'check') {
            var t = new fabric.Text('✓', {
                left: p.x - 10,
                top: p.y - 18,
                fontSize: 36,
                fill: '#198754',
                fontWeight: 'bold',
                selectable: true
            });
            state.canvas.add(t);
            pushHistory();
            return;
        }
        if (state.tool === 'text') {
            var txt = window.prompt('Unesi tekst oznake:');
            if (!txt) return;
            var ft = new fabric.IText(txt, {
                left: p.x,
                top: p.y,
                fontSize: 18,
                fill: '#0d6efd',
                backgroundColor: 'rgba(255,255,200,0.55)',
                selectable: true
            });
            state.canvas.add(ft);
            state.canvas.setActiveObject(ft);
            pushHistory();
            return;
        }
        if (state.tool === 'strike') {
            state.drawingStrike = true;
            state.strikeStart = p;
        }
    }

    function onMouseUp(opt) {
        if (!state.drawingStrike || !state.strikeStart || !state.canvas) return;
        var p = state.canvas.getPointer(opt.e);
        var line = new fabric.Line([state.strikeStart.x, state.strikeStart.y, p.x, p.y], {
            stroke: '#dc3545',
            strokeWidth: 3,
            selectable: true
        });
        state.canvas.add(line);
        state.drawingStrike = false;
        state.strikeStart = null;
        pushHistory();
    }

    function clearAnnotationsKeepBg() {
        if (!state.canvas) return;
        state.canvas.getObjects().forEach(function (o) {
            if (!o._isBackground) state.canvas.remove(o);
        });
        state.canvas.requestRenderAll();
        pushHistory();
    }

    function setBackgroundFromDataUrl(dataUrl, w, h) {
        var c = ensureCanvas();
        c.clear();
        c.setWidth(w);
        c.setHeight(h);
        fabric.Image.fromURL(dataUrl, function (img) {
            img.set({
                selectable: false,
                evented: false,
                originX: 'left',
                originY: 'top',
                scaleX: w / (img.width || w),
                scaleY: h / (img.height || h)
            });
            img._isBackground = true;
            img._skipHistory = true;
            c.add(img);
            c.sendToBack(img);
            c.requestRenderAll();
            state.history = [];
            pushHistory();
            status('Spremno — stikliraj, precrtaj ili dodaj tekst, pa sačuvaj.');
            // scroll top so document is visible
            var wrap = document.getElementById('anotCanvasWrap');
            if (wrap) wrap.scrollTop = 0;
        }, { crossOrigin: 'anonymous' });
    }

    function loadImageBlob(blob) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(blob);
            var img = new Image();
            img.onload = function () {
                var maxW = viewportMaxWidth();
                var scale = img.width > maxW ? maxW / img.width : 1;
                // na uskom ekranu uvek uklopi širinu
                if (img.width * scale > maxW) scale = maxW / img.width;
                var w = Math.max(1, Math.round(img.width * scale));
                var h = Math.max(1, Math.round(img.height * scale));
                var cvs = document.createElement('canvas');
                cvs.width = w; cvs.height = h;
                cvs.getContext('2d').drawImage(img, 0, 0, w, h);
                URL.revokeObjectURL(url);
                resolve({ dataUrl: cvs.toDataURL('image/jpeg', 0.92), w: w, h: h });
            };
            img.onerror = reject;
            img.src = url;
        });
    }

    function renderPdfPage(pageNum) {
        if (!state.pdfDoc) return Promise.reject(new Error('Nema PDF'));
        status('Render PDF strana ' + pageNum + '…');
        return state.pdfDoc.getPage(pageNum).then(function (page) {
            var maxW = viewportMaxWidth();
            var base = page.getViewport({ scale: 1 });
            var scale = maxW / base.width;
            // malo oštrije na desktopu
            if (window.innerWidth >= 992) scale = Math.min(1.75, Math.max(scale, 1.2));
            var viewport = page.getViewport({ scale: scale });
            var cvs = document.createElement('canvas');
            var ctx = cvs.getContext('2d');
            cvs.width = viewport.width;
            cvs.height = viewport.height;
            return page.render({ canvasContext: ctx, viewport: viewport }).promise.then(function () {
                state.page = pageNum;
                document.getElementById('anotPageLabel').textContent = pageNum + ' / ' + state.pageCount;
                setBackgroundFromDataUrl(cvs.toDataURL('image/jpeg', 0.92), cvs.width, cvs.height);
            });
        });
    }

    function loadPreview() {
        status('Preuzimanje dokumenta…');
        return fetch(state.previewUrl, { credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) throw new Error('Preview nije uspeo (' + r.status + ')');
                var ct = (r.headers.get('Content-Type') || '').toLowerCase();
                return r.blob().then(function (blob) { return { blob: blob, ct: ct }; });
            })
            .then(function (out) {
                var name = (state.filename || '').toLowerCase();
                var isPdf = out.ct.indexOf('pdf') >= 0 || name.endsWith('.pdf');
                var isImg = out.ct.indexOf('image/') === 0 || /\.(jpg|jpeg|png|webp|gif)$/i.test(name);

                if (isPdf) {
                    if (typeof pdfjsLib === 'undefined') throw new Error('pdf.js nije učitan');
                    return out.blob.arrayBuffer().then(function (buf) {
                        return pdfjsLib.getDocument({ data: buf }).promise;
                    }).then(function (pdf) {
                        state.pdfDoc = pdf;
                        state.pageCount = pdf.numPages || 1;
                        state.page = 1;
                        document.getElementById('anotPageLabel').textContent = '1 / ' + state.pageCount;
                        return renderPdfPage(1);
                    });
                }

                if (isImg || out.ct.indexOf('octet-stream') >= 0) {
                    state.pdfDoc = null;
                    state.pageCount = 1;
                    state.page = 1;
                    document.getElementById('anotPageLabel').textContent = '1 / 1';
                    return loadImageBlob(out.blob).then(function (img) {
                        setBackgroundFromDataUrl(img.dataUrl, img.w, img.h);
                    });
                }

                throw new Error('Anotacija radi za PDF i slike (JPG/PNG). Za Excel/Word sačuvaj kao PDF ili skeniraj.');
            });
    }

    function canvasToBlob() {
        return new Promise(function (resolve) {
            var c = ensureCanvas();
            c.discardActiveObject();
            c.requestRenderAll();
            var dataUrl = c.toDataURL({ format: 'png', multiplier: 1 });
            var arr = dataUrl.split(',');
            var mime = arr[0].match(/:(.*?);/)[1];
            var bstr = atob(arr[1]);
            var n = bstr.length;
            var u8 = new Uint8Array(n);
            while (n--) u8[n] = bstr.charCodeAt(n);
            resolve(new Blob([u8], { type: mime }));
        });
    }

    function saveAnnotation(tip) {
        status('Čuvanje…');
        var btns = [document.getElementById('anotSaveSaglasnostBtn'), document.getElementById('anotSaveRevizijaBtn')];
        btns.forEach(function (b) { if (b) b.disabled = true; });

        canvasToBlob().then(function (blob) {
            var fd = new FormData();
            fd.append('tip', tip);
            fd.append('page', String(state.page || 1));
            fd.append('comment', (document.getElementById('anotComment') || {}).value || '');
            fd.append('annotated_file', blob, 'anotacija.png');
            fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));

            return fetch(state.saveUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(function (r) {
                return r.json().then(function (j) { return { ok: r.ok, json: j }; });
            });
        }).then(function (out) {
            btns.forEach(function (b) { if (b) b.disabled = false; });
            if (!out.ok || !out.json || !out.json.success) {
                status((out.json && out.json.error) ? out.json.error : 'Čuvanje nije uspelo.', true);
                return;
            }
            status('Sačuvano. Osvežavam…');
            window.location.reload();
        }).catch(function (e) {
            btns.forEach(function (b) { if (b) b.disabled = false; });
            status(e.message || 'Greška pri čuvanju.', true);
        });
    }

    window.openAnotacijaModal = function (docId, filename) {
        state.docId = docId;
        state.filename = filename || '';
        state.previewUrl = @json(url('/analiza-ponuda/anotacija')) + '/' + docId + '/preview';
        state.saveUrl = @json(url('/analiza-ponuda/anotacija')) + '/' + docId;
        document.getElementById('anotacijaDocName').textContent = filename || ('#' + docId);
        document.getElementById('anotComment').value = '';
        var modalEl = document.getElementById('anotacijaModal');
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    };

    document.addEventListener('DOMContentLoaded', function () {
        var modalEl = document.getElementById('anotacijaModal');
        if (modalEl) {
            modalEl.addEventListener('shown.bs.modal', function () {
                lockBodyScroll(true);
                ensureCanvas();
                setTool('select');
                // sačekaj layout (fullscreen width) pa učitaj
                setTimeout(function () {
                    loadPreview().catch(function (e) {
                        status(e.message || 'Ne mogu da učitam dokument.', true);
                    });
                }, 150);
            });
            modalEl.addEventListener('hidden.bs.modal', function () {
                lockBodyScroll(false);
                if (state.canvas) {
                    try { state.canvas.clear(); } catch (e) {}
                }
                state.pdfDoc = null;
                state.history = [];
            });
        }

        document.querySelectorAll('.anot-tool').forEach(function (btn) {
            btn.addEventListener('click', function () { setTool(this.getAttribute('data-tool')); });
        });
        document.getElementById('anotClearBtn')?.addEventListener('click', clearAnnotationsKeepBg);
        document.getElementById('anotUndoBtn')?.addEventListener('click', function () {
            if (!state.canvas || state.history.length < 2) return;
            state.history.pop();
            var prev = state.history[state.history.length - 1];
            state.canvas.loadFromJSON(prev, function () { state.canvas.requestRenderAll(); });
        });
        document.getElementById('anotPrevPage')?.addEventListener('click', function () {
            if (state.pdfDoc && state.page > 1) renderPdfPage(state.page - 1);
        });
        document.getElementById('anotNextPage')?.addEventListener('click', function () {
            if (state.pdfDoc && state.page < state.pageCount) renderPdfPage(state.page + 1);
        });
        document.getElementById('anotSaveSaglasnostBtn')?.addEventListener('click', function () { saveAnnotation('saglasnost'); });
        document.getElementById('anotSaveRevizijaBtn')?.addEventListener('click', function () { saveAnnotation('revizija'); });

        document.querySelectorAll('.btn-anotiraj-dokument').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openAnotacijaModal(this.getAttribute('data-doc-id'), this.getAttribute('data-doc-filename') || '');
            });
        });
    });
})();
</script>

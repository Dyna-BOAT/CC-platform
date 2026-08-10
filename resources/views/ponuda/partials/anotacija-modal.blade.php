{{-- Modal: Anotacija ponude (check / precrtaj / tekst) → saglasnost ili revizija --}}
<div class="modal fade" id="anotacijaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title">Anotacija dokumenta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <span class="small text-muted" id="anotacijaDocName">—</span>
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-dark anot-tool active" data-tool="select" title="Selekcija">↖</button>
                        <button type="button" class="btn btn-outline-success anot-tool" data-tool="check" title="Stikliraj">✓</button>
                        <button type="button" class="btn btn-outline-danger anot-tool" data-tool="strike" title="Precrtaj">✗</button>
                        <button type="button" class="btn btn-outline-primary anot-tool" data-tool="text" title="Tekst">T</button>
                        <button type="button" class="btn btn-outline-secondary anot-tool" data-tool="draw" title="Olovka">✎</button>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-warning" id="anotUndoBtn">Undo</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="anotClearBtn">Obriši oznake</button>
                    <div class="ms-auto d-flex gap-1 align-items-center">
                        <button type="button" class="btn btn-sm btn-outline-dark" id="anotPrevPage">‹</button>
                        <span class="small" id="anotPageLabel">1 / 1</span>
                        <button type="button" class="btn btn-sm btn-outline-dark" id="anotNextPage">›</button>
                    </div>
                </div>
                <div id="anotStatus" class="small text-muted mb-2">Učitavanje…</div>
                <div id="anotCanvasWrap" class="border bg-light" style="overflow:auto; max-height:70vh; text-align:center;">
                    <canvas id="anotFabricCanvas"></canvas>
                </div>
                <div class="mt-3">
                    <label class="form-label small mb-1">Komentar (za reviziju, opciono)</label>
                    <textarea id="anotComment" class="form-control form-control-sm" rows="2" placeholder="Npr. količine nisu usklađene sa predmerom…"></textarea>
                </div>
            </div>
            <div class="modal-footer flex-wrap gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button>
                <button type="button" class="btn btn-warning" id="anotSaveRevizijaBtn">Sačuvaj za reviziju</button>
                <button type="button" class="btn btn-success" id="anotSaveSaglasnostBtn">Sačuvaj kao saglasnost</button>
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
        el.className = 'small mb-2 ' + (isErr ? 'text-danger' : 'text-muted');
    }

    function ensureCanvas() {
        if (state.canvas) return state.canvas;
        state.canvas = new fabric.Canvas('anotFabricCanvas', {
            selection: true,
            preserveObjectStacking: true
        });
        state.canvas.on('path:created', function () { pushHistory(); });
        state.canvas.on('object:added', function (e) {
            if (e.target && e.target._skipHistory) return;
        });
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
        if (tool === 'draw') {
            c.freeDrawingBrush.color = '#dc3545';
            c.freeDrawingBrush.width = 3;
        }
        c.forEachObject(function (o) { o.selectable = tool === 'select'; o.evented = tool === 'select' || tool === 'text'; });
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
            var txt = prompt('Unesi tekst oznake:');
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
        var keep = [];
        state.canvas.getObjects().forEach(function (o) {
            if (o._isBackground) keep.push(o);
            else state.canvas.remove(o);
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
            img.set({ selectable: false, evented: false, originX: 'left', originY: 'top' });
            img._isBackground = true;
            img._skipHistory = true;
            c.add(img);
            c.sendToBack(img);
            c.requestRenderAll();
            state.history = [];
            pushHistory();
            status('Spremno — stikliraj, precrtaj ili dodaj tekst, pa sačuvaj.');
        }, { crossOrigin: 'anonymous' });
    }

    function loadImageBlob(blob) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(blob);
            var img = new Image();
            img.onload = function () {
                var maxW = 1100;
                var scale = img.width > maxW ? maxW / img.width : 1;
                var w = Math.round(img.width * scale);
                var h = Math.round(img.height * scale);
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
            var scale = 1.5;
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
            // export as PNG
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
        setTimeout(function () {
            ensureCanvas();
            setTool('select');
            loadPreview().catch(function (e) {
                status(e.message || 'Ne mogu da učitam dokument.', true);
            });
        }, 250);
    };

    document.addEventListener('DOMContentLoaded', function () {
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

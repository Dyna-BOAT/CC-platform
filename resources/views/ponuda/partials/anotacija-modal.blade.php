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
        overflow-x: scroll;
        overflow-y: scroll;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior: contain;
        background: #f1f3f5;
        border: 1px solid #dee2e6;
        border-radius: 0.35rem;
        text-align: left; /* center lomi horizontalni skrol */
        min-height: 40vh;
        position: relative;
        touch-action: pan-x pan-y;
        scrollbar-gutter: stable both-edges;
        scrollbar-width: auto;
        scrollbar-color: #6c757d #dee2e6;
    }
    #anotCanvasWrap.anot-draw-mode {
        touch-action: none; /* 1 prst = anotacija, 2 = zum */
    }
    #anotCanvasWrap.anot-scroll-mode {
        touch-action: pan-x pan-y;
        cursor: grab;
    }
    #anotCanvasStage {
        position: relative;
        display: block;
        transform-origin: 0 0;
        min-width: 100%;
        min-height: 100%;
    }
    #anotCanvasWrap::-webkit-scrollbar {
        width: 14px;
        height: 14px;
    }
    #anotCanvasWrap::-webkit-scrollbar-track {
        background: #e9ecef;
        border-radius: 8px;
    }
    #anotCanvasWrap::-webkit-scrollbar-thumb {
        background: #868e96;
        border-radius: 8px;
        border: 2px solid #e9ecef;
        min-height: 48px;
        min-width: 48px;
    }
    #anotCanvasWrap::-webkit-scrollbar-thumb:active {
        background: #495057;
    }
    #anotCanvasWrap .canvas-container {
        margin: 0 !important;
        max-width: none !important;
        display: inline-block !important;
        vertical-align: top;
        transform-origin: 0 0;
    }
    #anotacijaModal .anot-comment-wrap {
        flex: 0 0 auto;
        margin-top: 0.5rem;
    }
    @media (max-width: 991.98px) {
        #anotacijaModal .anot-body {
            padding: 0.35rem;
        }
        #anotacijaModal .anot-comment-wrap {
            margin-top: 0.35rem;
        }
        #anotacijaModal .anot-comment-wrap textarea {
            min-height: 2.5rem;
            max-height: 4.5rem;
        }
        #anotCanvasWrap {
            min-height: 48vh;
            /* deblji scrollbar — lakše prstom */
            scrollbar-width: thick;
        }
        #anotCanvasWrap::-webkit-scrollbar {
            width: 18px;
            height: 18px;
        }
        #anotCanvasWrap::-webkit-scrollbar-thumb {
            background: #5c636a;
            border: 3px solid #e9ecef;
            min-height: 56px;
            min-width: 56px;
        }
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

{{-- Modal: Excel/tekst → kopija na Drive (Sheets/Docs) --}}
<div class="modal fade" id="anotacijaDriveCopyModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <div>
                    <h5 class="modal-title fs-6 mb-0">Kopija za izmenu na Drive-u</h5>
                    <div class="small text-muted text-truncate" id="anotDriveCopyDocName" style="max-width:70vw;">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small mb-2">
                    Excel/CSV/tekst se kopira na Drive kao <strong>Google Sheet</strong> (Word kao Docs)
                    da možeš da menjaš online. Link se čuva kao saglasnost, revizija ili odbijena ponuda.
                </p>
                <label class="form-label small mb-1" for="anotDriveCopyComment">Komentar (obavezan za odbijenu ponudu)</label>
                <textarea id="anotDriveCopyComment" class="form-control mb-2" rows="2" placeholder="Npr. količine nisu usklađene…"></textarea>
                <div class="small text-muted mb-2">
                    Potpis se <strong>ne</strong> dodaje sada. Prvo svi unesu napomenu i status; potpis je poslednji korak.
                </div>
                <div id="anotDriveCopySignatureWrap" class="d-none"></div>
                <div id="anotDriveCopyStatus" class="small text-muted"></div>
                <a id="anotDriveCopyOpenLink" class="btn btn-sm btn-outline-primary mt-2 d-none" href="#" target="_blank" rel="noopener">Otvori za izmenu</a>
            </div>
            <div class="modal-footer d-flex flex-column flex-sm-row gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" class="btn btn-outline-primary" id="anotDriveCopyPregledBtn">Sačuvaj samo napomenu</button>
                <button type="button" class="btn btn-danger" id="anotDriveCopyOdbijenaBtn">Potpiši kao odbijenu</button>
                <button type="button" class="btn btn-warning" id="anotDriveCopyRevizijaBtn">Potpiši za reviziju</button>
                <button type="button" class="btn btn-success" id="anotDriveCopySaglasnostBtn">Potpiši saglasnost</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade anot-fs" id="anotacijaModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="modal-header anot-header py-2 px-3">
                <div class="me-2 overflow-hidden">
                    <h5 class="modal-title mb-0 fs-6">Anotacija dokumenta</h5>
                    <div class="small text-muted text-truncate" id="anotacijaDocName" style="max-width:70vw;">—</div>
                    <div id="anotContinueHint" class="small text-success d-none">
                        Isti dokument saglasnosti — dodajte sledeći potpis, ne kreira se novi fajl.
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body anot-body">
                <div class="anot-toolbar">
                    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
                        <div class="btn-group" role="group" aria-label="Alati">
                            <button type="button" class="btn btn-outline-dark anot-tool anot-tool-btn active" data-tool="select" title="Selekcija / skrol">↖</button>
                            <button type="button" class="btn btn-outline-success anot-tool anot-tool-btn" data-tool="check" title="Stikliraj">✓</button>
                            <button type="button" class="btn btn-outline-danger anot-tool anot-tool-btn" data-tool="strike" title="Precrtaj">✗</button>
                            <button type="button" class="btn btn-outline-primary anot-tool anot-tool-btn" data-tool="text" title="Tekst">T</button>
                            <button type="button" class="btn btn-outline-secondary anot-tool anot-tool-btn" data-tool="draw" title="Olovka">✎</button>
                        </div>
                        <div class="d-flex gap-1 align-items-center">
                            <button type="button" class="btn btn-outline-dark anot-tool-btn" id="anotZoomOutBtn" title="Umanji">−</button>
                            <span class="small px-1" id="anotZoomLabel">100%</span>
                            <button type="button" class="btn btn-outline-dark anot-tool-btn" id="anotZoomInBtn" title="Uvećaj">+</button>
                            <button type="button" class="btn btn-outline-secondary anot-tool-btn" id="anotZoomResetBtn" title="Reset zum">1:1</button>
                            <button type="button" class="btn btn-outline-warning anot-tool-btn" id="anotUndoBtn" title="Undo">↶</button>
                            <button type="button" class="btn btn-outline-secondary anot-tool-btn" id="anotClearBtn" title="Obriši oznake">🗑</button>
                            <button type="button" class="btn btn-outline-dark anot-tool-btn" id="anotPrevPage" title="Prethodna">‹</button>
                            <span class="small px-1" id="anotPageLabel">1 / 1</span>
                            <button type="button" class="btn btn-outline-dark anot-tool-btn" id="anotNextPage" title="Sledeća">›</button>
                        </div>
                    </div>
                    <div id="anotStatus" class="small text-muted mt-1 mb-0">Učitavanje…</div>
                    <div id="anotSignatureBar" class="d-none mt-2 pt-2 border-top">
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <button type="button" class="btn btn-sm btn-dark" id="anotSignBtn">Potpiši dokument</button>
                            <label class="small mb-0 d-flex align-items-center gap-1">
                                Veličina
                                <input type="range" id="anotSigWidth" min="80" max="420" step="10" value="180" style="width:90px">
                            </label>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" id="anotSigShowSigned" checked>
                                <label class="form-check-label small" for="anotSigShowSigned">Potpisano</label>
                            </div>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" id="anotSigShowDate" checked>
                                <label class="form-check-label small" for="anotSigShowDate">Datum</label>
                            </div>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" id="anotSigShowName" checked>
                                <label class="form-check-label small" for="anotSigShowName">Ime i funkcija</label>
                            </div>
                            <div class="form-check form-check-inline mb-0" id="anotSigPecatWrap">
                                <input class="form-check-input" type="checkbox" id="anotSigShowPecat" checked>
                                <label class="form-check-label small" for="anotSigShowPecat">Pečat</label>
                            </div>
                        </div>
                        <div class="small text-muted mt-1">Potpis se dodaje tek na kraju, posle napomena svih koji obrađuju dokument.</div>
                    </div>
                </div>

                <div id="anotCanvasWrap">
                    <div id="anotCanvasStage">
                        <canvas id="anotFabricCanvas"></canvas>
                    </div>
                </div>

                <div class="anot-comment-wrap">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="anotPregledStatus">Tvoj status (bez potpisa)</label>
                            <select id="anotPregledStatus" class="form-select form-select-sm">
                                <option value="saglasan">Saglasan</option>
                                <option value="revizija">Za reviziju</option>
                                <option value="odbijena">Odbija</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small mb-1" for="anotComment">Napomena</label>
                            <textarea id="anotComment" class="form-control" rows="2" placeholder="Šta si pregledao/la — potpis ide tek na kraju"></textarea>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="anotSavePregledBtn">Sačuvaj napomenu i status</button>
                        <span class="small text-muted align-self-center">Potpis je poseban, poslednji korak.</span>
                    </div>
                </div>
            </div>

            <div class="modal-footer anot-footer d-flex flex-column flex-sm-row">
                <button type="button" class="btn btn-outline-secondary anot-action-btn order-3 order-sm-1" data-bs-dismiss="modal">Zatvori</button>
                <button type="button" class="btn btn-danger anot-action-btn order-2" id="anotSaveOdbijenaBtn">Potpiši kao odbijenu</button>
                <button type="button" class="btn btn-warning anot-action-btn order-2" id="anotSaveRevizijaBtn">Potpiši za reviziju</button>
                <button type="button" class="btn btn-success anot-action-btn order-1 order-sm-3" id="anotSaveSaglasnostBtn">Potpiši saglasnost</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/fabric.js/5.3.1/fabric.min.js" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" crossorigin="anonymous"></script>
@php
    $digitalSignature = auth()->user()?->digitalSignatureConfig() ?? ['can' => false, 'hasPotpis' => false];
@endphp
<script>
(function () {
    var DIGITAL_SIGNATURE = @json($digitalSignature);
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
        pageLayers: {}, // { [pageNum]: { w, h, objects: [...] } }
        pendingSignatures: {}, // { [pageNum]: list of { which: 'start'|'end', sess } }
        drawingStrike: false,
        strikeStart: null,
        pinchActive: false,
        pinch: null,
        pinchCooldownUntil: 0,
        displayZoom: 1,
        minZoom: 0.5,
        maxZoom: 4,
        continueSaglasnost: false,
    };

    function status(msg, isErr) {
        var el = document.getElementById('anotStatus');
        if (!el) return;
        el.textContent = msg || '';
        el.className = 'small mt-1 mb-0 ' + (isErr ? 'text-danger' : 'text-muted');
    }

    function updateZoomLabel() {
        var el = document.getElementById('anotZoomLabel');
        if (!el) return;
        el.textContent = Math.round((state.displayZoom || 1) * 100) + '%';
    }

    function syncCssZoom(anchorClientX, anchorClientY) {
        var c = state.canvas;
        var wrap = document.getElementById('anotCanvasWrap');
        var stage = document.getElementById('anotCanvasStage');
        if (!c || !wrap || !stage) return;

        // Fabric uvek na 1 — zum ide CSS-om da native skrol (H+V) radi
        c.setViewportTransform([1, 0, 0, 1, 0, 0]);
        c.setZoom(1);

        var z = state.displayZoom || 1;
        var baseW = c.getWidth();
        var baseH = c.getHeight();
        var box = c.wrapperEl;

        stage.style.width = Math.ceil(baseW * z) + 'px';
        stage.style.height = Math.ceil(baseH * z) + 'px';

        if (box) {
            box.style.transformOrigin = '0 0';
            box.style.transform = z === 1 ? '' : ('scale(' + z + ')');
        }

        if (typeof anchorClientX === 'number' && typeof anchorClientY === 'number') {
            var rect = wrap.getBoundingClientRect();
            var localX = anchorClientX - rect.left;
            var localY = anchorClientY - rect.top;
            // posle scale, zadrži tačku pod prstima
            // (poziva se iz applyZoomAt koji već zna old/new — ovde samo calcOffset)
        }

        c.calcOffset();
        c.requestRenderAll();
        updateZoomLabel();
    }

    function resetZoom() {
        state.displayZoom = 1;
        var wrap = document.getElementById('anotCanvasWrap');
        syncCssZoom();
        if (wrap) {
            wrap.scrollLeft = 0;
            wrap.scrollTop = 0;
        }
    }

    function applyZoomAt(clientX, clientY, newZoom) {
        var c = state.canvas;
        var wrap = document.getElementById('anotCanvasWrap');
        if (!c || !wrap) return;

        newZoom = Math.min(state.maxZoom, Math.max(state.minZoom, newZoom));
        var oldZoom = state.displayZoom || 1;
        if (Math.abs(newZoom - oldZoom) < 0.001) return;

        var rect = wrap.getBoundingClientRect();
        var localX = clientX - rect.left;
        var localY = clientY - rect.top;
        // sadržajna tačka pre zuma
        var contentX = (wrap.scrollLeft + localX) / oldZoom;
        var contentY = (wrap.scrollTop + localY) / oldZoom;

        state.displayZoom = newZoom;
        syncCssZoom();

        wrap.scrollLeft = contentX * newZoom - localX;
        wrap.scrollTop = contentY * newZoom - localY;
    }

    function pointerFromEvent(e) {
        var c = state.canvas;
        if (!c) return { x: 0, y: 0 };
        var src = e;
        if (e.touches && e.touches[0]) src = e.touches[0];
        else if (e.changedTouches && e.changedTouches[0]) src = e.changedTouches[0];
        var rect = c.upperCanvasEl.getBoundingClientRect();
        var x = ((src.clientX - rect.left) / Math.max(rect.width, 1)) * c.getWidth();
        var y = ((src.clientY - rect.top) / Math.max(rect.height, 1)) * c.getHeight();
        return { x: x, y: y };
    }

    function pinchDist(t0, t1) {
        var dx = t0.clientX - t1.clientX;
        var dy = t0.clientY - t1.clientY;
        return Math.sqrt(dx * dx + dy * dy) || 1;
    }

    function pinchMid(t0, t1) {
        return {
            x: (t0.clientX + t1.clientX) / 2,
            y: (t0.clientY + t1.clientY) / 2
        };
    }

    function updateTouchMode() {
        var wrap = document.getElementById('anotCanvasWrap');
        if (!wrap) return;
        var scrollMode = state.tool === 'select';
        wrap.classList.toggle('anot-scroll-mode', scrollMode);
        wrap.classList.toggle('anot-draw-mode', !scrollMode);
        if (state.canvas) {
            state.canvas.allowTouchScrolling = scrollMode;
        }
    }

    function bindPinchZoom(wrap) {
        if (!wrap || wrap._anotPinchBound) return;
        wrap._anotPinchBound = true;

        wrap.addEventListener('touchstart', function (e) {
            if (e.touches.length >= 2) {
                e.preventDefault();
                e.stopPropagation();
                state.pinchActive = true;
                state.drawingStrike = false;
                state.strikeStart = null;
                if (state.canvas) {
                    state.canvas.isDrawingMode = false;
                    state.canvas.selection = false;
                    state.canvas.discardActiveObject();
                    if (state.canvas._currentTransform) {
                        state.canvas._currentTransform = null;
                    }
                }
                var mid = pinchMid(e.touches[0], e.touches[1]);
                state.pinch = {
                    dist: pinchDist(e.touches[0], e.touches[1]),
                    zoom: state.displayZoom || 1,
                    lastMid: mid
                };
            }
        }, { passive: false, capture: true });

        wrap.addEventListener('touchmove', function (e) {
            if (e.touches.length >= 2 && state.pinch) {
                e.preventDefault();
                e.stopPropagation();
                var mid = pinchMid(e.touches[0], e.touches[1]);
                var d = pinchDist(e.touches[0], e.touches[1]);
                var scale = d / state.pinch.dist;
                applyZoomAt(mid.x, mid.y, state.pinch.zoom * scale);

                // 2 prsta = pomeraj skrola (H+V)
                var dx = mid.x - state.pinch.lastMid.x;
                var dy = mid.y - state.pinch.lastMid.y;
                state.pinch.lastMid = mid;
                if (Math.abs(dx) > 0.5 || Math.abs(dy) > 0.5) {
                    wrap.scrollLeft -= dx;
                    wrap.scrollTop -= dy;
                }
            } else if (state.pinchActive) {
                e.preventDefault();
                e.stopPropagation();
            }
        }, { passive: false, capture: true });

        function endPinch(e) {
            if (e.touches.length < 2) {
                var wasPinch = state.pinchActive || state.pinch;
                state.pinchActive = false;
                state.pinch = null;
                if (wasPinch) {
                    state.pinchCooldownUntil = Date.now() + 280;
                    if (state.canvas) {
                        state.canvas.isDrawingMode = false;
                        state.canvas.selection = false;
                    }
                    setTimeout(function () {
                        if (Date.now() >= state.pinchCooldownUntil) {
                            setTool(state.tool);
                        }
                    }, 300);
                }
            }
        }
        wrap.addEventListener('touchend', endPinch, { capture: true });
        wrap.addEventListener('touchcancel', endPinch, { capture: true });
    }

    function viewportMaxWidth() {
        var wrap = document.getElementById('anotCanvasWrap');
        var w = wrap ? wrap.clientWidth : window.innerWidth;
        var fit = Math.max(280, Math.min(1400, w - 18));
        // mobilni: render širi od ekrana → horizontalni skrol odmah dostupan
        if (window.innerWidth < 992) {
            return Math.max(fit + 1, Math.round(fit * 1.28));
        }
        return fit;
    }

    function lockBodyScroll(lock) {
        document.body.style.overflow = lock ? 'hidden' : '';
    }

    function ensureCanvas() {
        if (state.canvas) return state.canvas;
        state.canvas = new fabric.Canvas('anotFabricCanvas', {
            selection: true,
            preserveObjectStacking: true,
            allowTouchScrolling: false,
            enableRetinaScaling: true,
            stopContextMenu: true
        });
        // CSS scale kvari fabric getPointer — mapiraj preko getBoundingClientRect
        state.canvas.getPointer = function (e) {
            return pointerFromEvent(e || window.event);
        };
        state.canvas.on('path:created', function () { pushHistory(); });
        state.canvas.on('mouse:down', onMouseDown);
        state.canvas.on('mouse:up', onMouseUp);
        var wrap = document.getElementById('anotCanvasWrap');
        bindPinchZoom(wrap);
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
        c.defaultCursor = tool === 'select' ? 'grab' : 'crosshair';
        if (tool === 'draw') {
            c.freeDrawingBrush.color = '#dc3545';
            c.freeDrawingBrush.width = 3;
        }
        c.forEachObject(function (o) {
            o.selectable = tool === 'select';
            o.evented = tool === 'select' || tool === 'text';
        });
        updateTouchMode();
        c.requestRenderAll();
        if (tool === 'select') {
            status('↖ skrol jednim prstom · 2 prsta = zum');
        } else {
            status('1 prst = anotacija · ↖ za skrol · 2 prsta = zum');
        }
    }

    function onMouseDown(opt) {
        if (state.pinchActive || Date.now() < state.pinchCooldownUntil) return;
        if (!state.canvas) return;
        var p = pointerFromEvent(opt.e);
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
        if (state.pinchActive) {
            state.drawingStrike = false;
            state.strikeStart = null;
            return;
        }
        if (!state.drawingStrike || !state.strikeStart || !state.canvas) return;
        var p = pointerFromEvent(opt.e);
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
        if (state.page) {
            state.pageLayers[state.page] = { w: state.canvas.getWidth(), h: state.canvas.getHeight(), objects: [] };
        }
        pushHistory();
    }

    function stashCurrentPage() {
        if (!state.canvas || !state.page) return;
        var full = state.canvas.toJSON(['_isBackground', '_skipHistory', '_isSignature']);
        var objects = (full.objects || []).filter(function (o) { return !o._isBackground; });
        state.pageLayers[state.page] = {
            w: state.canvas.getWidth(),
            h: state.canvas.getHeight(),
            objects: objects
        };
    }

    function restorePageAnnotations(pageNum) {
        var layer = state.pageLayers[pageNum];
        var c = state.canvas;
        if (!c || !layer || !layer.objects || !layer.objects.length) {
            return Promise.resolve();
        }
        function applyAlive(alive) {
            (alive || []).forEach(function (o) {
                o.selectable = state.tool === 'select';
                o.evented = state.tool === 'select' || state.tool === 'text';
                c.add(o);
            });
            c.renderAll();
            state.history = [];
            pushHistory();
        }
        var result = fabric.util.enlivenObjects(layer.objects);
        if (result && typeof result.then === 'function') {
            return result.then(applyAlive);
        }
        return new Promise(function (resolve) {
            fabric.util.enlivenObjects(layer.objects, function (alive) {
                applyAlive(alive);
                resolve();
            });
        });
    }

    function signatureSession() {
        var widthEl = document.getElementById('anotSigWidth');
        return {
            width: parseInt(widthEl && widthEl.value ? widthEl.value : (DIGITAL_SIGNATURE.width || 180), 10) || 180,
            showSigned: !!(document.getElementById('anotSigShowSigned') && document.getElementById('anotSigShowSigned').checked),
            showDate: !!(document.getElementById('anotSigShowDate') && document.getElementById('anotSigShowDate').checked),
            showName: !!(document.getElementById('anotSigShowName') && document.getElementById('anotSigShowName').checked),
            usePecat: !!(document.getElementById('anotSigShowPecat') && document.getElementById('anotSigShowPecat').checked && DIGITAL_SIGNATURE.hasPecat),
            position: DIGITAL_SIGNATURE.position || 'start_end'
        };
    }

    function signatureCaptionLines(sess) {
        var lines = [];
        if (sess.showSigned) lines.push('Potpisano');
        if (sess.showDate) {
            var d = new Date();
            var dd = ('0' + d.getDate()).slice(-2);
            var mm = ('0' + (d.getMonth() + 1)).slice(-2);
            lines.push(dd + '.' + mm + '.' + d.getFullYear() + '.');
        }
        if (sess.showName) {
            var n = DIGITAL_SIGNATURE.name || '';
            var t = DIGITAL_SIGNATURE.titula || '';
            if (n) lines.push(t ? (n + ' · ' + t) : n);
        }
        return lines;
    }

    function signatureAnchor(position, canvasW, canvasH, blockW, blockH, which) {
        var pad = 18;
        if (position === 'start_end') {
            if (which === 'start') return { left: pad, top: pad };
            return { left: pad, top: Math.max(pad, canvasH - blockH - pad) };
        }
        if (position === 'top_left') return { left: pad, top: pad };
        if (position === 'top_right') return { left: Math.max(pad, canvasW - blockW - pad), top: pad };
        if (position === 'bottom_left') return { left: pad, top: Math.max(pad, canvasH - blockH - pad) };
        return { left: Math.max(pad, canvasW - blockW - pad), top: Math.max(pad, canvasH - blockH - pad) };
    }

    function urlToDataUrl(url) {
        if (!url) return Promise.resolve(null);
        if (String(url).indexOf('data:') === 0) return Promise.resolve(url);
        return fetch(url, { credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) throw new Error('Slika potpisa nije dostupna.');
            return r.blob();
        }).then(function (blob) {
            return new Promise(function (resolve, reject) {
                var reader = new FileReader();
                reader.onload = function () { resolve(reader.result); };
                reader.onerror = reject;
                reader.readAsDataURL(blob);
            });
        });
    }

    function loadFabricImage(url, maxW) {
        return urlToDataUrl(url).then(function (dataUrl) {
            if (!dataUrl) return null;
            return new Promise(function (resolve) {
                fabric.Image.fromURL(dataUrl, function (img) {
                    if (!img || !img.width) {
                        resolve(null);
                        return;
                    }
                    img.scaleToWidth(maxW);
                    img.set({ left: 0, top: 0, originX: 'left', originY: 'top' });
                    resolve(img);
                });
            });
        }).catch(function () {
            return null;
        });
    }

    function buildSignatureGroup(sess, which) {
        var pecatW = Math.round(sess.width * 0.55);
        return Promise.all([
            sess.usePecat ? loadFabricImage(DIGITAL_SIGNATURE.pecatUrl, pecatW) : Promise.resolve(null),
            loadFabricImage(DIGITAL_SIGNATURE.potpisUrl, sess.width)
        ]).then(function (imgs) {
            var pecatImg = imgs[0];
            var potpisImg = imgs[1];
            if (!potpisImg) throw new Error('Nema slike potpisa. Sačuvajte je na Profilu.');

            var objects = [];
            var y = 0;
            signatureCaptionLines(sess).forEach(function (line) {
                objects.push(new fabric.Text(line, {
                    left: 0,
                    top: y,
                    fontSize: 15,
                    fill: '#111111',
                    fontFamily: 'Arial, sans-serif',
                    fontWeight: 600
                }));
                y += 20;
            });
            if (pecatImg) {
                pecatImg.set({ top: y });
                objects.push(pecatImg);
                y += pecatImg.getScaledHeight() + 6;
            }
            potpisImg.set({ top: y });
            objects.push(potpisImg);

            var group = new fabric.Group(objects, {
                selectable: true,
                evented: true,
                subTargetCheck: false,
                originX: 'left',
                originY: 'top'
            });
            group._isSignature = true;
            return group;
        });
    }

    function placeSignatureOnCurrentPage(sess, which) {
        return buildSignatureGroup(sess, which).then(function (group) {
            var c = ensureCanvas();
            c.add(group);
            group.set({ originX: 'left', originY: 'top' });
            group.setCoords();
            var bound = group.getBoundingRect(true);
            var anchor = signatureAnchor(
                sess.position,
                c.getWidth(),
                c.getHeight(),
                bound.width || sess.width,
                bound.height || 80,
                which
            );
            group.set({
                left: group.left + (anchor.left - bound.left),
                top: group.top + (anchor.top - bound.top)
            });
            group.setCoords();
            c.setActiveObject(group);
            setTool('select');
            c.renderAll();
            pushHistory();
        });
    }

    function applyPendingSignatures(pageNum) {
        var pending = state.pendingSignatures[pageNum] || [];
        if (!pending.length) return Promise.resolve();
        state.pendingSignatures[pageNum] = [];
        var chain = Promise.resolve();
        pending.forEach(function (item) {
            chain = chain.then(function () {
                return placeSignatureOnCurrentPage(item.sess, item.which);
            });
        });
        return chain;
    }

    function signDocument() {
        if (!DIGITAL_SIGNATURE.can || !DIGITAL_SIGNATURE.hasPotpis) {
            status('Prvo sačuvajte potpis na Profilu.', true);
            return Promise.reject(new Error('Nema sačuvanog potpisa.'));
        }
        if (!state.canvas) {
            status('Dokument još nije učitan.', true);
            return Promise.reject(new Error('Dokument još nije učitan.'));
        }
        var sess = signatureSession();
        var tasks = [];
        if (sess.position === 'start_end' && state.pageCount > 1) {
            if (state.page === 1) {
                tasks.push(placeSignatureOnCurrentPage(sess, 'start'));
            } else {
                state.pendingSignatures[1] = (state.pendingSignatures[1] || []).concat([{ sess: sess, which: 'start' }]);
            }
            if (state.page === state.pageCount) {
                tasks.push(placeSignatureOnCurrentPage(sess, 'end'));
            } else {
                state.pendingSignatures[state.pageCount] = (state.pendingSignatures[state.pageCount] || []).concat([{ sess: sess, which: 'end' }]);
            }
        } else {
            var which = (sess.position === 'start_end' && state.page === state.pageCount) ? 'end' : 'start';
            if (sess.position.indexOf('bottom') === 0) which = 'end';
            if (sess.position.indexOf('top') === 0) which = 'start';
            tasks.push(placeSignatureOnCurrentPage(sess, which));
        }
        status('Stavljam potpis…');
        return Promise.all(tasks).then(function () {
            status('Potpis je na dokumentu. Prevuci ga po potrebi, pa sačuvaj.');
        }).catch(function (e) {
            status(e.message || 'Potpisivanje nije uspelo.', true);
            throw e;
        });
    }

    function objectIsSignature(o) {
        if (!o) return false;
        if (o._isSignature) return true;
        var objs = o.objects || [];
        return objs.some(function (child) { return child && child._isSignature; });
    }

    function documentHasSignature() {
        if (state.canvas && state.canvas.getObjects().some(function (o) { return o._isSignature; })) {
            return true;
        }
        var keys = Object.keys(state.pageLayers || {});
        for (var i = 0; i < keys.length; i++) {
            var objs = (state.pageLayers[keys[i]].objects || []);
            if (objs.some(objectIsSignature)) return true;
        }
        var pendingKeys = Object.keys(state.pendingSignatures || {});
        for (var j = 0; j < pendingKeys.length; j++) {
            if ((state.pendingSignatures[pendingKeys[j]] || []).length) return true;
        }
        return false;
    }

    function ensureSignatureForSaglasnost() {
        if (!DIGITAL_SIGNATURE.can || !DIGITAL_SIGNATURE.hasPotpis) {
            return Promise.resolve();
        }
        if (documentHasSignature()) {
            return Promise.resolve();
        }
        return signDocument();
    }

    function initSignatureBar() {
        var bar = document.getElementById('anotSignatureBar');
        if (!bar) return;
        var can = !!(DIGITAL_SIGNATURE && DIGITAL_SIGNATURE.can && DIGITAL_SIGNATURE.hasPotpis);
        bar.classList.toggle('d-none', !can);
        var widthEl = document.getElementById('anotSigWidth');
        if (widthEl && DIGITAL_SIGNATURE.width) widthEl.value = DIGITAL_SIGNATURE.width;
        var signed = document.getElementById('anotSigShowSigned');
        var date = document.getElementById('anotSigShowDate');
        var name = document.getElementById('anotSigShowName');
        if (signed) signed.checked = DIGITAL_SIGNATURE.showSigned !== false;
        if (date) date.checked = DIGITAL_SIGNATURE.showDate !== false;
        if (name) name.checked = DIGITAL_SIGNATURE.showName !== false;
        var pecatWrap = document.getElementById('anotSigPecatWrap');
        var pecat = document.getElementById('anotSigShowPecat');
        if (pecatWrap) pecatWrap.classList.toggle('d-none', !DIGITAL_SIGNATURE.hasPecat);
        if (pecat) pecat.checked = !!DIGITAL_SIGNATURE.hasPecat;
        var driveWrap = document.getElementById('anotDriveCopySignatureWrap');
        if (driveWrap) driveWrap.classList.toggle('d-none', !can);
    }

    function setBackgroundFromDataUrl(dataUrl, w, h) {
        return new Promise(function (resolve, reject) {
            var c = ensureCanvas();
            c.clear();
            state.displayZoom = 1;
            c.setViewportTransform([1, 0, 0, 1, 0, 0]);
            c.setZoom(1);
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
                syncCssZoom();
                state.history = [];
                pushHistory();
                status(state.tool === 'select'
                    ? '↖ skrol H/V · 2 prsta = zum'
                    : '1 prst = anotacija · ↖ skrol · 2 prsta = zum');
                var wrap = document.getElementById('anotCanvasWrap');
                if (wrap) { wrap.scrollTop = 0; wrap.scrollLeft = 0; }
                resolve();
            }, { crossOrigin: 'anonymous' });
        });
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

    function pdfPageScale(page, targetW) {
        var base = page.getViewport({ scale: 1 });
        var maxW = targetW || viewportMaxWidth();
        var scale = maxW / base.width;
        if (!targetW && window.innerWidth >= 992) {
            scale = Math.min(1.75, Math.max(scale, 1.2));
        }
        return scale;
    }

    function renderPdfPageBitmap(pageNum, targetW) {
        return state.pdfDoc.getPage(pageNum).then(function (page) {
            var scale = pdfPageScale(page, targetW);
            var viewport = page.getViewport({ scale: scale });
            var cvs = document.createElement('canvas');
            var ctx = cvs.getContext('2d');
            cvs.width = viewport.width;
            cvs.height = viewport.height;
            return page.render({ canvasContext: ctx, viewport: viewport }).promise.then(function () {
                return {
                    dataUrl: cvs.toDataURL('image/jpeg', 0.92),
                    w: cvs.width,
                    h: cvs.height
                };
            });
        });
    }

    function renderPdfPage(pageNum, opts) {
        opts = opts || {};
        if (!state.pdfDoc) return Promise.reject(new Error('Nema PDF'));
        status('Render PDF strana ' + pageNum + '…');
        var layer = state.pageLayers[pageNum];
        var targetW = layer && layer.w ? layer.w : null;
        return renderPdfPageBitmap(pageNum, targetW).then(function (bmp) {
            state.page = pageNum;
            document.getElementById('anotPageLabel').textContent = pageNum + ' / ' + state.pageCount;
            return setBackgroundFromDataUrl(bmp.dataUrl, bmp.w, bmp.h).then(function () {
                if (opts.skipRestore) return;
                return restorePageAnnotations(pageNum).then(function () {
                    return applyPendingSignatures(pageNum);
                }).then(function () {
                    setTool(state.tool);
                });
            });
        });
    }

    function goToPage(pageNum) {
        if (!state.pdfDoc || state.pageNavLock) return Promise.resolve();
        if (pageNum < 1 || pageNum > state.pageCount || pageNum === state.page) return Promise.resolve();
        state.pageNavLock = true;
        stashCurrentPage();
        return renderPdfPage(pageNum).finally(function () {
            state.pageNavLock = false;
        });
    }

    function loadPreview() {
        status('Preuzimanje dokumenta…');
        state.pageLayers = {};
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
                        return setBackgroundFromDataUrl(img.dataUrl, img.w, img.h);
                    });
                }

                throw new Error('Anotacija radi za PDF i slike (JPG/PNG). Za Excel/Word sačuvaj kao PDF ili skeniraj.');
            });
    }

    function canvasToDataUrl(format, quality) {
        var c = ensureCanvas();
        c.discardActiveObject();
        c.setViewportTransform([1, 0, 0, 1, 0, 0]);
        c.setZoom(1);
        c.renderAll();
        return c.toDataURL({
            format: format || 'png',
            quality: quality == null ? 1 : quality,
            multiplier: 1
        });
    }

    function dataUrlToBlob(dataUrl) {
        var arr = dataUrl.split(',');
        var mime = arr[0].match(/:(.*?);/)[1];
        var bstr = atob(arr[1]);
        var n = bstr.length;
        var u8 = new Uint8Array(n);
        while (n--) u8[n] = bstr.charCodeAt(n);
        return new Blob([u8], { type: mime });
    }

    function canvasToBlob() {
        return Promise.resolve(dataUrlToBlob(canvasToDataUrl('png')));
    }

    function buildMultiPagePdfBlob() {
        stashCurrentPage();
        var JsPDF = (window.jspdf && window.jspdf.jsPDF) ? window.jspdf.jsPDF : (window.jsPDF || null);
        if (!JsPDF) return Promise.reject(new Error('jsPDF nije učitan'));

        var returnTo = state.page;
        var images = [];
        var i = 1;

        function step() {
            if (i > state.pageCount) {
                status('Sklapanje PDF-a…');
                var pdfOut = null;
                images.forEach(function (img, idx) {
                    var wPt = img.w * 0.75;
                    var hPt = img.h * 0.75;
                    var orient = wPt > hPt ? 'l' : 'p';
                    if (!pdfOut) {
                        pdfOut = new JsPDF({ orientation: orient, unit: 'pt', format: [wPt, hPt], compress: true });
                    } else {
                        pdfOut.addPage([wPt, hPt], orient);
                    }
                    pdfOut.addImage(img.dataUrl, 'JPEG', 0, 0, wPt, hPt, 'page' + (idx + 1), 'FAST');
                });
                return renderPdfPage(returnTo).then(function () {
                    return pdfOut.output('blob');
                });
            }

            status('Pripremam stranu ' + i + ' / ' + state.pageCount + ' za čuvanje…');
            var pageNum = i;
            return renderPdfPage(pageNum).then(function () {
                images.push({
                    dataUrl: canvasToDataUrl('jpeg', 0.92),
                    w: state.canvas.getWidth(),
                    h: state.canvas.getHeight()
                });
                i += 1;
                return step();
            });
        }

        return step();
    }

    function flattenPageToJpegBlob() {
        var c = ensureCanvas();
        c.discardActiveObject();
        c.setViewportTransform([1, 0, 0, 1, 0, 0]);
        c.setZoom(1);
        c.renderAll();
        var src = c.lowerCanvasEl || c.getElement();
        var out = document.createElement('canvas');
        out.width = src.width;
        out.height = src.height;
        var ctx = out.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, out.width, out.height);
        ctx.drawImage(src, 0, 0);
        return new Promise(function (resolve) {
            if (out.toBlob) {
                out.toBlob(function (blob) { resolve(blob); }, 'image/jpeg', 0.92);
            } else {
                resolve(dataUrlToBlob(out.toDataURL('image/jpeg', 0.92)));
            }
        });
    }

    function collectPageJpegBlobs() {
        stashCurrentPage();
        var returnTo = state.page;
        var blobs = [];
        var i = 1;
        var total = state.pdfDoc ? state.pageCount : 1;

        function step() {
            if (i > total) {
                var after = state.pdfDoc ? renderPdfPage(returnTo) : Promise.resolve();
                return after.then(function () { return blobs; });
            }
            status('Pripremam stranu ' + i + ' / ' + total + ' za čuvanje…');
            var load = state.pdfDoc ? renderPdfPage(i) : Promise.resolve();
            return load.then(function () {
                return flattenPageToJpegBlob();
            }).then(function (blob) {
                blobs.push(blob);
                i += 1;
                return step();
            });
        }
        return step();
    }

    function saveAnnotation(tip) {
        var commentValue = (document.getElementById('anotComment') || {}).value || '';
        if (tip === 'odbijena' && !commentValue.trim()) {
            status('Unesite razlog odbijanja.', true);
            return;
        }

        status('Čuvanje…');
        var btns = [
            document.getElementById('anotSaveSaglasnostBtn'),
            document.getElementById('anotSaveRevizijaBtn'),
            document.getElementById('anotSaveOdbijenaBtn')
        ];
        btns.forEach(function (b) { if (b) b.disabled = true; });

        collectPageJpegBlobs().then(function (blobs) {
            var fd = new FormData();
            fd.append('tip', tip);
            fd.append('page', '0');
            fd.append('page_count', String(blobs.length || 1));
            fd.append('comment', commentValue);
            fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
            blobs.forEach(function (blob, idx) {
                fd.append('pages[]', blob, 'strana_' + (idx + 1) + '.jpg');
            });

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
            status('Sačuvano sa potpisom. Osvežavam…');
            window.location.reload();
        }).catch(function (e) {
            btns.forEach(function (b) { if (b) b.disabled = false; });
            status(e.message || 'Greška pri čuvanju.', true);
        });
    }

    function savePregledNote() {
        var commentValue = (document.getElementById('anotComment') || {}).value || '';
        var st = (document.getElementById('anotPregledStatus') || {}).value || 'saglasan';
        if (!commentValue.trim()) {
            status('Unesi napomenu. Potpis nije potreban u ovom koraku.', true);
            return;
        }
        if (!state.docId) return;
        var btn = document.getElementById('anotSavePregledBtn');
        if (btn) btn.disabled = true;
        status('Čuvam napomenu i status…');
        var fd = new FormData();
        fd.append('status', st);
        fd.append('napomena', commentValue);
        fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
        fetch(@json(url('/saglasnosti-na-ponude/dokument')) + '/' + state.docId + '/pregled', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, json: j }; });
        }).then(function (out) {
            if (btn) btn.disabled = false;
            if (!out.ok || !out.json || !out.json.success) {
                status((out.json && (out.json.message || out.json.error)) || 'Čuvanje napomene nije uspelo.', true);
                return;
            }
            status('Napomena i status sačuvani. Potpis dodaj tek na kraju.');
        }).catch(function (e) {
            if (btn) btn.disabled = false;
            status(e.message || 'Greška.', true);
        });
    }

    function isDriveEditableOfficeDoc(filename) {
        return /\.(xlsx?|xlsm|csv|ods|tsv|txt|docx?|rtf|odt)$/i.test(filename || '');
    }

    function driveCopyStatus(msg, isErr) {
        var el = document.getElementById('anotDriveCopyStatus');
        if (!el) return;
        el.textContent = msg || '';
        el.className = 'small ' + (isErr ? 'text-danger' : 'text-muted');
    }

    function saveDriveCopyAnnotation(tip) {
        if (!state.docId) return;
        var commentValue = (document.getElementById('anotDriveCopyComment') || {}).value || '';
        if (tip === 'odbijena' && !commentValue.trim()) {
            driveCopyStatus('Unesite razlog odbijanja.', true);
            return;
        }
        var btns = [
            document.getElementById('anotDriveCopySaglasnostBtn'),
            document.getElementById('anotDriveCopyRevizijaBtn'),
            document.getElementById('anotDriveCopyOdbijenaBtn')
        ];
        var openLink = document.getElementById('anotDriveCopyOpenLink');
        if (openLink) {
            openLink.classList.add('d-none');
            openLink.removeAttribute('href');
        }
        btns.forEach(function (b) { if (b) b.disabled = true; });
        driveCopyStatus('Kopiram na Drive…');

        var fd = new FormData();
        fd.append('tip', tip);
        fd.append('comment', commentValue);
        fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
        fd.append('with_signature', '1');

        var url = @json(url('/analiza-ponuda/anotacija')) + '/' + state.docId + '/drive-copy';
        fetch(url, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, json: j }; });
        }).then(function (out) {
            btns.forEach(function (b) { if (b) b.disabled = false; });
            if (!out.ok || !out.json || !out.json.success) {
                driveCopyStatus((out.json && out.json.error) ? out.json.error : 'Kopiranje nije uspelo.', true);
                return;
            }
            var editUrl = out.json.edit_url || out.json.view_url;
            // Ne koristimo window.open posle async — mobilni to blokira / traži potvrdu.
            // Korisnik otvara link svojim tapom (bez popup-a), pa osvežimo listu.
            if (editUrl && openLink) {
                openLink.href = editUrl;
                openLink.classList.remove('d-none');
                openLink.textContent = out.json.kind === 'document'
                    ? 'Otvori Google Docs'
                    : 'Otvori sačuvani Excel (potpis)';
                driveCopyStatus('Sačuvano. Tapni „Otvori…“, pa se vrati ovde — lista će se osvežiti.');
                openLink.onclick = function () {
                    setTimeout(function () { window.location.reload(); }, 400);
                    return true;
                };
            } else {
                driveCopyStatus('Sačuvano. Osvežavam…');
                window.location.reload();
            }
        }).catch(function (e) {
            btns.forEach(function (b) { if (b) b.disabled = false; });
            driveCopyStatus(e.message || 'Greška pri kopiranju.', true);
        });
    }

    function openDriveCopyModal(docId, filename) {
        state.docId = docId;
        state.filename = filename || '';
        document.getElementById('anotDriveCopyDocName').textContent = filename || ('#' + docId);
        document.getElementById('anotDriveCopyComment').value = '';
        initSignatureBar();
        driveCopyStatus('');
        var openLink = document.getElementById('anotDriveCopyOpenLink');
        if (openLink) {
            openLink.classList.add('d-none');
            openLink.removeAttribute('href');
        }
        var modalEl = document.getElementById('anotacijaDriveCopyModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    function syncContinueSaglasnostUi() {
        var title = document.querySelector('#anotacijaModal .modal-title');
        var saveBtn = document.getElementById('anotSaveSaglasnostBtn');
        if (title) {
            title.textContent = state.continueSaglasnost
                ? 'Nastavak obrade saglasnosti'
                : 'Anotacija dokumenta';
        }
        if (saveBtn) {
            saveBtn.textContent = 'Potpiši saglasnost';
        }
        var hint = document.getElementById('anotContinueHint');
        if (hint) {
            hint.classList.toggle('d-none', !state.continueSaglasnost);
        }
    }

    window.openAnotacijaModal = function (docId, filename, opts) {
        opts = opts || {};
        var hasSaglasnost = opts.hasSaglasnost === true || opts.hasSaglasnost === '1';
        var saglasnostFilename = opts.saglasnostFilename || '';
        var saglasnostEditUrl = opts.saglasnostEditUrl || '';

        if (hasSaglasnost && isDriveEditableOfficeDoc(filename)) {
            if (saglasnostEditUrl) {
                window.open(saglasnostEditUrl, '_blank', 'noopener');
                return;
            }
            openDriveCopyModal(docId, filename);
            return;
        }
        if (!hasSaglasnost && isDriveEditableOfficeDoc(filename)) {
            openDriveCopyModal(docId, filename);
            return;
        }
        state.docId = docId;
        state.filename = hasSaglasnost ? (saglasnostFilename || filename || '') : (filename || '');
        state.continueSaglasnost = !!hasSaglasnost;
        state.previewUrl = @json(url('/analiza-ponuda/anotacija')) + '/' + docId + '/preview'
            + (hasSaglasnost ? '?izvor=saglasnost' : '');
        state.saveUrl = @json(url('/analiza-ponuda/anotacija')) + '/' + docId;
        document.getElementById('anotacijaDocName').textContent = state.filename || ('#' + docId);
        document.getElementById('anotComment').value = '';
        syncContinueSaglasnostUi();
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
                initSignatureBar();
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
                state.pageLayers = {};
                state.pendingSignatures = {};
                state.continueSaglasnost = false;
                syncContinueSaglasnostUi();
            });
        }

        document.querySelectorAll('.anot-tool').forEach(function (btn) {
            btn.addEventListener('click', function () { setTool(this.getAttribute('data-tool')); });
        });
        document.getElementById('anotClearBtn')?.addEventListener('click', clearAnnotationsKeepBg);
        document.getElementById('anotZoomInBtn')?.addEventListener('click', function () {
            if (!state.canvas) return;
            var wrap = document.getElementById('anotCanvasWrap');
            var rect = wrap.getBoundingClientRect();
            applyZoomAt(rect.left + rect.width / 2, rect.top + rect.height / 2, (state.displayZoom || 1) * 1.2);
        });
        document.getElementById('anotZoomOutBtn')?.addEventListener('click', function () {
            if (!state.canvas) return;
            var wrap = document.getElementById('anotCanvasWrap');
            var rect = wrap.getBoundingClientRect();
            applyZoomAt(rect.left + rect.width / 2, rect.top + rect.height / 2, (state.displayZoom || 1) / 1.2);
        });
        document.getElementById('anotZoomResetBtn')?.addEventListener('click', resetZoom);
        document.getElementById('anotUndoBtn')?.addEventListener('click', function () {
            if (!state.canvas || state.history.length < 2) return;
            state.history.pop();
            var prev = state.history[state.history.length - 1];
            state.canvas.loadFromJSON(prev, function () { state.canvas.requestRenderAll(); });
        });
        document.getElementById('anotPrevPage')?.addEventListener('click', function () {
            goToPage(state.page - 1);
        });
        document.getElementById('anotNextPage')?.addEventListener('click', function () {
            goToPage(state.page + 1);
        });
        document.getElementById('anotSaveSaglasnostBtn')?.addEventListener('click', function () { saveAnnotation('saglasnost'); });
        document.getElementById('anotSaveRevizijaBtn')?.addEventListener('click', function () { saveAnnotation('revizija'); });
        document.getElementById('anotSaveOdbijenaBtn')?.addEventListener('click', function () { saveAnnotation('odbijena'); });
        document.getElementById('anotSavePregledBtn')?.addEventListener('click', savePregledNote);
        document.getElementById('anotSignBtn')?.addEventListener('click', signDocument);
        initSignatureBar();
        document.getElementById('anotDriveCopySaglasnostBtn')?.addEventListener('click', function () { saveDriveCopyAnnotation('saglasnost'); });
        document.getElementById('anotDriveCopyRevizijaBtn')?.addEventListener('click', function () { saveDriveCopyAnnotation('revizija'); });
        document.getElementById('anotDriveCopyOdbijenaBtn')?.addEventListener('click', function () { saveDriveCopyAnnotation('odbijena'); });
        document.getElementById('anotDriveCopyPregledBtn')?.addEventListener('click', function () {
            var commentValue = (document.getElementById('anotDriveCopyComment') || {}).value || '';
            if (!commentValue.trim()) {
                driveCopyStatus('Unesi napomenu. Potpis nije potreban u ovom koraku.', true);
                return;
            }
            state.docId = state.docId || document.getElementById('anotDriveCopyDocName')?.getAttribute('data-doc-id');
            document.getElementById('anotComment').value = commentValue;
            var sel = document.getElementById('anotPregledStatus');
            if (sel) sel.value = 'saglasan';
            savePregledNote();
        });

        document.querySelectorAll('.btn-anotiraj-dokument').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openAnotacijaModal(
                    this.getAttribute('data-doc-id'),
                    this.getAttribute('data-doc-filename') || '',
                    {
                        hasSaglasnost: this.getAttribute('data-has-saglasnost'),
                        saglasnostFilename: this.getAttribute('data-saglasnost-filename') || '',
                        saglasnostEditUrl: this.getAttribute('data-saglasnost-edit-url') || ''
                    }
                );
            });
        });

        // Link iz obaveštenja otvara tačno dokument koji čeka anotaciju.
        var requestedDocumentId = new URLSearchParams(window.location.search).get('anotiraj_dokument');
        if (requestedDocumentId) {
            var requestedButton = Array.from(document.querySelectorAll('.btn-anotiraj-dokument'))
                .find(function (btn) {
                    return btn.getAttribute('data-doc-id') === requestedDocumentId;
                });

            if (requestedButton) {
                requestedButton.scrollIntoView({ behavior: 'smooth', block: 'center' });
                openAnotacijaModal(
                    requestedButton.getAttribute('data-doc-id'),
                    requestedButton.getAttribute('data-doc-filename') || '',
                    {
                        hasSaglasnost: requestedButton.getAttribute('data-has-saglasnost'),
                        saglasnostFilename: requestedButton.getAttribute('data-saglasnost-filename') || '',
                        saglasnostEditUrl: requestedButton.getAttribute('data-saglasnost-edit-url') || ''
                    }
                );
            }
        }
    });
})();
</script>

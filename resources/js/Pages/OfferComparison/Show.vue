<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';

const props = defineProps({
    comparison: { type: Object, required: true },
    sheet: { type: Object, required: true },
    bids: { type: Array, required: true },
    bid_columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    counts: { type: Object, default: () => ({}) },
    fill: { type: Object, default: () => ({}) },
    selected_value: { type: Object, default: () => ({}) },
    composed_total: { type: [Number, String], default: null },
    formula_errors: { type: Array, default: () => [] },
    pecat: { type: Object, default: () => ({}) },
    view_prefs: { type: Object, default: () => ({}) },
    permissions: { type: Object, required: true },
    margin: { type: Object, required: true },
    meta: { type: Object, default: () => ({}) },
    urls: { type: Object, required: true },
    price_formats: { type: Array, default: () => [] },
    postavka: { type: Object, default: () => ({}) },
    price_column_picker: { type: Object, default: () => ({ unique_headers: [], recap_sheets: [] }) },
    predmer_files: { type: Array, default: () => [] },
    bid_sheets: { type: Object, default: () => ({ items: [], predmer_sheet_names: [] }) },
    tip_options: { type: Array, default: () => [] },
});

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

const rows = ref([...props.rows]);
watch(() => props.rows, (next) => { rows.value = [...next]; });

const flash = ref('');
const flashError = ref('');
const formulaStatus = ref('');
const filterKind = ref(props.view_prefs?.kind || 'all');
const postavkaOpen = ref(false);
const bidsPanelOpen = ref(false);
const filesPanelOpen = ref(false);
const bidSheetsOpen = ref(false);
const manualModal = ref(false);
const manualSaving = ref(false);
const manualForm = reactive({
    label: '',
    tip_angazovanja: 'rad',
    idempotency_key: '',
});
const commentDrafts = reactive({});
const commentSavingId = ref(null);
const bidSheetsDraft = ref([]);
const bidSheetsSaving = ref(false);

watch(() => props.bid_sheets, (next) => {
    bidSheetsDraft.value = (next?.items || []).map((item) => ({
        ...item,
        sheets: (item.sheets || []).map((s) => ({ ...s })),
    }));
}, { immediate: true });

watch(() => props.bids, (next) => {
    (next || []).forEach((b) => {
        if (commentDrafts[b.id] === undefined) commentDrafts[b.id] = b.comment || '';
    });
}, { immediate: true });
const publishDodatne = ref('0');
const priceFormat = ref(props.comparison.price_format || 'sr_2');
const savingPriceFormat = ref(false);
const savingDraft = ref(false);
const savingValueCols = ref(false);
const valueColsHint = ref('Čuva se odmah');

const hiddenBidIds = ref(new Set((props.view_prefs?.hidden_bid_ids || []).map(String)));
const hiddenFiles = ref(new Set((props.view_prefs?.hidden_files || []).map(String)));
const prefsSaving = ref(false);
const predmerFiles = ref((props.predmer_files || []).map((f) => ({
    ...f,
    sheets: (f.sheets || []).map((s) => ({ ...s })),
})));
watch(() => props.predmer_files, (next) => {
    predmerFiles.value = (next || []).map((f) => ({
        ...f,
        sheets: (f.sheets || []).map((s) => ({ ...s })),
    }));
});

const copyMode = ref(false);
const copySel = ref(new Set());
const copyAnchor = ref(null);

const stampMode = ref(false);
const stampBidId = ref('');
const stampBidRucna = ref(false);
const stampLabel = ref('');
const stampSel = ref(new Set());
const stampAnchor = ref(null);
const stampModal = ref(false);
const stampMargin = ref('');
const stampRows = ref([]);
const stampError = ref('');
const stampStatus = ref('');
const stampSaving = ref(false);
const pecatHistory = ref([...(props.pecat?.history || [])]);
const pecatLinije = reactive({ ...(props.pecat?.linije || {}) });

const noteModal = ref(false);
const noteSaving = ref(false);
const noteError = ref('');
const noteText = ref('');
const noteTarget = ref(null); // { row, bid }

const fiModal = ref(false);
const fiSaving = ref(false);
const fiError = ref('');
const fiTarget = ref(null);
const fiForm = reactive({ margin_percent: '', unit_amount: '' });

const digitronOpen = ref(false);
const digitronExpr = ref('');
const digitronFresh = ref(false);
const digitronError = ref('');

const headers = computed(() => props.sheet.headers || []);
const pickerHeaders = computed(() => props.price_column_picker?.unique_headers || []);
const recapSheets = computed(() => props.price_column_picker?.recap_sheets || []);
const priceLikeHeaders = computed(() => pickerHeaders.value.filter((h) => h.is_price));
const otherHeaders = computed(() => pickerHeaders.value.filter((h) => !h.is_price));
const opisLikeHeaders = computed(() => pickerHeaders.value.filter((h) => {
    const n = String(h.label || '').toLowerCase();
    return n.includes('opis') || n.includes('naziv') || n.includes('stavk');
}));

function defaultFormula() {
    const saved = props.comparison.price_formula || {};
    const unitChecked = priceLikeHeaders.value.find((h) => h.checked)?.label
        || priceLikeHeaders.value[0]?.label
        || '';
    const find = (pred, fallback = '') => pickerHeaders.value.find((h) => pred(String(h.label || '').toLowerCase()))?.label || fallback;
    return {
        unit: (saved.jedinicna || unitChecked || ''),
        opis: saved.opis || opisLikeHeaders.value[0]?.label || '',
        jedinicna: saved.jedinicna || unitChecked || '',
        kolicina: saved.kolicina || find((n) => n.includes('količ') || n.includes('kolic')),
        ukupno: (saved.ukupno && saved.ukupno !== 'jedinicna_x_kolicina')
            ? saved.ukupno
            : find((n) => n.includes('ukup')),
    };
}

const formulaForm = reactive(defaultFormula());
const recapChecks = reactive({});
watch(() => props.price_column_picker, () => {
    Object.assign(formulaForm, defaultFormula());
    (props.price_column_picker?.recap_sheets || []).forEach((sheet, idx) => {
        recapChecks[idx] = (sheet.headers || []).filter((h) => h.checked).map((h) => h.index);
    });
}, { immediate: true });

const zipReady = computed(() => props.permissions.izlazna_zip_ready || props.permissions.can_download_izlazna_anytime);
const canEdit = computed(() => props.permissions.can_edit && !props.permissions.izlazna_locked);
const openDraft = computed(() => props.postavka?.open_draft || null);

const visibleBids = computed(() => props.bids.filter((b) => !hiddenBidIds.value.has(String(b.id))));
function rowHasCoverageGap(row) {
    return !!(row?.fali_materijal || row?.fali_izvodjenje || row?.fali_kolicina || (row?.filters || []).includes('fali_materijal'));
}

const visibleRows = computed(() => {
    let list = rows.value;
    if (hiddenFiles.value.size) {
        list = list.filter((r) => {
            const file = String(r.source_file || '');
            return file === '' || !hiddenFiles.value.has(file);
        });
    }
    if (filterKind.value === 'all') return list;
    if (filterKind.value === 'fali_materijal') {
        return list.filter((r) => rowHasCoverageGap(r));
    }
    return list.filter((r) => (r.filters || []).includes(filterKind.value));
});
const gapCount = computed(() => rows.value.filter((r) => rowHasCoverageGap(r)).length);
const visibleFileCount = computed(() => predmerFiles.value.filter((f) => !hiddenFiles.value.has(f.file)).length);

function fmt(n) {
    if (n === null || n === undefined || n === '') return '—';
    const num = Number(n);
    if (!Number.isFinite(num)) return '—';
    return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(num);
}

function parseAmount(text) {
    let t = String(text || '').replace(/\u00a0/g, '').replace(/\s/g, '');
    if (t === '' || t === '—' || t === '-') return null;
    if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
    else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
    const n = Number(t);
    return Number.isFinite(n) ? n : null;
}

function showFlash(msg, isError = false) {
    if (isError) {
        flashError.value = msg;
        flash.value = '';
    } else {
        flash.value = msg;
        flashError.value = '';
    }
    setTimeout(() => { flash.value = ''; flashError.value = ''; }, 2500);
}

function changeSheet(key) {
    if (!key) return;
    router.get(props.urls.show, { prikaz: '1', sheets: [key] }, {
        preserveState: false,
        replace: true,
    });
}

function isStampSelected(lineId) {
    return stampSel.value.has(String(lineId));
}

function lineStampedForBid(lineId, bidId) {
    const saved = pecatLinije[String(lineId)];
    return !!(saved && String(saved.bid_id) === String(bidId));
}

function clearCopy() {
    copySel.value = new Set();
    copyAnchor.value = null;
}

function clearStamp() {
    stampSel.value = new Set();
    stampAnchor.value = null;
}

function endStampMode() {
    stampMode.value = false;
    stampBidId.value = '';
    clearStamp();
    stampModal.value = false;
}

function startStamp(bid) {
    if (copyMode.value || !canEdit.value) return;
    clearStamp();
    stampBidId.value = String(bid.id);
    stampBidRucna.value = !!bid.rucna;
    stampLabel.value = bid.label;
    stampMode.value = true;
    stampMargin.value = props.margin.defined ? String(props.margin.percent ?? '') : '';
    const earlier = (pecatHistory.value || []).find((e) => String(e.bid_id) === String(bid.id) && e.margin_percent !== null && e.margin_percent !== undefined && e.margin_percent !== '');
    if (earlier) stampMargin.value = String(earlier.margin_percent);
}

function toggleCopyMode() {
    if (stampMode.value) return;
    if (copyMode.value) {
        if (copySel.value.size === 0) {
            copyMode.value = false;
            return;
        }
        copySelection();
        return;
    }
    clearCopy();
    copyMode.value = true;
}

function columnKeys() {
    const keys = [];
    headers.value.forEach((h) => keys.push(`g-${h.index}`));
    if (props.permissions.show_position_tracking) {
        visibleBids.value.forEach((b) => {
            props.bid_columns.forEach((c) => keys.push(`b-${b.id}-${c.key}`));
        });
    }
    return keys;
}

function applyCopyClick(rowIndex, colKey, e) {
    const colList = columnKeys();
    const toCol = colKey.includes('::') ? colKey.split('::')[1] : colKey;
    if (e.shiftKey && copyAnchor.value) {
        const [fr, fc] = copyAnchor.value.split('::');
        const ci1 = Math.min(colList.indexOf(fc), colList.indexOf(toCol));
        const ci2 = Math.max(colList.indexOf(fc), colList.indexOf(toCol));
        const next = new Set();
        for (let r = Math.min(Number(fr), rowIndex); r <= Math.max(Number(fr), rowIndex); r++) {
            for (let c = ci1; c <= ci2; c++) {
                if (colList[c]) next.add(`${r}::${colList[c]}`);
            }
        }
        copySel.value = next;
    } else if (e.ctrlKey || e.metaKey) {
        const next = new Set(copySel.value);
        const full = `${rowIndex}::${toCol}`;
        if (next.has(full)) next.delete(full);
        else next.add(full);
        copySel.value = next;
        copyAnchor.value = full;
    } else {
        const full = `${rowIndex}::${toCol}`;
        copySel.value = new Set([full]);
        copyAnchor.value = full;
    }
}

function copyCellText(row, colKey) {
    if (colKey.startsWith('g-')) {
        const idx = Number(colKey.slice(2));
        return String(row.grid_cells?.[idx] ?? '');
    }
    const m = colKey.match(/^b-(\d+)-(kolicina|cena|ukupno)$/);
    if (!m) return '';
    const cell = row.bids?.[m[1]];
    if (!cell) return '';
    const v = cell[m[2]];
    return v === null || v === undefined ? '' : String(v);
}

function copySelection() {
    const list = visibleRows.value;
    const keys = [...copySel.value];
    if (!keys.length) return;
    let r1 = Infinity; let r2 = -1;
    const colsUsed = new Set();
    keys.forEach((k) => {
        const [r, c] = k.split('::');
        r1 = Math.min(r1, Number(r));
        r2 = Math.max(r2, Number(r));
        colsUsed.add(c);
    });
    const cols = columnKeys().filter((c) => colsUsed.has(c));
    const lines = [];
    for (let r = r1; r <= r2; r++) {
        const row = list[r];
        if (!row) continue;
        lines.push(cols.map((c) => copyCellText(row, c)).join('\t'));
    }
    navigator.clipboard?.writeText(lines.join('\n')).finally(() => {
        showFlash('Kopirano');
        copyMode.value = false;
        clearCopy();
    });
}

function isUnitPriceHeader(header) {
    if (!header) return false;
    if (header.is_unit_price) return true;
    if (header.kind === 'cena') return true;
    const indexes = props.sheet.unit_price_indexes || [];
    return indexes.includes(Number(header.index));
}

function onGridMouseDown(e) {
    if (stampMode.value) {
        e.preventDefault();
        e.stopPropagation();
        const td = e.target.closest('td[data-stamp-unit]');
        if (!td) return;
        const lineId = td.getAttribute('data-line-id');
        if (!lineId) return;
        const bidId = td.getAttribute('data-bid-id');
        if (bidId && String(bidId) !== String(stampBidId.value)) return;
        applyStampClick(lineId, e);
        return;
    }
    if (!copyMode.value) return;
    e.preventDefault();
    e.stopPropagation();
    const td = e.target.closest('td[data-copy-col]');
    if (!td) return;
    // Prefer unit-price columns from postavka when selecting ranges for copy.
    const tr = td.closest('tr[data-row-index]');
    if (!tr) return;
    applyCopyClick(Number(tr.getAttribute('data-row-index')), td.getAttribute('data-copy-col'), e);
}

function applyStampClick(lineId, e) {
    const list = visibleRows.value.filter((r) => !r.van_obrade && !r.nije_pozicija);
    const ids = list.map((r) => String(r.line_id));
    const index = ids.indexOf(String(lineId));
    if (index < 0) {
        stampSel.value = new Set([String(lineId)]);
        stampAnchor.value = String(lineId);
        return;
    }
    if (e.shiftKey && stampAnchor.value && ids.includes(String(stampAnchor.value))) {
        const a = ids.indexOf(String(stampAnchor.value));
        const from = Math.min(a, index);
        const to = Math.max(a, index);
        const next = new Set();
        for (let i = from; i <= to; i++) next.add(ids[i]);
        stampSel.value = next;
        stampAnchor.value = String(lineId);
    } else if (e.ctrlKey || e.metaKey) {
        const next = new Set(stampSel.value);
        const id = String(lineId);
        if (next.has(id)) next.delete(id);
        else next.add(id);
        stampSel.value = next;
        stampAnchor.value = id;
    } else {
        stampSel.value = new Set([String(lineId)]);
        stampAnchor.value = String(lineId);
    }
}

function openStampReview(useAll = false) {
    const bidId = stampBidId.value;
    const list = visibleRows.value.filter((r) => !r.van_obrade && !r.nije_pozicija);
    const picked = useAll ? list : list.filter((r) => stampSel.value.has(String(r.line_id)));
    const fresh = [];
    let skipped = 0;
    picked.forEach((row) => {
        if (lineStampedForBid(row.line_id, bidId)) {
            skipped++;
            return;
        }
        const cell = row.bids?.[bidId];
        let cena = cell?.cena ?? null;
        if (stampBidRucna.value && cell?.note_jc?.text) {
            const fromNote = parseAmount(cell.note_jc.text);
            if (fromNote !== null) cena = fromNote;
        }
        if (cena === null || cena === '') return;
        fresh.push({
            line_id: row.line_id,
            sifra: row.sifra || row.redni_broj || '',
            opis: row.opis || '',
            cena: Number(cena),
            kolicina: row.predmer_kolicina !== null && row.predmer_kolicina !== undefined
                ? Number(row.predmer_kolicina)
                : null,
        });
    });
    stampRows.value = fresh;
    stampError.value = fresh.length === 0
        ? (skipped > 0 ? 'Ove pozicije su već pečatirane.' : 'Nema jediničnih cena za pečat.')
        : '';
    stampModal.value = true;
}

const stampPreview = computed(() => {
    const margin = parseAmount(stampMargin.value);
    const factor = margin === null ? null : (1 + margin / 100);
    return stampRows.value.map((row) => {
        const margined = (row.cena !== null && factor !== null) ? Math.round(row.cena * factor * 100) / 100 : null;
        const ukupno = (margined !== null && row.kolicina !== null) ? Math.round(margined * row.kolicina * 10000) / 10000 : null;
        return { ...row, margined, ukupno };
    });
});

async function saveStamp() {
    const margin = parseAmount(stampMargin.value);
    if (margin === null) {
        stampError.value = 'Unesi procenat.';
        return;
    }
    if (stampRows.value.length === 0) {
        stampError.value = 'Nema jediničnih cena za pečat.';
        return;
    }
    stampSaving.value = true;
    stampError.value = '';
    stampStatus.value = 'Čuvam pečat…';
    try {
        const { data } = await axios.post(props.urls.stamp, {
            bid_id: Number(stampBidId.value),
            margin_percent: margin,
            line_ids: stampRows.value.map((r) => r.line_id),
        }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        if (data?.istorija) pecatHistory.value.unshift(data.istorija);
        const slot = data?.slot || 'puna';
        (data?.predmer || []).forEach((row) => {
            pecatLinije[String(row.line_id)] = {
                bid_id: Number(stampBidId.value),
                margin_percent: margin,
                cena: row.cena,
                ukupno: row.ukupno,
            };
            applyPredmerPrices(row.line_id, { cena: row.cena, ukupno: row.ukupno });
            applySelectionSlot(row.line_id, slot, stampBidId.value);
        });
        stampStatus.value = 'Preračunavam formule (ukupno + rekapitulacija)…';
        await refreshFormulas({ force: true });
        stampStatus.value = '';
        stampModal.value = false;
        endStampMode();
        showFlash(data?.message || 'Pečat sačuvan');
    } catch (err) {
        stampError.value = err?.response?.data?.message || 'Pečat nije sačuvan.';
        stampStatus.value = '';
    } finally {
        stampSaving.value = false;
    }
}

async function pickPrice(row, bid) {
    if (stampMode.value || copyMode.value) return;
    if (!canEdit.value) return;
    if (!row.in_predmer) return;
    const url = props.urls.select_tpl.replace('__LINE__', String(row.line_id));
    const tip = bid.tip || 'radimaterijal';
    let slot = 'puna';
    if (tip === 'rad') slot = 'rad';
    else if (tip === 'materijal') slot = 'materijal';
    const current = tip === 'rad'
        ? row.selected_rad_bid_id
        : (tip === 'materijal' ? row.selected_materijal_bid_id : row.selected_bid_id);
    const bidId = String(current) === String(bid.id) ? null : bid.id;
    if (bidId !== null && !props.margin.defined) {
        showFlash('FI nije unet. Unesi FI % u TEP 0 na tenderu, pa ponovo izaberi cenu.', true);
        return;
    }
    try {
        const { data } = await axios.post(url, { bid_id: bidId, slot }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        const idx = rows.value.findIndex((r) => r.line_id === row.line_id);
        if (idx >= 0) {
            const next = { ...rows.value[idx] };
            next.selected_bid_id = data.selected_bid_id ?? null;
            next.selected_rad_bid_id = data.selected_rad_bid_id ?? null;
            next.selected_materijal_bid_id = data.selected_materijal_bid_id ?? null;
            rows.value.splice(idx, 1, next);
            syncRowCoverage(row.line_id, {
                fali_materijal: !!data.fali_materijal,
                fali_izvodjenje: !!data.fali_izvodjenje,
                fali_kolicina: !!data.fali_kolicina,
            });
        }
        const picked = data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id;
        if (picked && data.composed) {
            applyPredmerPrices(row.line_id, data.composed);
        } else if (!picked) {
            // Clearing selection: leave original grid until formula refresh / next paint.
        }
        if (data.formula_pending || data.composed) await refreshFormulas({ force: true });
        showFlash('Izbor sačuvan');
    } catch (err) {
        showFlash(err?.response?.data?.message || 'Izbor cene nije sačuvan.', true);
    }
}

function openNoteEditor(row, bid) {
    if (!canEdit.value) return;
    noteTarget.value = { row, bid };
    noteText.value = row.bids?.[bid.id]?.note_jc?.text || '';
    noteError.value = '';
    noteModal.value = true;
}

async function saveNoteText(text) {
    const target = noteTarget.value;
    if (!target) return false;
    noteSaving.value = true;
    noteError.value = '';
    try {
        const { data } = await axios.post(props.urls.cell_note, {
            match_key: target.row.match_key,
            cell_key: `b:${target.bid.id}:jc`,
            text,
        }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        const idx = rows.value.findIndex((r) => r.line_id === target.row.line_id);
        if (idx >= 0) {
            const next = { ...rows.value[idx], bids: { ...rows.value[idx].bids } };
            const cell = { ...(next.bids[String(target.bid.id)] || next.bids[target.bid.id] || {}) };
            cell.note_jc = String(text).trim() === ''
                ? null
                : { text: data.text || text, name: data.name || '' };
            if (data.rucna) {
                if (data.rucna_cena !== null && data.rucna_cena !== undefined && data.rucna_cena !== '') {
                    cell.cena = data.rucna_cena;
                }
                if (data.rucna_ukupno !== null && data.rucna_ukupno !== undefined && data.rucna_ukupno !== '') {
                    cell.ukupno = data.rucna_ukupno;
                }
            }
            next.bids[String(target.bid.id)] = cell;
            rows.value.splice(idx, 1, next);
        }
        if (data.composed) {
            applyPredmerPrices(target.row.line_id, data.composed);
        }
        if (Array.isArray(data.formula_cells) && data.formula_cells.length) {
            paintFormulaCells(data.formula_cells);
        }
        if (data.formula_pending) {
            await refreshFormulas({ force: true });
        }
        return true;
    } catch (err) {
        noteError.value = err?.response?.data?.message || 'Napomena nije sačuvana.';
        return false;
    } finally {
        noteSaving.value = false;
    }
}

async function confirmNote() {
    const ok = await saveNoteText(noteText.value);
    if (ok) noteModal.value = false;
}

function openDigitronFromNote() {
    digitronExpr.value = noteText.value || '';
    digitronFresh.value = digitronExpr.value.includes('=');
    digitronError.value = '';
    digitronOpen.value = true;
}

function evaluateArithmetic(raw) {
    let src = String(raw || '').replace(/×/g, '*').replace(/÷/g, '/').replace(/−/g, '-').replace(/\s/g, '');
    src = src.replace(/(\d),(\d)/g, '$1.$2');
    if (src === '' || !/^[\d.+\-*/()]+$/.test(src)) return null;
    let i = 0;
    const peek = () => src[i];
    function readNumber() {
        let s = '';
        let dot = false;
        while (i < src.length && /[\d.]/.test(src[i])) {
            if (src[i] === '.') {
                if (dot) return null;
                dot = true;
            }
            s += src[i++];
        }
        if (s === '' || s === '.') return null;
        const n = Number(s);
        return Number.isFinite(n) ? n : null;
    }
    function factor() {
        if (peek() === '+') { i++; return factor(); }
        if (peek() === '-') { i++; const v = factor(); return v === null ? null : -v; }
        if (peek() === '(') {
            i++;
            const v = expr();
            if (v === null || peek() !== ')') return null;
            i++;
            return v;
        }
        return readNumber();
    }
    function term() {
        let v = factor();
        if (v === null) return null;
        while (peek() === '*' || peek() === '/') {
            const op = src[i++];
            const r = factor();
            if (r === null || (op === '/' && r === 0)) return null;
            v = op === '*' ? v * r : v / r;
        }
        return v;
    }
    function expr() {
        let v = term();
        if (v === null) return null;
        while (peek() === '+' || peek() === '-') {
            const op = src[i++];
            const r = term();
            if (r === null) return null;
            v = op === '+' ? v + r : v - r;
        }
        return v;
    }
    const result = expr();
    if (result === null || i !== src.length || !Number.isFinite(result)) return null;
    return result;
}

function formatCalcResult(n) {
    const rounded = Math.round((n + Number.EPSILON) * 10000) / 10000;
    if (!Number.isFinite(rounded)) return null;
    return rounded.toFixed(4).replace(/0+$/, '').replace(/\.$/, '').replace('.', ',');
}

function digitronLeft(text) {
    const eq = text.lastIndexOf('=');
    return eq >= 0 ? text.slice(0, eq) : text;
}

function digitronEndsWithOp(text) {
    return /[+\-×÷*/−]$/.test(text);
}

function digitronOpenParens(text) {
    let n = 0;
    for (let k = 0; k < text.length; k++) {
        if (text[k] === '(') n++;
        else if (text[k] === ')') n--;
    }
    return n;
}

function pressDigitron(key) {
    const current = digitronExpr.value;
    if (key === 'c') {
        digitronExpr.value = '';
        digitronFresh.value = false;
        digitronError.value = '';
        return;
    }
    if (key === 'bs') {
        const base = digitronFresh.value ? digitronLeft(current) : current;
        digitronExpr.value = base.slice(0, -1);
        digitronFresh.value = false;
        digitronError.value = '';
        return;
    }
    if (key === '=') {
        const left = digitronLeft(current).replace(/[+\-×÷*/−]+$/, '');
        const n = evaluateArithmetic(left);
        const shown = n === null ? null : formatCalcResult(n);
        if (shown === null) {
            digitronError.value = 'Izraz se ne može izračunati.';
            return;
        }
        digitronExpr.value = `${left}=${shown}`;
        digitronFresh.value = true;
        digitronError.value = '';
        return;
    }
    if (key === '(') {
        let base = digitronFresh.value ? '' : current;
        digitronFresh.value = false;
        if (base !== '' && !digitronEndsWithOp(base) && !/\($/.test(base)) base += '×';
        digitronExpr.value = `${base}(`;
        return;
    }
    if (key === ')') {
        let base = digitronFresh.value ? digitronLeft(current) : current;
        digitronFresh.value = false;
        if (digitronOpenParens(base) <= 0 || digitronEndsWithOp(base) || /\($/.test(base)) return;
        digitronExpr.value = `${base})`;
        return;
    }
    if (key === '+' || key === '-' || key === '*' || key === '/') {
        const symbol = key === '*' ? '×' : (key === '/' ? '÷' : (key === '-' ? '−' : '+'));
        let base = current;
        if (digitronFresh.value) {
            const eq = current.lastIndexOf('=');
            base = eq >= 0 ? current.slice(eq + 1) : current;
        }
        if (base === '' || /\($/.test(base)) {
            if (key === '-') digitronExpr.value = `${base}−`;
            digitronFresh.value = false;
            return;
        }
        if (digitronEndsWithOp(base)) base = base.slice(0, -1);
        digitronExpr.value = base + symbol;
        digitronFresh.value = false;
        return;
    }
    if (key === ',') {
        let base = digitronFresh.value ? '' : current;
        digitronFresh.value = false;
        if (digitronEndsWithOp(base) || base === '' || /\($/.test(base)) base += '0';
        const token = (base.match(/[\d,]+$/) || [''])[0];
        if (token.indexOf(',') !== -1) return;
        digitronExpr.value = `${base},`;
        return;
    }
    if (/^\d$/.test(key)) {
        let base = digitronFresh.value ? '' : current;
        if (/\)$/.test(base)) base += '×';
        digitronExpr.value = base + key;
        digitronFresh.value = false;
    }
}

async function saveDigitron() {
    const raw = digitronExpr.value.trim();
    if (raw === '') {
        digitronError.value = 'Unesi izraz.';
        return;
    }
    const left = digitronLeft(raw).replace(/[+\-×÷*/−]+$/, '').trim();
    const n = evaluateArithmetic(left);
    const shown = n === null ? null : formatCalcResult(n);
    if (shown === null) {
        digitronError.value = 'Izraz se ne može izračunati.';
        return;
    }
    const text = `${left}=${shown}`;
    const ok = await saveNoteText(text);
    if (ok) {
        noteText.value = text;
        digitronOpen.value = false;
        noteModal.value = false;
        showFlash('Izraz sačuvan');
    }
}

async function refreshFormulas(_opts = {}) {
    formulaStatus.value = 'Preračunavam formule (ukupno + rekapitulacija)…';
    try {
        const { data } = await axios.post(props.urls.formulas, {}, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        paintFormulaCells(data?.formula_cells || []);
        formulaStatus.value = 'Formule ažurirane';
        setTimeout(() => {
            if (formulaStatus.value === 'Formule ažurirane') formulaStatus.value = '';
        }, 1800);
        return true;
    } catch {
        formulaStatus.value = 'Preračun formula nije uspeo';
        return false;
    }
}

function displayGridCell(row, header) {
    if (props.permissions.hide_predmer_prices && (header.kind === 'cena' || header.kind === 'ukupno')) {
        return '—';
    }
    const fv = row.grid_formula_values?.[header.index];
    if (fv !== undefined && fv !== null && fv !== '') return String(fv);
    return row.grid_cells?.[header.index] ?? '';
}

function hasSelectedPrice(row) {
    return !!(row?.selected_bid_id || row?.selected_rad_bid_id || row?.selected_materijal_bid_id);
}

function openPredmerFi(row) {
    if (!canEdit.value || !hasSelectedPrice(row) || !props.urls.predmer_fi_tpl) return;
    const selectedIds = [row.selected_bid_id, row.selected_rad_bid_id, row.selected_materijal_bid_id]
        .filter((id) => id !== null && id !== undefined && id !== '');
    const selectedCell = selectedIds.length === 1
        ? (row.bids?.[String(selectedIds[0])] || row.bids?.[selectedIds[0]] || {})
        : {};
    fiTarget.value = row;
    fiForm.margin_percent = row.fi_percent !== null && row.fi_percent !== undefined
        ? String(row.fi_percent)
        : (props.margin?.percent ?? '');
    fiForm.unit_amount = selectedCell.cena !== null && selectedCell.cena !== undefined && selectedCell.cena !== ''
        ? String(selectedCell.cena)
        : '';
    fiError.value = '';
    fiModal.value = true;
}

async function savePredmerFi() {
    const row = fiTarget.value;
    if (!row || fiSaving.value) return;
    const margin = parseAmount(fiForm.margin_percent);
    if (margin === null) {
        fiError.value = 'Unesi FI procenat.';
        return;
    }
    const unit = fiForm.unit_amount === '' ? null : parseAmount(fiForm.unit_amount);
    if (fiForm.unit_amount !== '' && unit === null) {
        fiError.value = 'Osnovna jedinična cena nije ispravna.';
        return;
    }
    fiSaving.value = true;
    fiError.value = '';
    try {
        const url = props.urls.predmer_fi_tpl.replace('__LINE__', String(row.line_id));
        const { data } = await axios.post(url, {
            margin_percent: margin,
            unit_amount: unit,
        }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        if (data?.composed) applyPredmerPrices(row.line_id, data.composed);
        const idx = rows.value.findIndex((r) => String(r.line_id) === String(row.line_id));
        if (idx >= 0) {
            const next = { ...rows.value[idx], fi_percent: data.margin_percent ?? margin };
            rows.value.splice(idx, 1, next);
        }
        fiModal.value = false;
        showFlash('FI i jedinična cena su sačuvani');
        if (data?.formula_pending || data?.composed) await refreshFormulas({ force: true });
    } catch (err) {
        fiError.value = err?.response?.data?.message || 'FI nije sačuvan.';
    } finally {
        fiSaving.value = false;
    }
}

function formatPredmerAmount(n) {
    if (n === null || n === undefined || n === '') return null;
    const num = Number(n);
    if (!Number.isFinite(num)) return null;
    return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(num);
}

function applyPredmerPrices(lineId, composed) {
    if (!composed || props.permissions.hide_predmer_prices) return;
    const idx = rows.value.findIndex((r) => String(r.line_id) === String(lineId));
    if (idx < 0) return;
    const next = { ...rows.value[idx] };
    const cells = [...(next.grid_cells || [])];
    const values = [...(next.grid_formula_values || [])];
    headers.value.forEach((h) => {
        if (h.kind === 'cena' && composed.cena !== null && composed.cena !== undefined && composed.cena !== '') {
            const text = formatPredmerAmount(composed.cena);
            if (text !== null) {
                cells[h.index] = text;
                values[h.index] = text;
            }
        }
        if (h.kind === 'ukupno' && composed.ukupno !== null && composed.ukupno !== undefined && composed.ukupno !== '') {
            const text = formatPredmerAmount(composed.ukupno);
            if (text !== null) {
                cells[h.index] = text;
                values[h.index] = text;
            }
        }
    });
    next.grid_cells = cells;
    next.grid_formula_values = values;
    if (composed.cena !== null && composed.cena !== undefined && composed.cena !== '') {
        next.predmer_cena = Number(composed.cena);
    }
    if (composed.ukupno !== null && composed.ukupno !== undefined && composed.ukupno !== '') {
        next.predmer_ukupno = Number(composed.ukupno);
    }
    rows.value.splice(idx, 1, next);
}

function applySelectionSlot(lineId, slot, bidId) {
    const idx = rows.value.findIndex((r) => String(r.line_id) === String(lineId));
    if (idx < 0) return;
    const next = { ...rows.value[idx] };
    const id = bidId === null || bidId === undefined || bidId === '' ? null : Number(bidId);
    if (slot === 'rad') {
        next.selected_rad_bid_id = id;
        next.selected_bid_id = null;
    } else if (slot === 'materijal') {
        next.selected_materijal_bid_id = id;
        next.selected_bid_id = null;
    } else {
        next.selected_bid_id = id;
        next.selected_rad_bid_id = null;
        next.selected_materijal_bid_id = null;
    }
    rows.value.splice(idx, 1, next);
    syncRowCoverage(lineId);
}

/**
 * Same rules as OfferComparisonLine::priceCoverage:
 * - rad only → fali materijal
 * - materijal only → fali izvođenje
 * - both slots or full rad+materijal bid → covered
 */
function syncRowCoverage(lineId, serverFlags = null) {
    const idx = rows.value.findIndex((r) => String(r.line_id) === String(lineId));
    if (idx < 0) return;
    const next = { ...rows.value[idx] };
    if (serverFlags) {
        next.fali_materijal = !!serverFlags.fali_materijal;
        next.fali_izvodjenje = !!serverFlags.fali_izvodjenje;
        next.fali_kolicina = !!serverFlags.fali_kolicina;
    } else {
        let combined = next.selected_bid_id ? Number(next.selected_bid_id) : null;
        let rad = next.selected_rad_bid_id ? Number(next.selected_rad_bid_id) : null;
        let mat = next.selected_materijal_bid_id ? Number(next.selected_materijal_bid_id) : null;
        if (combined) {
            const tip = props.bids.find((b) => String(b.id) === String(combined))?.tip || 'radimaterijal';
            if (tip === 'rad') {
                rad = rad || combined;
                combined = null;
            } else if (tip === 'materijal') {
                mat = mat || combined;
                combined = null;
            }
        }
        const hasQty = next.predmer_kolicina !== null && next.predmer_kolicina !== undefined && next.predmer_kolicina !== '';
        const vanBroja = !!(next.van_obrade || next.nije_pozicija);
        next.fali_materijal = !vanBroja && hasQty && combined === null && rad !== null && mat === null;
        next.fali_izvodjenje = !vanBroja && hasQty && combined === null && mat !== null && rad === null;
    }
    const filters = [...(next.filters || [])].filter((f) => f !== 'fali_materijal');
    if (next.fali_materijal || next.fali_izvodjenje || next.fali_kolicina) filters.push('fali_materijal');
    next.filters = filters;
    rows.value.splice(idx, 1, next);
}

function paintFormulaCells(list) {
    if (!Array.isArray(list) || !list.length) return;
    list.forEach((cell) => {
        if (!cell || cell.line_id == null || Number(cell.line_id) <= 0) return;
        const idx = rows.value.findIndex((r) => String(r.line_id) === String(cell.line_id));
        if (idx < 0) return;
        const header = headers.value.find((h) => Number(h.index) === Number(cell.index));
        // Unit price column stays with pečat / izbor; formulas paint ukupno + other deps + recap.
        if (header?.kind === 'cena') return;
        const next = { ...rows.value[idx] };
        const values = [...(next.grid_formula_values || [])];
        values[cell.index] = cell.formatted;
        next.grid_formula_values = values;
        const display = [...(next.grid_cells || [])];
        display[cell.index] = cell.formatted;
        next.grid_cells = display;
        rows.value.splice(idx, 1, next);
    });
}

function isPicked(row, bid) {
    const tip = bid.tip || 'radimaterijal';
    if (tip === 'rad') return String(row.selected_rad_bid_id || '') === String(bid.id);
    if (tip === 'materijal') return String(row.selected_materijal_bid_id || '') === String(bid.id);
    return String(row.selected_bid_id || '') === String(bid.id);
}

function savePriceFormat() {
    if (!canEdit.value || savingPriceFormat.value) return;
    savingPriceFormat.value = true;
    router.post(props.urls.price_format, { price_format: priceFormat.value }, {
        preserveScroll: true,
        onFinish: () => { savingPriceFormat.value = false; },
        onSuccess: () => showFlash('Format cene sačuvan'),
        onError: () => showFlash('Format cene nije sačuvan.', true),
    });
}

function saveDraft() {
    if (!canEdit.value || savingDraft.value) return;
    savingDraft.value = true;
    router.post(props.urls.draft_save, {}, {
        preserveScroll: true,
        onFinish: () => { savingDraft.value = false; },
    });
}

function publishDraft() {
    if (!openDraft.value || !canEdit.value) return;
    if (!window.confirm(`Objaviti varijantu v${openDraft.value.version_no}? Otvoriće se forma izlazne ponude, a ZIP će biti priložen na Upload ponude.`)) {
        return;
    }
    router.post(openDraft.value.publish_url, { dodatne: publishDodatne.value }, {
        preserveScroll: true,
        onSuccess: (page) => {
            const message = page.props.flash?.error;
            if (message) window.alert(message);
        },
    });
}

function downloadObrada() {
    const ids = visibleRows.value.map((r) => r.line_id).filter(Boolean);
    if (!ids.length) {
        showFlash('Nema vidljivih pozicija za preuzimanje.', true);
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = props.urls.obrada_dokument;
    const token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = csrf();
    form.appendChild(token);
    ids.forEach((id) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'line_ids[]';
        input.value = String(id);
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

async function saveValueColumns() {
    if (!canEdit.value || savingValueCols.value) return;
    savingValueCols.value = true;
    valueColsHint.value = 'Čuvam…';
    const payload = {
        price_headers: formulaForm.unit ? [formulaForm.unit] : [],
        formula_opis: formulaForm.opis || '',
        formula_jedinicna: formulaForm.jedinicna || formulaForm.unit || '',
        formula_kolicina: formulaForm.kolicina || '',
        formula_ukupno: formulaForm.ukupno || '',
        recap: recapSheets.value.map((sheet, idx) => ({
            key: sheet.key,
            indexes: recapChecks[idx] || [],
        })),
    };
    try {
        const { data } = await axios.post(props.urls.value_columns, payload, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        valueColsHint.value = data?.message || 'Sačuvano';
        if (data?.reload) {
            router.reload({ preserveScroll: true });
        }
    } catch (err) {
        valueColsHint.value = err?.response?.data?.message || 'Nije sačuvano';
        showFlash(valueColsHint.value, true);
    } finally {
        savingValueCols.value = false;
    }
}

function openManualModal() {
    manualForm.label = '';
    manualForm.tip_angazovanja = 'rad';
    manualForm.idempotency_key = (typeof crypto !== 'undefined' && crypto.randomUUID)
        ? crypto.randomUUID()
        : `m-${Date.now()}-${Math.random().toString(16).slice(2)}`;
    manualModal.value = true;
}

function saveManualBid() {
    if (!canEdit.value || manualSaving.value || !manualForm.label.trim()) return;
    manualSaving.value = true;
    router.post(props.urls.manual_bid, {
        label: manualForm.label.trim(),
        tip_angazovanja: manualForm.tip_angazovanja,
        idempotency_key: manualForm.idempotency_key,
    }, {
        preserveScroll: false,
        onFinish: () => { manualSaving.value = false; },
        onSuccess: () => { manualModal.value = false; },
        onError: () => showFlash('Ručna ponuda nije dodata.', true),
    });
}

function saveBidComment(bid) {
    if (!canEdit.value || commentSavingId.value) return;
    commentSavingId.value = bid.id;
    const url = props.urls.bid_comment_tpl.replace('__BID__', String(bid.id));
    router.post(url, { comment: commentDrafts[bid.id] || '' }, {
        preserveScroll: true,
        onFinish: () => { commentSavingId.value = null; },
        onSuccess: () => showFlash('Komentar sačuvan'),
        onError: () => showFlash('Komentar nije sačuvan.', true),
    });
}

async function toggleBidSheetReady(item, sheet) {
    if (!canEdit.value) return;
    try {
        const { data } = await axios.post(props.urls.sheet_ready, {
            source: 'bid',
            bid_id: item.bid_id,
            sheet_name: sheet.name,
            is_ready: !sheet.is_ready,
        }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        bidSheetsDraft.value = bidSheetsDraft.value.map((row) => {
            if (row.bid_id !== item.bid_id) return row;
            return {
                ...row,
                sheets: row.sheets.map((s) => (s.name === sheet.name
                    ? {
                        ...s,
                        is_ready: !!data.is_ready,
                        ready_by_name: data.ready_by_name || null,
                        ready_at: data.ready_at || null,
                    }
                    : s)),
            };
        });
    } catch (err) {
        showFlash(err?.response?.data?.message || 'Status sheeta nije sačuvan.', true);
    }
}

function applyBidSheets() {
    if (!canEdit.value || bidSheetsSaving.value) return;
    if (!window.confirm('Primeniti izabrane sheetove ponuda i uparivanje sa predmerom? Poređenje se računa ponovo, a postojeći izbori cena se zadržavaju kada pozicija ostane u analizi.')) {
        return;
    }
    bidSheetsSaving.value = true;
    const payload = {
        bid_sheet_scope: bidSheetsDraft.value.map((item) => item.bid_id),
        bid_sheets: {},
        bid_sheet_pair: {},
    };
    bidSheetsDraft.value.forEach((item) => {
        // Upareni sheet je po definiciji deo analize. Time sprečavamo da
        // korisnik izabere predmer u dropdown-u, ali nenamerno ostavi ponudu
        // isključenu pa rerun upiše prazne vrednosti za taj sheet.
        payload.bid_sheets[item.bid_id] = item.sheets
            .filter((s) => s.enabled || String(s.paired_predmer || '').trim() !== '')
            .map((s) => s.name);
        payload.bid_sheet_pair[item.bid_id] = item.sheets.map((s) => ({
            sheet: s.name,
            predmer: s.paired_predmer || '',
        }));
    });
    router.post(props.urls.sheets, payload, {
        preserveScroll: false,
        onFinish: () => { bidSheetsSaving.value = false; },
    });
}

async function toggleBidEye(bid) {
    const next = new Set(hiddenBidIds.value);
    const id = String(bid.id);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    hiddenBidIds.value = next;
    await persistViewPrefs();
}

async function toggleFileEye(fileName) {
    const next = new Set(hiddenFiles.value);
    const key = String(fileName || '');
    if (!key) return;
    if (next.has(key)) next.delete(key);
    else next.add(key);
    hiddenFiles.value = next;
    await persistViewPrefs();
}

async function toggleSheetReady(fileName, sheet) {
    if (!canEdit.value || !props.urls.sheet_ready) return;
    try {
        const { data } = await axios.post(props.urls.sheet_ready, {
            source: 'predmer',
            sheet_name: sheet.name,
            is_ready: !sheet.is_ready,
        }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
        predmerFiles.value = predmerFiles.value.map((file) => {
            if (file.file !== fileName) return file;
            return {
                ...file,
                sheets: file.sheets.map((s) => (s.key === sheet.key && s.name === sheet.name
                    ? {
                        ...s,
                        is_ready: !!data.is_ready,
                        ready_by_name: data.ready_by_name || null,
                        ready_at: data.ready_at || null,
                    }
                    : s)),
            };
        });
    } catch (err) {
        showFlash(err?.response?.data?.message || 'Status sheeta nije sačuvan.', true);
    }
}

async function persistViewPrefs() {
    if (!props.urls.view_prefs || prefsSaving.value) return;
    prefsSaving.value = true;
    try {
        await axios.post(props.urls.view_prefs, {
            hidden_bid_ids: [...hiddenBidIds.value].map(Number),
            hidden_files: [...hiddenFiles.value],
            sheet: props.sheet.selected_key || null,
            kind: filterKind.value === 'all' ? null : filterKind.value,
        }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        });
    } catch {
        showFlash('Podešavanje prikaza nije sačuvano.', true);
    } finally {
        prefsSaving.value = false;
    }
}

watch(filterKind, () => { persistViewPrefs(); });

function onKeydown(e) {
    if (e.key === 'Escape') {
        if (digitronOpen.value) { digitronOpen.value = false; return; }
        if (noteModal.value) { noteModal.value = false; return; }
        if (fiModal.value) { fiModal.value = false; return; }
        if (stampMode.value) endStampMode();
        if (copyMode.value) { copyMode.value = false; clearCopy(); }
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    nextTick(() => refreshFormulas());
});
onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
  <Head :title="comparison.title || 'Analiza ponuda'" />

  <div class="container-fluid ui-level2-list-page py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div>
        <h2 class="h4 mb-1">{{ comparison.title }}</h2>
        <div class="small text-muted">
          <span v-if="comparison.tender_name">Tender: {{ comparison.tender_name }}</span>
          <span v-if="comparison.project_name" class="ms-2">Projekat: {{ comparison.project_name }}</span>
          <span class="ms-2">#{{ comparison.id }}</span>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <Link :href="urls.index" class="btn btn-outline-secondary btn-sm">Nazad na listu</Link>
        <Link v-if="permissions.can_view_log" :href="urls.log" class="btn btn-outline-secondary btn-sm">Log</Link>
      </div>
    </div>

    <div v-if="flash" class="alert alert-success py-2">{{ flash }}</div>
    <div v-if="flashError" class="alert alert-danger py-2">{{ flashError }}</div>
    <div v-if="meta.izlazna_published" class="alert alert-success py-2">Izlazna ponuda je objavljena iz ove analize.</div>
    <div v-if="formula_errors?.length" class="alert alert-warning py-2 small">
      Formula greške: {{ formula_errors.slice(0, 3).join(' · ') }}
    </div>

    <div class="card mb-3">
      <div class="card-header py-2">
        <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0" @click="postavkaOpen = !postavkaOpen">
          Postavka
          <i class="bi" :class="postavkaOpen ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
      </div>
      <div v-show="postavkaOpen" class="card-body py-3">
        <div class="small text-muted mb-2">
          Izabrano {{ fill.filled || 0 }} od {{ fill.total || 0 }} pozicija
          · Popunjeno {{ fill.percent || 0 }}%
          · Naša vrednost: {{ composed_total != null ? fmt(composed_total) : '—' }}
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <div class="btn-group">
            <button type="button" class="btn btn-success dropdown-toggle" data-bs-toggle="dropdown" :disabled="!zipReady">
              Preuzmi izlaznu (ZIP)
            </button>
            <ul class="dropdown-menu">
              <li><a class="dropdown-item" :href="zipReady ? urls.izlazna_zip_bez : undefined">Bez dodatnih pozicija</a></li>
              <li><a class="dropdown-item" :href="zipReady ? urls.izlazna_zip_sa : undefined">Sa dodatnim pozicijama</a></li>
            </ul>
          </div>
          <button v-if="canEdit" type="button" class="btn btn-outline-success" :disabled="savingDraft" @click="saveDraft">
            {{ savingDraft ? 'Čuvam…' : 'Sačuvaj verziju' }}
          </button>
          <template v-if="openDraft && comparison.tender_id && canEdit">
            <select v-model="publishDodatne" class="form-select form-select-sm" style="width:auto;">
              <option value="0">Bez dodatnih pozicija</option>
              <option value="1">Sa dodatnim pozicijama</option>
            </select>
            <button type="button" class="btn btn-success" @click="publishDraft">Objavi v{{ openDraft.version_no }}</button>
          </template>
          <span class="small text-muted mb-0">FI % (TEP 0)</span>
          <span
            class="form-control form-control-sm"
            :class="margin.defined ? 'bg-light' : 'bg-warning-subtle text-danger'"
            style="width:auto;min-width:6.5rem;"
          >
            {{ margin.defined ? Math.round(Number(margin.percent || 0)) : 'Nije uneta' }}
          </span>
          <a v-if="comparison.tender_id" :href="urls.tenders" class="small">Izmena na TEP 0</a>
          <label class="small text-muted mb-0" for="oc-price-format">Format cene</label>
          <select
            id="oc-price-format"
            v-model="priceFormat"
            class="form-select form-select-sm"
            style="width:auto;max-width:22rem;"
            :disabled="!canEdit || savingPriceFormat"
            @change="savePriceFormat"
          >
            <option v-for="opt in price_formats" :key="opt.key" :value="opt.key">{{ opt.label }}</option>
          </select>
          <span class="small text-muted">Čuva se odmah</span>
          <button type="button" class="btn btn-outline-dark" @click="downloadObrada">Preuzmi dokument obrade</button>
        </div>

        <div v-if="pickerHeaders.length || recapSheets.length" class="border-top mt-3 pt-3">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <div class="small fw-semibold mb-0">Kolone predmera: opis (uparivanje), cena (FI) i formula obračuna.</div>
            <span class="small text-muted">{{ valueColsHint }}</span>
          </div>
          <label v-if="pickerHeaders.length" class="small fw-semibold mb-3 d-block">
            Jedinična cena
            <select v-model="formulaForm.unit" class="form-select form-select-sm mt-1" style="max-width:24rem;" :disabled="!canEdit" @change="saveValueColumns">
              <option value="">— izaberi kolonu —</option>
              <optgroup v-if="priceLikeHeaders.length" label="Cena / price">
                <option v-for="h in priceLikeHeaders" :key="'p-' + h.label" :value="h.label">{{ h.label }}</option>
              </optgroup>
              <optgroup v-if="otherHeaders.length" label="Ostale kolone">
                <option v-for="h in otherHeaders" :key="'o-' + h.label" :value="h.label">{{ h.label }}</option>
              </optgroup>
            </select>
          </label>

          <div v-if="recapSheets.length" class="mb-2">
            <div class="small fw-semibold mb-1">Sheetovi rekapitulacije</div>
            <div v-for="(sheet, idx) in recapSheets" :key="sheet.key" class="border rounded p-2 mb-2">
              <div class="small fw-semibold mb-1">{{ sheet.file ? sheet.file + ' · ' : '' }}{{ sheet.sheet || 'Sheet' }}</div>
              <div class="d-flex flex-wrap gap-2">
                <label v-for="h in sheet.headers" :key="sheet.key + '-' + h.index" class="form-check form-check-inline small mb-0">
                  <input
                    v-model="recapChecks[idx]"
                    class="form-check-input"
                    type="checkbox"
                    :value="h.index"
                    :disabled="!canEdit"
                    @change="saveValueColumns"
                  >
                  <span class="form-check-label">{{ h.label }}</span>
                </label>
              </div>
            </div>
          </div>

          <div class="border rounded p-2 bg-light">
            <div class="small fw-semibold mb-2">Formula obračuna i uparivanje</div>
            <div class="d-flex flex-wrap gap-3 mb-2">
              <label class="small mb-0">
                Opis pozicije
                <select v-model="formulaForm.opis" class="form-select form-select-sm mt-1" style="min-width:14rem;" :disabled="!canEdit" @change="saveValueColumns">
                  <option value="">— kolona —</option>
                  <option v-for="h in pickerHeaders" :key="'fo-' + h.label" :value="h.label">{{ h.label }}</option>
                </select>
              </label>
              <label class="small mb-0">
                Jedinična cena
                <select v-model="formulaForm.jedinicna" class="form-select form-select-sm mt-1" style="min-width:14rem;" :disabled="!canEdit" @change="saveValueColumns">
                  <option value="">— kolona —</option>
                  <option v-for="h in pickerHeaders" :key="'fj-' + h.label" :value="h.label">{{ h.label }}</option>
                </select>
              </label>
              <label class="small mb-0">
                Količina
                <select v-model="formulaForm.kolicina" class="form-select form-select-sm mt-1" style="min-width:14rem;" :disabled="!canEdit" @change="saveValueColumns">
                  <option value="">— kolona —</option>
                  <option v-for="h in pickerHeaders" :key="'fk-' + h.label" :value="h.label">{{ h.label }}</option>
                </select>
              </label>
              <label class="small mb-0">
                Cena ukupno
                <select v-model="formulaForm.ukupno" class="form-select form-select-sm mt-1" style="min-width:14rem;" :disabled="!canEdit" @change="saveValueColumns">
                  <option value="">— kolona —</option>
                  <option v-for="h in pickerHeaders" :key="'fu-' + h.label" :value="h.label">{{ h.label }}</option>
                </select>
              </label>
            </div>
            <div class="small mb-0">
              Uparivanje po opisu = <strong>{{ formulaForm.opis || '—' }}</strong><br>
              Jedinična cena = <strong>{{ formulaForm.jedinicna || formulaForm.unit || '—' }}</strong><br>
              Cena ukupno = <strong>{{ formulaForm.jedinicna || formulaForm.unit || 'jedinična cena' }}</strong>
              × <strong>{{ formulaForm.kolicina || 'količina' }}</strong>,
              upis u kolonu <strong>{{ formulaForm.ukupno || '—' }}</strong>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="canEdit" class="mb-3">
      <button type="button" class="btn btn-sm oc-btn-rucna" @click="openManualModal">
        Dodaj ponudu za ručnu kalkulaciju
      </button>
    </div>

    <div v-if="bidSheetsDraft.length" class="card mb-3 border-secondary">
      <div class="card-header py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0" @click="bidSheetsOpen = !bidSheetsOpen">
          Sheetovi ponuda
          <i class="bi" :class="bidSheetsOpen ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
      </div>
      <div v-show="bidSheetsOpen" class="card-body py-2 small">
        <p class="text-muted mb-2">Isključi sheet koji ne ulazi u poređenje. Upari sa sheetom predmera po potrebi.</p>
        <div v-for="item in bidSheetsDraft" :key="'bs-' + item.bid_id" class="mb-3">
          <div class="fw-semibold mb-1">
            {{ item.label }} — sheet-ovi
            <span class="fw-normal text-muted">· Obrađuje: {{ item.worked_by || '—' }}</span>
          </div>
          <div v-if="item.file_name" class="text-muted mb-2" style="font-size:0.78rem;">Excel: {{ item.file_name }}</div>
          <div class="d-flex flex-column gap-2">
            <div
              v-for="sheetItem in item.sheets"
              :key="item.bid_id + '-' + sheetItem.name"
              class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1"
              :class="{ 'border-success bg-success-subtle': sheetItem.is_ready }"
            >
              <label class="form-check mb-0">
                <input v-model="sheetItem.enabled" class="form-check-input" type="checkbox" :disabled="!canEdit">
                <span class="form-check-label">{{ sheetItem.name }}</span>
              </label>
              <label class="d-flex align-items-center gap-1 mb-0 text-muted">
                <span>Upari sa</span>
                <select v-model="sheetItem.paired_predmer" class="form-select form-select-sm" style="width:auto;max-width:16rem;" :disabled="!canEdit">
                  <option value="">Ceo predmer</option>
                  <option v-for="name in (bid_sheets.predmer_sheet_names || [])" :key="name" :value="name">{{ name }}</option>
                </select>
              </label>
              <button
                v-if="canEdit"
                type="button"
                class="btn btn-sm ms-auto"
                :class="sheetItem.is_ready ? 'btn-outline-success' : 'btn-outline-secondary'"
                @click="toggleBidSheetReady(item, sheetItem)"
              >
                {{ sheetItem.is_ready ? 'Spreman ✓' : 'Označi spreman' }}
              </button>
            </div>
          </div>
        </div>
        <button
          v-if="canEdit"
          type="button"
          class="btn btn-sm btn-outline-dark"
          :disabled="bidSheetsSaving"
          @click="applyBidSheets"
        >
          {{ bidSheetsSaving ? 'Primenjujem…' : 'Primeni sheet-ove i upari' }}
        </button>
      </div>
    </div>

    <div v-if="predmerFiles.length" class="card mb-3">
      <div class="card-header py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0" @click="filesPanelOpen = !filesPanelOpen">
          Tenderska dokumentacija
          <i class="bi" :class="filesPanelOpen ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <span class="small text-muted">U predmeru: {{ visibleFileCount }}/{{ predmerFiles.length }}</span>
      </div>
      <div v-show="filesPanelOpen" class="card-body py-2">
        <div class="small text-muted mb-2">Oko sakriva fajl iz grida. „Označi spreman” zaključava sheet za tim.</div>
        <div class="d-flex flex-column gap-2 small">
          <div v-for="file in predmerFiles" :key="file.file" class="border rounded p-2 bg-white">
            <div class="d-flex flex-wrap align-items-center gap-2">
              <button
                type="button"
                class="btn btn-sm btn-link text-dark p-0"
                :title="hiddenFiles.has(file.file) ? 'Prikaži fajl' : 'Sakrij fajl'"
                @click="toggleFileEye(file.file)"
              >
                <i class="bi" :class="hiddenFiles.has(file.file) ? 'bi-eye-slash' : 'bi-eye'"></i>
              </button>
              <span class="fw-semibold text-break">{{ file.file || 'Predmer' }}</span>
              <span class="badge text-bg-secondary">{{ file.sheets.length }} sheet</span>
            </div>
            <div class="d-flex flex-column gap-1 mt-2 ms-4">
              <div
                v-for="sheetItem in file.sheets"
                :key="sheetItem.key || sheetItem.name"
                class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1"
                :class="{ 'border-success bg-success-subtle': sheetItem.is_ready }"
              >
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" @click="changeSheet(sheetItem.key)">
                  {{ sheetItem.short || sheetItem.name }}
                </button>
                <span class="badge text-bg-light border">{{ sheetItem.rows }} red.</span>
                <span v-if="sheetItem.popunjeno" class="badge text-bg-success">POPUNJENO</span>
                <button
                  v-if="canEdit"
                  type="button"
                  class="btn btn-sm ms-auto"
                  :class="sheetItem.is_ready ? 'btn-outline-success' : 'btn-outline-secondary'"
                  @click="toggleSheetReady(file.file, sheetItem)"
                >
                  {{ sheetItem.is_ready ? 'Spreman ✓' : 'Označi spreman' }}
                </button>
                <span v-if="sheetItem.is_ready" class="text-muted" style="font-size:0.75rem;">
                  {{ sheetItem.ready_by_name || '—' }}
                  <template v-if="sheetItem.ready_at"> · {{ sheetItem.ready_at }}</template>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="bids.length" class="card mb-3">
      <div class="card-header py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0" @click="bidsPanelOpen = !bidsPanelOpen">
          Ponude u obradi
          <i class="bi" :class="bidsPanelOpen ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>
        <span class="small text-muted">U predmeru: {{ visibleBids.length }}/{{ bids.length }}</span>
      </div>
      <div v-show="bidsPanelOpen" class="card-body py-2">
        <div class="table-responsive">
          <table class="table table-sm mb-0 align-middle">
            <thead>
              <tr>
                <th>Naziv</th>
                <th>Link</th>
                <th>Dodatni komentar</th>
                <th>Popunjeno</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="bid in bids" :key="'panel-' + bid.id">
                <td>
                  <div class="d-flex align-items-start gap-2">
                    <button
                      type="button"
                      class="btn btn-sm btn-link text-dark p-0"
                      :title="hiddenBidIds.has(String(bid.id)) ? 'Prikaži u predmeru' : 'Sakrij u predmeru'"
                      @click="toggleBidEye(bid)"
                    >
                      <i class="bi" :class="hiddenBidIds.has(String(bid.id)) ? 'bi-eye-slash' : 'bi-eye'"></i>
                    </button>
                    <div>
                      <div class="fw-semibold">{{ bid.label }}</div>
                      <div v-if="bid.file_name" class="small text-muted">{{ bid.file_name }}</div>
                      <div class="small text-muted">Obrađuje: {{ bid.worked_by || '—' }}</div>
                    </div>
                  </div>
                </td>
                <td>
                  <a v-if="bid.file_url" :href="bid.file_url" target="_blank" rel="noopener">Otvori fajl</a>
                  <span v-else class="text-muted">—</span>
                </td>
                <td style="min-width: 14rem;">
                  <div v-if="canEdit">
                    <textarea v-model="commentDrafts[bid.id]" class="form-control form-control-sm mb-1" rows="2" maxlength="5000"></textarea>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline-dark"
                      :disabled="commentSavingId === bid.id"
                      @click="saveBidComment(bid)"
                    >
                      {{ commentSavingId === bid.id ? 'Čuvam…' : 'Sačuvaj komentar' }}
                    </button>
                  </div>
                  <span v-else class="small">{{ bid.comment || '—' }}</span>
                </td>
                <td>
                  <span class="badge" :class="bid.picked_percent >= 100 ? 'text-bg-success' : 'text-bg-secondary'">
                    {{ bid.picked }}/{{ fill.total || 0 }} · {{ bid.picked_percent }}%
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <label class="small text-muted mb-0" for="oc-sheet">Sheet predmera</label>
      <select
        id="oc-sheet"
        class="form-select form-select-sm"
        style="max-width: 320px;"
        :value="sheet.selected_key"
        @change="changeSheet($event.target.value)"
      >
        <option v-for="opt in sheet.options" :key="opt.key" :value="opt.key">
          {{ opt.label }} ({{ opt.rows }})
        </option>
      </select>
      <span v-if="sheet.pick_label" class="small text-muted">{{ sheet.pick_label }}</span>
      <span class="small text-muted">{{ meta.grid_preview_count }}/{{ meta.line_total }} redova</span>
      <span v-if="formulaStatus" class="small text-primary">{{ formulaStatus }}</span>
    </div>

    <div class="d-flex flex-wrap gap-1 mb-2">
      <button type="button" class="btn btn-sm" :class="filterKind === 'all' ? 'btn-dark' : 'btn-outline-dark'" @click="filterKind = 'all'">Sve</button>
      <button type="button" class="btn btn-sm btn-outline-danger" @click="filterKind = 'unique_a'">Samo u predmeru ({{ counts.unique_a || 0 }})</button>
      <button
        type="button"
        class="btn btn-sm"
        :class="filterKind === 'fali_materijal' ? 'btn-warning' : 'btn-outline-warning'"
        @click="filterKind = 'fali_materijal'"
      >
        Fali rad/materijal ({{ gapCount }})
      </button>
      <button type="button" class="btn btn-sm btn-outline-dark" @click="filterKind = 'naknadni'">Naknadna</button>
      <button
        type="button"
        class="btn btn-sm"
        :class="copyMode ? 'btn-success' : 'btn-outline-success'"
        :disabled="stampMode"
        @click="toggleCopyMode"
      >
        {{ copyMode ? (copySel.size ? `Kopiraj (${copySel.size})` : 'Prekini kopiranje') : 'Selektuj ćelije' }}
      </button>
    </div>

    <div v-if="stampMode" class="alert alert-dark py-2 d-flex flex-wrap align-items-center gap-2">
      <span class="me-auto">
        Pečat za {{ stampLabel }} · {{ stampSel.size }} označenih —
        selektuj kolone jedinične cene (predmer iz postavke) ili JC ponude (klik / Ctrl / Shift)
      </span>
      <button type="button" class="btn btn-sm btn-outline-light" @click="endStampMode">Otkaži</button>
      <button type="button" class="btn btn-sm btn-light" @click="openStampReview(false)">Potvrdi pečat</button>
    </div>

    <div
      id="oc-cmp-scroll"
      class="table-responsive border rounded"
      :class="{ 'oc-copy-mode': copyMode, 'oc-stamp-mode': stampMode }"
      @mousedown.capture="onGridMouseDown"
    >
      <table class="table table-sm table-bordered mb-0 align-middle oc-table js-cmp-table oc-vue-grid">
        <thead class="table-light">
          <tr>
            <th
              v-for="h in headers"
              :key="'h-' + h.index"
              class="small"
              :class="{ 'oc-unit-price': isUnitPriceHeader(h) }"
              :title="isUnitPriceHeader(h) ? 'Jedinična cena (postavka) — selektuj za pečat ili kopiranje' : undefined"
            >
              {{ h.label }}
              <span v-if="isUnitPriceHeader(h)" class="badge text-bg-primary ms-1" style="font-size:0.65rem;">JC</span>
            </th>
            <template v-if="permissions.show_position_tracking">
              <th
                v-for="bid in visibleBids"
                :key="'bh-' + bid.id"
                :colspan="bid_columns.length"
                class="text-center"
              >
                <div class="d-inline-flex align-items-center gap-1">
                  <span>{{ bid.label }}</span>
                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn btn-link btn-sm p-0"
                    :title="bid.stamped ? 'Pečatirano' : 'Pečat'"
                    @click.stop="startStamp(bid)"
                  >
                    <i class="bi" :class="bid.stamped ? 'bi-postage-fill' : 'bi-postage'"></i>
                  </button>
                </div>
                <div class="fw-normal text-muted" style="font-size:0.75rem;">
                  Obrađuje: {{ bid.worked_by || '—' }}
                </div>
                <div v-if="bid.tip_label"><span class="badge text-bg-secondary">{{ bid.tip_label }}</span></div>
              </th>
            </template>
          </tr>
          <tr v-if="permissions.show_position_tracking">
            <th v-for="h in headers" :key="'h2-' + h.index"></th>
            <template v-for="bid in visibleBids" :key="'bc-' + bid.id">
              <th v-for="col in bid_columns" :key="bid.id + '-' + col.key" class="small">{{ col.label }}</th>
            </template>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, rowIndex) in visibleRows"
            :key="row.line_id"
            :data-row-index="rowIndex"
            :class="{
              'table-warning': row.fali_materijal || row.fali_izvodjenje || row.fali_kolicina,
              'oc-naknadni': row.naknadni_radovi,
            }"
          >
            <td
              v-for="h in headers"
              :key="row.line_id + '-g-' + h.index"
              :data-copy-col="'g-' + h.index"
              :data-stamp-unit="stampMode && isUnitPriceHeader(h) ? '1' : null"
              :data-line-id="row.line_id"
              :class="{
                'oc-copy-sel': copyMode && copySel.has(rowIndex + '::g-' + h.index),
                'oc-unit-price': isUnitPriceHeader(h),
                'oc-stamp-target': stampMode && isUnitPriceHeader(h),
                'oc-stamp-sel': stampMode && isUnitPriceHeader(h) && isStampSelected(row.line_id),
              }"
              :style="(stampMode && isUnitPriceHeader(h)) || (copyMode && isUnitPriceHeader(h)) ? 'cursor: cell;' : undefined"
            >
              <span v-if="h.field === 'opis'" v-html="row.opis_html || displayGridCell(row, h)"></span>
              <template v-else>
                {{ displayGridCell(row, h) }}
                <button
                  v-if="h.kind === 'cena' && row.fi_percent !== null && row.fi_percent !== undefined && hasSelectedPrice(row) && row.predmer_cena !== null"
                  type="button"
                  class="badge rounded-pill text-bg-secondary border-0 ms-1"
                  title="Otvori FI i korekciju jedinične cene"
                  @click.stop="openPredmerFi(row)"
                >FI {{ fmt(row.fi_percent) }}%</button>
              </template>
            </td>
            <template v-if="permissions.show_position_tracking">
              <template v-for="bid in visibleBids" :key="row.line_id + '-b-' + bid.id">
                <td
                  :data-copy-col="'b-' + bid.id + '-kolicina'"
                  :class="[
                    row.bids?.[bid.id]?.css,
                    { 'oc-copy-sel': copyMode && copySel.has(rowIndex + '::b-' + bid.id + '-kolicina') },
                  ]"
                >
                  {{ fmt(row.bids?.[bid.id]?.kolicina) }}
                </td>
                <td
                  :data-copy-col="'b-' + bid.id + '-cena'"
                  :data-stamp-unit="stampMode && String(stampBidId) === String(bid.id) ? '1' : null"
                  :data-line-id="row.line_id"
                  :data-bid-id="bid.id"
                  :class="[
                    row.bids?.[bid.id]?.css,
                    {
                      'oc-copy-sel': copyMode && copySel.has(rowIndex + '::b-' + bid.id + '-cena'),
                      'oc-stamp-target': stampMode && String(stampBidId) === String(bid.id),
                      'oc-stamp-sel': stampMode && isStampSelected(row.line_id) && String(stampBidId) === String(bid.id),
                      'oc-picked': isPicked(row, bid),
                    },
                  ]"
                  :style="stampMode && String(stampBidId) === String(bid.id) ? 'cursor: cell;' : undefined"
                >
                  <span>{{ fmt(row.bids?.[bid.id]?.cena) }}</span>
                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn btn-link btn-sm p-0 ms-1"
                    title="Izmena / napomena"
                    @click.stop="openNoteEditor(row, bid)"
                  >
                    <i class="bi bi-pencil"></i>
                  </button>
                  <button
                    v-if="canEdit && bid.rucna"
                    type="button"
                    class="btn btn-link btn-sm p-0 ms-1 text-secondary"
                    title="Digitron"
                    @click.stop="openNoteEditor(row, bid); openDigitronFromNote()"
                  >
                    <i class="bi bi-calculator"></i>
                  </button>
                  <div v-if="row.bids?.[bid.id]?.note_jc?.text" class="small text-primary">{{ row.bids[bid.id].note_jc.text }}</div>
                </td>
                <td
                  :data-copy-col="'b-' + bid.id + '-ukupno'"
                  :class="[
                    row.bids?.[bid.id]?.css,
                    { 'oc-copy-sel': copyMode && copySel.has(rowIndex + '::b-' + bid.id + '-ukupno') },
                  ]"
                >
                  {{ fmt(row.bids?.[bid.id]?.ukupno) }}
                </td>
              </template>
            </template>
          </tr>
          <tr v-if="!visibleRows.length">
            <td :colspan="headers.length + (permissions.show_position_tracking ? visibleBids.length * bid_columns.length : 0)" class="text-muted text-center py-4">
              Nema redova za ovaj sheet / filter.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="small text-muted mt-2">
      Popunjeno {{ fill.filled || 0 }}/{{ fill.total || 0 }}
      · Izabrano {{ selected_value?.total != null ? fmt(selected_value.total) : '—' }}
      · Kolone jedinične cene iz postavke: selekcija → pečat ili kopiranje
      · Pečat: ikona pored naziva ponude, zatim selektuj ćelije
    </div>
  </div>

  <div v-if="fiModal" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.45);">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">FI — jedinična cena predmera</h5>
          <button type="button" class="btn-close" @click="fiModal = false"></button>
        </div>
        <div class="modal-body">
          <div class="small text-muted mb-3">{{ fiTarget?.sifra || fiTarget?.redni_broj || 'Pozicija' }} · {{ fiTarget?.opis || '—' }}</div>
          <label class="form-label small mb-1">Osnovna jedinična cena</label>
          <input v-model="fiForm.unit_amount" type="number" step="any" min="0" class="form-control mb-2" placeholder="Automatski iz izabrane cene">
          <label class="form-label small mb-1">FI %</label>
          <input v-model="fiForm.margin_percent" type="number" step="any" class="form-control">
          <div v-if="fiError" class="alert alert-danger py-2 small mt-2 mb-0">{{ fiError }}</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" :disabled="fiSaving" @click="fiModal = false">Otkaži</button>
          <button type="button" class="btn btn-primary" :disabled="fiSaving" @click="savePredmerFi">{{ fiSaving ? 'Čuvam…' : 'Sačuvaj' }}</button>
        </div>
      </div>
    </div>
  </div>

  <div v-if="stampModal" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.45);">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Pečat — {{ stampLabel }}</h5>
          <button type="button" class="btn-close" @click="stampModal = false"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted">FI % obračunava izlaznu JC: JC × (1 + FI / 100).</p>
          <div class="mb-2" style="max-width: 180px;">
            <label class="form-label small mb-1">FI %</label>
            <input v-model="stampMargin" type="number" step="any" class="form-control" placeholder="npr. 10">
          </div>
          <div v-if="stampError" class="alert alert-light border small">{{ stampError }}</div>
          <div v-if="stampStatus" class="alert alert-info py-2 small">{{ stampStatus }}</div>
          <div v-if="!stampRows.length" class="mb-2">
            <button type="button" class="btn btn-sm btn-outline-dark" :disabled="stampSaving" @click="openStampReview(true)">Sve jedinične ove ponude</button>
          </div>
          <div class="table-responsive">
            <table class="table table-sm">
              <thead><tr><th>Šifra</th><th>Opis</th><th class="text-end">JC</th><th class="text-end">Sa FI</th><th class="text-end">Ukupno</th></tr></thead>
              <tbody>
                <tr v-for="row in stampPreview" :key="row.line_id">
                  <td>{{ row.sifra || '—' }}</td>
                  <td>{{ row.opis || '—' }}</td>
                  <td class="text-end">{{ fmt(row.cena) }}</td>
                  <td class="text-end">{{ fmt(row.margined) }}</td>
                  <td class="text-end">{{ fmt(row.ukupno) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" :disabled="stampSaving" @click="stampModal = false">Zatvori</button>
          <button type="button" class="btn btn-dark" :disabled="stampSaving || !stampRows.length" @click="saveStamp">
            {{ stampSaving ? (stampStatus || 'Čuvam…') : 'Potvrdi pečat' }}
          </button>
        </div>
      </div>
    </div>
  </div>

  <div v-if="noteModal" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.45);">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Izmena JC — {{ noteTarget?.bid?.label }}</h5>
          <button type="button" class="btn-close" @click="noteModal = false"></button>
        </div>
        <div class="modal-body">
          <label class="form-label small">Napomena / formula</label>
          <textarea v-model="noteText" class="form-control" rows="3" placeholder="npr. 120+30=150 ili tekst napomene"></textarea>
          <div v-if="noteError" class="alert alert-danger py-2 small mt-2 mb-0">{{ noteError }}</div>
          <p class="small text-muted mt-2 mb-0">Ako ima znak =, jedinična cena je broj posle poslednjeg =.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" @click="openDigitronFromNote">
            <i class="bi bi-calculator"></i> Digitron
          </button>
          <button type="button" class="btn btn-outline-secondary" @click="noteModal = false">Otkaži</button>
          <button type="button" class="btn btn-dark" :disabled="noteSaving" @click="confirmNote">
            {{ noteSaving ? 'Čuvam…' : 'Sačuvaj' }}
          </button>
        </div>
      </div>
    </div>
  </div>

  <div v-if="manualModal" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.45);">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Dodaj ponudu za ručnu kalkulaciju</h5>
          <button type="button" class="btn-close" @click="manualModal = false"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted">Jediničnu cenu upiši olovkom ili digitronom. Broj posle = postaje JC.</p>
          <div class="mb-3">
            <label class="form-label">Oznaka / kooperant</label>
            <input v-model="manualForm.label" type="text" class="form-control" maxlength="255" placeholder="npr. Gradnja d.o.o.">
          </div>
          <div class="mb-0">
            <label class="form-label">Tip angažovanja</label>
            <select v-model="manualForm.tip_angazovanja" class="form-select">
              <option v-for="opt in tip_options" :key="opt.key" :value="opt.key">{{ opt.label }}</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" @click="manualModal = false">Otkaži</button>
          <button type="button" class="btn btn-primary" :disabled="manualSaving || !manualForm.label.trim()" @click="saveManualBid">
            {{ manualSaving ? 'Dodajem…' : 'Dodaj ponudu' }}
          </button>
        </div>
      </div>
    </div>
  </div>

  <div v-if="digitronOpen" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.55); z-index: 1060;">
    <div class="modal-dialog modal-sm">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Digitron</h5>
          <button type="button" class="btn-close" @click="digitronOpen = false"></button>
        </div>
        <div class="modal-body">
          <input class="form-control form-control-lg text-end mb-1" readonly :value="digitronExpr" placeholder="0">
          <div v-if="digitronError" class="small text-danger mb-2">{{ digitronError }}</div>
          <div class="oc-digitron-keys">
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron('c')">C</button>
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron('bs')">⌫</button>
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron('(')">(</button>
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron(')')">)</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('7')">7</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('8')">8</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('9')">9</button>
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron('/')">÷</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('4')">4</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('5')">5</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('6')">6</button>
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron('*')">×</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('1')">1</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('2')">2</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron('3')">3</button>
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron('-')">−</button>
            <button type="button" class="btn btn-outline-dark oc-span-2" @click="pressDigitron('0')">0</button>
            <button type="button" class="btn btn-outline-dark" @click="pressDigitron(',')">,</button>
            <button type="button" class="btn btn-outline-secondary" @click="pressDigitron('+')">+</button>
            <button type="button" class="btn btn-dark oc-span-2" @click="pressDigitron('=')">=</button>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" @click="digitronOpen = false">Zatvori</button>
          <button type="button" class="btn btn-dark" :disabled="noteSaving" @click="saveDigitron">Sačuvaj izraz</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.oc-vue-grid th, .oc-vue-grid td { white-space: nowrap; font-size: 0.82rem; }
.oc-vue-grid td :deep(span) { white-space: normal; }
.oc-copy-mode td { cursor: cell; }
.oc-copy-sel { box-shadow: inset 0 0 0 2px #198754; background: #e8f6ee !important; }
.oc-stamp-mode .oc-stamp-target { cursor: cell; box-shadow: inset 0 0 0 1px rgba(33,37,41,.35); }
.oc-stamp-sel { box-shadow: inset 0 0 0 2px #212529 !important; background: #eceff1 !important; }
.oc-picked { outline: 2px solid #0d6efd; outline-offset: -2px; background: #dbeafe !important; }
.oc-unit-price { background: rgba(13, 110, 253, 0.04); }
.oc-naknadni { background: #fff8e6; }
.oc-digitron-keys { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.35rem; }
.oc-digitron-keys button { font-size: 1.05rem; padding: 0.55rem 0; }
.oc-digitron-keys .oc-span-2 { grid-column: span 2; }
.oc-btn-rucna { background: #0f5132; border-color: #0f5132; color: #fff; }
.oc-btn-rucna:hover, .oc-btn-rucna:focus { background: #0c4128; border-color: #0c4128; color: #fff; }
</style>

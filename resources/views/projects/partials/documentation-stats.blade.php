{{-- Izveštaj: rekurzivno stanje na Google Drive-u za projekat + brojači povezanih tabela u bazi --}}
<button type="button" class="btn btn-sm btn-outline-secondary ms-2 mb-2" data-bs-toggle="modal"
    data-bs-target="#documentationStatsModal" id="documentationStatsOpenBtn">
    <small>Izveštaj Drive / baza</small>
</button>

<div class="modal fade" id="documentationStatsModal" tabindex="-1" aria-labelledby="documentationStatsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="documentationStatsModalLabel">Analiza dokumentacije (Drive + baza)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2">
                    Drive: rekurzivni broj fajlova i foldera od korena projekta na Google Drive-u.
                    Baza: zapisi vezani za projekat (folderi projekta, fajlovi u <code>files</code>, alarmi, matrica, dinamika, itd.).
                    Na velikim projektima učitavanje može potrajati.
                </p>
                <pre id="documentationStatsBody" class="bg-light border rounded p-3 small mb-0" style="max-height: 60vh; overflow: auto;">Kliknite ponovo na dugme ili otvorite izveštaj…</pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-primary" id="documentationStatsDownloadBtn" disabled>Preuzmi JSON</button>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const baseUrl = @json(route('projects.documentation-stats', $project));
    const bodyEl = document.getElementById('documentationStatsBody');
    const dlBtn = document.getElementById('documentationStatsDownloadBtn');
    const modalEl = document.getElementById('documentationStatsModal');
    if (!bodyEl || !modalEl) return;

    let lastPayload = null;
    let deep = false;

    function renderPayload(data) {
        const d = data.drive || {};
        const db = data.database || {};
        const lines = [];
        lines.push('=== PROJEKAT ===');
        lines.push('ID: ' + (data.project && data.project.id));
        lines.push('Naziv: ' + (data.project && data.project.name));
        lines.push('Google folder ID: ' + (data.project && data.project.google_folder_id));
        lines.push('');
        lines.push('=== GOOGLE DRIVE (od korena projekta) ===');
        if (!d.ok) {
            lines.push('Greška / nedostaje konfiguracija: ' + (d.error || 'nepoznato'));
        } else {
            if (d.warning) {
                lines.push('Napomena: ' + d.warning);
            }
            if (d.root_mode) {
                lines.push('Root mode: ' + d.root_mode);
            }
            const isDeep = !!d.deep;
            const trunc = !!d.truncated;
            lines.push('Režim: ' + (isDeep ? 'deep (rekurzivno)' : 'shallow (samo prvi nivo)') + (trunc ? ' · TRUNCATED' : ''));
            if (typeof d.nodes_scanned === 'number') {
                lines.push('Nodes scanned: ' + d.nodes_scanned);
            }
            if (typeof d.roots_count === 'number') {
                lines.push('Root folders detected: ' + d.roots_count);
            }
            if (Array.isArray(d.roots_sample) && d.roots_sample.length) {
                lines.push('Root sample: ' + d.roots_sample.slice(0, 10).join(' | '));
            }
            lines.push('Ukupno fajlova: ' + d.files_total + (isDeep ? ' (rekurzivno)' : ' (direktno)'));
            lines.push('Ukupno podfoldera: ' + d.folders_total + (isDeep ? ' (rekurzivno)' : ' (direktno)'));
            lines.push('');
            lines.push('--- Po glavnom folderu (prvi nivo) ---');
            const top = d.top_level || {};
            const keys = Object.keys(top).sort();
            if (!keys.length) {
                lines.push('(nema podfoldera na prvom nivou ili struktura je prazna)');
            }
            keys.forEach(function (k) {
                const v = top[k] || {};
                if (isDeep) {
                    lines.push(k + ': fajlova u stablu=' + (v.files_in_tree ?? 0) + ', podfoldera u stablu=' + (v.folders_in_tree ?? 0));
                } else {
                    lines.push(k + ': fajlova direktno=' + (v.files_direct ?? 0) + ', podfoldera direktno=' + (v.folders_direct ?? 0));
                    const ch = Array.isArray(v.children) ? v.children : [];
                    if (ch.length) {
                        ch.forEach(function (c) {
                            lines.push('  - ' + (c.name || c.path) + ': fajlova=' + (c.files_direct ?? 0) + ', podfoldera=' + (c.folders_direct ?? 0));
                        });
                    }
                    const emptyCh = Array.isArray(v.empty_children) ? v.empty_children : [];
                    if (emptyCh.length) {
                        lines.push('  (Prazni podfolderi na prvom nivou: ' + emptyCh.length + ')');
                    }
                    const ne = Array.isArray(v.non_empty_folders) ? v.non_empty_folders : [];
                    if (ne.length) {
                        const lt = !!v.non_empty_truncated;
                        lines.push('  --- Folderi (rekurzivno, samo oni koji imaju fajlove ili podfoldere)' + (lt ? ' · TRUNCATED' : '') + ' ---');
                        const sumFiles = (v.files_direct_sum_scanned ?? null);
                        if (typeof sumFiles === 'number') {
                            lines.push('  Ukupno fajlova (zbir direktnih fajlova u skeniranim folderima): ' + sumFiles);
                        }
                        ne.forEach(function (f) {
                            const indent = '  ' + '  '.repeat(Math.max(0, (f.depth || 0)));
                            lines.push(indent + '- ' + (f.path || f.name) + ': fajlova=' + (f.files_direct ?? 0) + ', podfoldera=' + (f.folders_direct ?? 0));
                        });
                    }
                    const em = Array.isArray(v.empty_folders) ? v.empty_folders : [];
                    if (em.length) {
                        const et = !!v.empty_truncated;
                        lines.push('  --- Prazni folderi (rekurzivno, 0 fajlova i 0 podfoldera)' + (et ? ' · TRUNCATED' : '') + ' ---');
                        em.forEach(function (f) {
                            const indent = '  ' + '  '.repeat(Math.max(0, (f.depth || 0)));
                            lines.push(indent + '- ' + (f.path || f.name));
                        });
                    }
                }
            });
        }
        lines.push('');
        lines.push('=== BAZA (povezano sa projektom) ===');
        Object.keys(db).forEach(function (k) {
            const v = db[k];
            lines.push(k + ': ' + (v === null ? 'n/a' : v));
        });
        if (d.ok && typeof db.files_linked_to_project_folders === 'number') {
            lines.push('');
            lines.push('--- Napomena ---');
            lines.push('Fajlova na Drive-u (celo stablo): ' + d.files_total);
            lines.push('Redova u bazi (files vezani za project_folders): ' + db.files_linked_to_project_folders);
            lines.push('Razlika je normalna ako fajlovi nisu registrovani u tabeli files.');
        }
        lines.push('');
        lines.push('Generisano: ' + (data.generated_at || ''));
        return lines.join('\n');
    }

    modalEl.addEventListener('show.bs.modal', function () {
        bodyEl.textContent = 'Učitavam…';
        if (dlBtn) dlBtn.disabled = true;
        const url = baseUrl + (baseUrl.includes('?') ? '&' : '?') + 'deep=' + (deep ? '1' : '0');
        fetch(url, {
            method: 'GET',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (r) {
                return r.text().then(function (txt) {
                    let data = null;
                    try {
                        data = txt ? JSON.parse(txt) : null;
                    } catch (e) {
                        data = null;
                    }
                    if (!r.ok) {
                        const msg = (data && (data.error || data.message))
                            ? (data.error || data.message)
                            : ('HTTP ' + r.status + ' (non-JSON response)');
                        const rid = data && data.rid ? (' (rid=' + data.rid + ')') : '';
                        const hint = (!data && txt) ? ('\\nResponse preview: ' + txt.slice(0, 180)) : '';
                        throw new Error(msg + rid + hint);
                    }
                    if (!data) {
                        const hint = txt ? ('\\nResponse preview: ' + txt.slice(0, 180)) : '';
                        throw new Error('Server returned non-JSON response.' + hint);
                    }
                    return data;
                });
            })
            .then(function (data) {
                lastPayload = data;
                bodyEl.textContent = renderPayload(data);
                if (dlBtn) dlBtn.disabled = false;
            })
            .catch(function (e) {
                bodyEl.textContent = 'Greška pri učitavanju izveštaja: ' + (e && e.message ? e.message : e);
                lastPayload = null;
                if (dlBtn) dlBtn.disabled = true;
            });
    });

    if (dlBtn) {
        dlBtn.addEventListener('click', function () {
            if (!lastPayload) return;
            const blob = new Blob([JSON.stringify(lastPayload, null, 2)], { type: 'application/json' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'documentation-stats-projekt-' + (lastPayload.project && lastPayload.project.id) + '.json';
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
        });
    }

    // Toggle deep mode by Shift-clicking the open button (keeps UI minimal).
    const openBtn = document.getElementById('documentationStatsOpenBtn');
    if (openBtn) {
        openBtn.addEventListener('click', function (e) {
            if (e && e.shiftKey) deep = !deep;
        });
        openBtn.title = 'Shift+klik: deep režim (sporije, rekurzivno)';
    }
})();
</script>
@endpush

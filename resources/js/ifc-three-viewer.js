import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { IFCLoader } from 'web-ifc-three/IFCLoader.js';
import { MeshBVH } from 'three-mesh-bvh';
import {
  IFCWINDOW,
  IFCWALL,
  IFCWALLSTANDARDCASE,
  IFCSLAB,
  IFCBEAM,
  IFCCOLUMN,
  IFCPIPESEGMENT,
  IFCDUCTSEGMENT,
  IFCCABLECARRIERSEGMENT,
  IFCFLOWFITTING,
  IFCFLOWSEGMENT
} from 'web-ifc';

function fitCameraToObject(camera, controls, object, offset = 1.25) {
  const box = new THREE.Box3().setFromObject(object);
  if (box.isEmpty()) return;
  const size = box.getSize(new THREE.Vector3());
  const center = box.getCenter(new THREE.Vector3());

  const maxDim = Math.max(size.x, size.y, size.z);
  const fov = (camera.fov * Math.PI) / 180;
  let cameraZ = Math.abs((maxDim / 2) / Math.tan(fov / 2));
  cameraZ *= offset;

  camera.position.set(center.x, center.y + maxDim * 0.25, center.z + cameraZ);
  // Be defensive for very large federated models: keep near plane small to avoid clipping everything.
  camera.near = Math.max(0.01, maxDim / 100000);
  camera.far = Math.max(5000, cameraZ * 20, maxDim * 50);
  camera.updateProjectionMatrix();

  controls.target.copy(center);
  controls.update();
}

function fitCameraToBox(camera, controls, box, offset = 1.35) {
  if (!box || box.isEmpty()) return;
  const size = box.getSize(new THREE.Vector3());
  const center = box.getCenter(new THREE.Vector3());
  const maxDim = Math.max(size.x, size.y, size.z, 0.1);
  const fov = (camera.fov * Math.PI) / 180;
  let cameraZ = Math.abs((maxDim / 2) / Math.tan(fov / 2));
  cameraZ *= offset;

  camera.position.set(center.x, center.y + maxDim * 0.2, center.z + cameraZ);
  camera.near = Math.max(0.01, maxDim / 100000);
  camera.far = Math.max(5000, cameraZ * 20, maxDim * 50);
  camera.updateProjectionMatrix();
  controls.target.copy(center);
  controls.update();
}

window.initIfcThreeViewer = async function initIfcThreeViewer(ifcUrlOrUrls) {
  const container = document.getElementById('viewer-container');
  if (!container) {
    console.error('viewer-container not found');
    return;
  }

  container.innerHTML = '';

  // UI overlay
  const ui = document.createElement('div');
  ui.id = 'ifc-ui';
  ui.style.cssText = [
    'position:fixed',
    'top:12px',
    'right:12px',
    // Keep overlay above canvas but below Bootstrap modal/backdrop (defaults ~1050-1055)
    'z-index:1030',
    'width:360px',
    'max-width:calc(100vw - 24px)',
    'background:rgba(255,255,255,0.95)',
    'border:1px solid rgba(0,0,0,0.08)',
    'box-shadow:0 10px 30px rgba(0,0,0,0.12)',
    'border-radius:12px',
    'overflow:hidden',
    'font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif',
    'color:#111827'
  ].join(';');
  ui.innerHTML = `
    <style>
      #ifc-ui.ifc-collapsed { width: 56px !important; }
      #ifc-ui.ifc-collapsed .ifc-panel-body { display:none !important; }
      #ifc-ui .ifc-panel-body { max-height: 78vh; overflow: auto; }
      #ifc-ui .ifc-section { border-bottom:1px solid rgba(0,0,0,0.06); }
      #ifc-ui details.ifc-acc > summary { list-style:none; cursor:pointer; padding:10px 12px; font-weight:600; font-size:12px; display:flex; align-items:center; justify-content:space-between; }
      #ifc-ui details.ifc-acc > summary::-webkit-details-marker { display:none; }
      #ifc-ui details.ifc-acc[open] > summary { background:rgba(0,0,0,0.03); }
      #ifc-ui .ifc-acc-content { padding:10px 12px; }
      #ifc-ui .ifc-resizer { position:absolute; left:-6px; top:0; bottom:0; width:12px; cursor:ew-resize; }
      #ifc-ui.ifc-collapsed .ifc-resizer { display:none; }
      #ifc-ui .ifc-tb {
        width:40px; height:40px;
        display:inline-flex; flex-direction:column; align-items:center; justify-content:center; gap:2px;
        border:1px solid rgba(0,0,0,0.12);
        background:white;
        color:#111827;
        border-radius:12px;
        font-size:11px;
        line-height:1;
        user-select:none;
      }
      #ifc-ui .ifc-tb .ifc-ico { font-size:16px; line-height:1; }
      #ifc-ui .ifc-tb[aria-pressed="true"] { background:#111827; color:white; }
      #ifc-ui .ifc-tb.ifc-tool-active {
        box-shadow:0 0 0 3px rgba(17,24,39,0.12), 0 8px 20px rgba(17,24,39,0.18);
        transform:translateX(2px);
      }
      #ifc-ui .ifc-tb:focus { outline:2px solid rgba(59,130,246,0.45); outline-offset:2px; }
      #ifc-ui .ifc-tool-panel { display:none; }
      #ifc-ui .ifc-tool-panel.active { display:block; }
      #ifc-ui .ifc-card {
        background:#f9fafb;
        border:1px solid rgba(0,0,0,0.06);
        border-radius:10px;
        padding:8px;
      }

      /* Vertical floating toolbar (SketchUp-style) */
      #ifc-floatbar {
        position:fixed;
        top:120px;
        left:12px;
        z-index:1031;
        display:flex;
        flex-direction:column;
        gap:8px;
        padding:10px;
        background:rgba(255,255,255,0.92);
        border:1px solid rgba(0,0,0,0.08);
        box-shadow:0 10px 30px rgba(0,0,0,0.12);
        border-radius:14px;
        backdrop-filter: blur(6px);
      }
      #ifc-floatbar .ifc-tb { width:44px; height:44px; border-radius:14px; }
    </style>
    <div id="ifc-floatbar" aria-label="IFC toolbar">
      <button type="button" id="ifcPickToggle" class="ifc-tb" title="Pick" aria-pressed="false">
        <span class="ifc-ico">⌖</span><span>Pick</span>
      </button>
      <button type="button" id="ifcMeasureToggle" class="ifc-tb" title="Merenje" aria-pressed="false">
        <span class="ifc-ico">📏</span><span>Meas</span>
      </button>
      <button type="button" id="ifcPanToggle" class="ifc-tb" title="Pan (Shift+drag)" aria-pressed="false">
        <span class="ifc-ico">✋</span><span>Pan</span>
      </button>
      <button type="button" id="ifcSectionToggle" class="ifc-tb" title="Section" aria-pressed="false">
        <span class="ifc-ico">⧉</span><span>Sec</span>
      </button>
      <button type="button" id="ifcClashToggle" class="ifc-tb" title="Clash" aria-pressed="false">
        <span class="ifc-ico">⚡</span><span>Clash</span>
      </button>
      <button type="button" id="ifcCollapseToggle" class="ifc-tb" title="Sklopi/raširi panel" aria-pressed="false">
        <span class="ifc-ico">≡</span><span>UI</span>
      </button>
    </div>
    <div class="ifc-resizer" id="ifcResizer" title="Promeni širinu"></div>
    <div style="padding:10px 12px; display:flex; justify-content:space-between; align-items:center; gap:8px; border-bottom:1px solid rgba(0,0,0,0.06);">
      <div style="font-weight:600;">IFC</div>
      <div style="font-size:12px; color:#6b7280;">Toolbar levo</div>
    </div>
    <div class="ifc-panel-body">
      <div style="padding:10px 12px; border-bottom:1px solid rgba(0,0,0,0.06);">
        <div style="font-weight:600; font-size:12px; margin-bottom:8px;">Model</div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
          <button type="button" id="ifcFocusModel" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Fokus model</button>
          <button type="button" id="ifcResetView" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Reset model</button>
          <span style="font-size:11px; color:#6b7280;">dblclick fokus · Shift+drag pan</span>
          <span id="ifcMsg" style="font-size:12px; color:#6b7280; align-self:center;"></span>
        </div>
      </div>
      <div style="padding:10px 12px; border-bottom:1px solid rgba(0,0,0,0.06);">
        <div style="font-weight:600; font-size:12px; margin-bottom:6px;">Učitavanje modela</div>
        <div id="ifcLoadStatus" style="font-size:11px; line-height:1.35; color:#374151; max-height:140px; overflow:auto; background:#f9fafb; border:1px solid rgba(0,0,0,0.06); padding:8px; border-radius:10px;"></div>
      </div>

      <div style="padding:10px 12px; border-bottom:1px solid rgba(0,0,0,0.06);">
        <div style="font-weight:600; font-size:12px; margin-bottom:8px;">Aktivni alat</div>
        <div id="ifcActiveToolLabel" style="margin-bottom:10px; display:inline-flex; align-items:center; gap:8px; padding:6px 10px; border-radius:999px; background:#111827; color:white; font-size:12px; font-weight:600;">
          <span id="ifcActiveToolIcon">⌖</span>
          <span id="ifcActiveToolText">Pick</span>
        </div>
        <div id="ifcToolPanel_pick" class="ifc-tool-panel active">
          <div style="font-weight:600; font-size:13px; margin-bottom:6px;">Pick</div>
          <div style="font-size:12px; color:#6b7280; margin-bottom:10px;">Klikni element da vidiš dimenzije, referencu i properties.</div>
          <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px;">
            <div style="font-weight:600; font-size:12px;">Gabarit elementa (XYZ)</div>
            <span class="text-muted" style="font-size:11px;">XYZ u metrima</span>
          </div>
          <div id="ifcDims" class="ifc-card" style="font-size:12px; line-height:1.35; white-space:pre-wrap; margin-bottom:10px;">—</div>
          <div class="ifc-card" style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
            <div id="ifcRef" style="font-size:12px; line-height:1.35; white-space:pre-wrap; flex:1;">—</div>
            <button type="button" id="ifcHidePickedInline" title="Sakrij izabrani element (do reset-a)"
              style="display:none; border:1px solid rgba(220,38,38,0.35); background:white; color:#dc2626; padding:2px 8px; border-radius:10px; font-size:12px; line-height:1;">
              ✕
            </button>
          </div>
          <div style="margin-top:10px; font-weight:600; font-size:12px;">Properties</div>
          <pre id="ifcProps" style="margin:6px 0 0; font-size:11px; line-height:1.35; background:#0b1020; color:#e5e7eb; padding:10px; border-radius:10px; overflow:auto; max-height:42vh;">—</pre>
        </div>

        <div id="ifcToolPanel_measure" class="ifc-tool-panel">
          <div style="font-weight:600; font-size:13px; margin-bottom:6px;">Measure</div>
          <div style="font-size:12px; color:#6b7280; margin-bottom:10px;">Klikni dve tačke na modelu za merenje rastojanja.</div>
          <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px;">
            <div style="display:flex; align-items:center; gap:8px;">
              <div style="font-weight:600; font-size:12px;">Osa merenja</div>
              <select id="ifcMeasureAxis" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:4px 8px; border-radius:10px; font-size:11px;">
                <option value="3d">3D</option>
                <option value="x">X</option>
                <option value="y">Y</option>
                <option value="z">Z</option>
              </select>
            </div>
            <button type="button" id="ifcMeasureClear" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:4px 8px; border-radius:10px; font-size:11px;">Očisti</button>
          </div>
          <div id="ifcMeasure" class="ifc-card" style="font-size:12px; line-height:1.35; white-space:pre-wrap;">—</div>
        </div>

        <div id="ifcToolPanel_pan" class="ifc-tool-panel">
          <div style="font-weight:600; font-size:13px; margin-bottom:6px;">Pan</div>
          <div class="ifc-card" style="font-size:12px; line-height:1.5;">
            Pan prebacuje levi klik miša na pomeranje pogleda.<br>
            Kada je isključen, levi klik se vraća na orbit/rotate.<br><br>
            Savet: možeš i bez alata da koristiš <b>Shift + drag</b>.
          </div>
        </div>

        <div id="ifcToolPanel_section" class="ifc-tool-panel">
          <div style="font-weight:600; font-size:13px; margin-bottom:6px;">Section</div>
          <div style="font-size:12px; color:#6b7280; margin-bottom:10px;">Section seče model kroz poslednju pick tačku. Box ograničava prikaz na region.</div>
          <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <button type="button" id="ifcSectionBoxToggle" style="border:1px solid rgba(0,0,0,0.12); background:white; color:#111827; padding:6px 10px; border-radius:10px; font-size:12px;">Box: OFF</button>
            <button type="button" id="ifcSectionBoxReset" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Reset box</button>
            <div style="font-size:11px; color:#6b7280;">Granice kutije (m)</div>
          </div>
          <div id="ifcSectionBoxControls" style="margin-top:8px; display:none; gap:8px; flex-wrap:wrap;">
            <div style="display:grid; grid-template-columns:56px 1fr 62px; gap:6px; align-items:center; width:100%;">
              <div style="font-size:11px;">Xmin</div><input id="sb_xmin" type="range" step="0.01"><input id="sb_xmin_n" type="number" step="0.01" style="width:62px;">
              <div style="font-size:11px;">Xmax</div><input id="sb_xmax" type="range" step="0.01"><input id="sb_xmax_n" type="number" step="0.01" style="width:62px;">
              <div style="font-size:11px;">Ymin</div><input id="sb_ymin" type="range" step="0.01"><input id="sb_ymin_n" type="number" step="0.01" style="width:62px;">
              <div style="font-size:11px;">Ymax</div><input id="sb_ymax" type="range" step="0.01"><input id="sb_ymax_n" type="number" step="0.01" style="width:62px;">
              <div style="font-size:11px;">Zmin</div><input id="sb_zmin" type="range" step="0.01"><input id="sb_zmin_n" type="number" step="0.01" style="width:62px;">
              <div style="font-size:11px;">Zmax</div><input id="sb_zmax" type="range" step="0.01"><input id="sb_zmax_n" type="number" step="0.01" style="width:62px;">
            </div>
          </div>
        </div>

        <div id="ifcToolPanel_clash" class="ifc-tool-panel">
          <div style="font-weight:600; font-size:13px; margin-bottom:6px;">Clash</div>
          <div style="font-size:12px; color:#6b7280; margin-bottom:10px;">Uporedi dva modela i pregledaj grupisane sudare.</div>
          <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:8px;">
            <button type="button" id="ifcClashRun" style="border:1px solid rgba(0,0,0,0.12); background:#111827; color:white; padding:6px 10px; border-radius:10px; font-size:12px; display:none;">Run</button>
            <button type="button" id="ifcClashClear" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px; display:none;">Clear</button>
            <button type="button" id="ifcClashExport" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px; display:none;">Export</button>
            <button type="button" id="ifcClashIsolateOthers" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px; display:none;">Sakrij ostalo: OFF</button>
          </div>
          <div id="ifcClashStats" class="ifc-card" style="font-size:11px; line-height:1.45; color:#374151; margin-bottom:10px; display:none;"></div>
          <div id="ifcClashDetails" class="ifc-card" style="font-size:12px; line-height:1.4; color:#111827; margin-bottom:10px; display:none;"></div>
          <div id="ifcClashControls" style="display:none; gap:8px; flex-wrap:wrap;">
            <div style="display:flex; gap:8px; width:100%;">
              <select id="ifcClashModelA" style="flex:1; border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;"></select>
              <select id="ifcClashModelB" style="flex:1; border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;"></select>
            </div>
            <div style="display:flex; gap:8px; width:100%; align-items:center;">
              <select id="ifcClashMode" style="width:120px; border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">
                <option value="hard">Hard</option>
                <option value="soft">Soft</option>
              </select>
              <label style="display:flex; align-items:center; gap:6px; font-size:12px; color:#374151; user-select:none;">
                <input type="checkbox" id="ifcClashPrecise">
                Precizno (v2)
              </label>
              <label style="display:flex; align-items:center; gap:6px; font-size:12px; color:#374151; user-select:none;">
                <input type="checkbox" id="ifcClashIncludeFittings">
                Spojnice cevi
              </label>
              <div style="display:flex; align-items:center; gap:6px; flex:1;">
                <span style="font-size:11px; color:#6b7280; min-width:72px;">Soft mm</span>
                <input id="ifcClashSoftMm" type="number" value="50" min="1" step="1" style="width:110px; border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">
              </div>
            </div>
            <div style="display:flex; gap:8px; width:100%; align-items:center;">
              <div style="display:flex; align-items:center; gap:6px; flex:1;">
                <span style="font-size:11px; color:#6b7280; min-width:72px;">Group mm</span>
                <input id="ifcClashGroupTolMm" type="number" value="300" min="1" step="10" style="width:110px; border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">
              </div>
            </div>
            <div style="font-size:11px; color:#6b7280; width:100%;">AABB pregled (može false-positive).</div>
            <div id="ifcClashList" style="width:100%; max-height:220px; overflow:auto; border:1px solid rgba(0,0,0,0.06); border-radius:10px; background:#fff;"></div>
          </div>
        </div>
      </div>

      <details class="ifc-acc ifc-section">
        <summary>Pomoćni alati i prikaz <span style="color:#6b7280; font-weight:400;">›</span></summary>
        <div class="ifc-acc-content">
          <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
            <div id="tool_gap"></div>
            <div id="tool_snap"></div>
            <div id="tool_windows"></div>
          </div>
          <div style="font-weight:600; font-size:12px; margin-bottom:8px;">Modeli</div>
          <div id="ifcModelDebugList" style="display:flex; flex-direction:column; gap:8px; margin-bottom:12px;"></div>
          <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <select id="ifcStoreySelect" style="flex:1; min-width:180px; border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">
              <option value="">— učitavam etaže… —</option>
            </select>
            <button type="button" id="ifcStoreyIsolate" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Prikaži</button>
            <button type="button" id="ifcStoreyReset" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Sve</button>
          </div>
          <div id="ifcModelWorstOffset" style="margin-top:10px; font-size:11px; color:#991b1b;"></div>
        </div>
      </details>

      <div style="padding:10px 12px; display:flex; gap:8px; flex-wrap:wrap; border-top:1px solid rgba(0,0,0,0.06);">
        <button type="button" id="ifcCopyRef" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Kopiraj ref</button>
        <button type="button" id="ifcCopyDims" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Kopiraj XYZ</button>
        <button type="button" id="ifcCopyMeasure" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:6px 10px; border-radius:10px; font-size:12px;">Kopiraj merenje</button>
      </div>
    </div>
  `;
  document.body.appendChild(ui);

  function shortUrl(u) {
    try { return String(u).split('?')[0].split('/').slice(-1)[0] || String(u); } catch (e) { return String(u); }
  }

  function getModelMetaByUrl(url) {
    const meta = Array.isArray(window.ifcModelMeta) ? window.ifcModelMeta : [];
    return meta.find((item) => item && item.url === url) || null;
  }

  function getModelDisplayName(url, idx = null) {
    const byUrl = getModelMetaByUrl(url);
    const savedName = byUrl?.original_name || byUrl?.name || '';
    if (savedName) return idx === null ? savedName : `${idx + 1}: ${savedName}`;
    const fallback = url ? shortUrl(url) : `Model ${idx === null ? '' : idx + 1}`.trim();
    return idx === null ? fallback : `${idx + 1}: ${fallback}`;
  }

  function setLoadRow(url, state, extra) {
    const wrap = document.getElementById('ifcLoadStatus');
    if (!wrap) return;
    wrap._rows = wrap._rows || new Map();
    const key = String(url);
    let row = wrap._rows.get(key);
    if (!row) {
      row = document.createElement('div');
      row.style.cssText = 'display:flex; gap:8px; align-items:flex-start; padding:4px 0; border-bottom:1px dashed rgba(0,0,0,0.06);';
      const left = document.createElement('div');
      left.style.cssText = 'min-width:70px; font-weight:600;';
      const right = document.createElement('div');
      right.style.cssText = 'white-space:pre-wrap; word-break:break-word; flex:1;';
      row._left = left;
      row._right = right;
      row.appendChild(left);
      row.appendChild(right);
      wrap.appendChild(row);
      wrap._rows.set(key, row);
    }
    const label =
      state === 'ok' ? 'OK' :
      state === 'err' ? 'ERROR' :
      state === 'skip' ? 'SKIP' :
      'LOAD';
    row._left.textContent = label;
    row._left.style.color =
      state === 'ok' ? '#065f46' :
      state === 'err' ? '#b91c1c' :
      state === 'skip' ? '#6b7280' :
      '#374151';
    row._right.textContent = `${getModelDisplayName(url)}\n${String(url)}${extra ? `\n${extra}` : ''}`;
  }

  // Move tool buttons into their own accordions (harmonike)
  (function relocateToolButtons() {
    const move = (id, targetId) => {
      const el = document.getElementById(id);
      const tgt = document.getElementById(targetId);
      if (!el || !tgt) return;
      // Standardize button styling a bit (keep existing)
      el.style.display = 'inline-block';
      tgt.appendChild(el);
    };

    // Create small rows for nicer spacing
    const ensureRow = (targetId) => {
      const tgt = document.getElementById(targetId);
      if (!tgt) return null;
      if (tgt.dataset.rowReady) return tgt;
      const row = document.createElement('div');
      row.style.cssText = 'display:flex; gap:8px; flex-wrap:wrap; align-items:center;';
      tgt.appendChild(row);
      tgt.dataset.rowReady = '1';
      tgt._row = row;
      return tgt;
    };

    const rowPick = ensureRow('tool_pick');
    const rowMeasure = ensureRow('tool_measure');
    const rowGap = ensureRow('tool_gap');
    const rowSnap = ensureRow('tool_snap');
    const rowPan = ensureRow('tool_pan');
    const rowSection = ensureRow('tool_section');
    const rowWindows = ensureRow('tool_windows');

    // helper to append into the created row
    const moveIntoRow = (id, tgt) => {
      const el = document.getElementById(id);
      if (!el || !tgt?._row) return;
      el.style.display = 'inline-block';
      tgt._row.appendChild(el);
    };

    moveIntoRow('ifcGapToggle', rowGap);
    moveIntoRow('ifcSnapToggle', rowSnap);
    moveIntoRow('ifcWindowsToggle', rowWindows);

    // Optional helper text
    const addHint = (tgt, text) => {
      if (!tgt) return;
      const hint = document.createElement('div');
      hint.textContent = text;
      hint.style.cssText = 'font-size:11px; color:#6b7280; margin-top:6px;';
      tgt.appendChild(hint);
    };
    addHint(rowPick, 'Pick ON → klikni element');
    addHint(rowMeasure, 'Klikni tačku A pa B');
    addHint(rowGap, 'Hover prikazuje distance do prvog hit-a');
    addHint(rowSnap, 'Vertex snap (koristi se u GAP/merenju)');
    addHint(rowSection, 'Seče ravan kroz pick tačku');
    addHint(rowWindows, 'Isticanje IFCWINDOW elemenata');

    // After moving out, header should only keep collapse button.
    // (If any tool button remained in header, it will just stay there.)
  })();

  // Element details modal (Bootstrap 5 if available)
  const modalHost = document.createElement('div');
  modalHost.id = 'ifcElementModalHost';
  modalHost.innerHTML = `
    <style>
      /* Ensure modal is above our viewer overlay */
      #ifcElementModal { z-index: 20050; }
      .modal-backdrop { z-index: 20040; }
    </style>
    <div class="modal fade" id="ifcElementModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <div>
              <h5 class="modal-title mb-0">Detalji elementa</h5>
              <div id="ifcElementModalSub" class="small text-muted"></div>
            </div>
            <div class="d-flex align-items-center gap-2">
              <button type="button" id="ifcHidePicked" class="btn btn-sm btn-outline-danger" title="Sakrij element (do reset-a)">
                ✕
              </button>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
          </div>
          <div class="modal-body">
            <div id="ifcElementModalBody"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button>
          </div>
        </div>
      </div>
    </div>
  `;
  document.body.appendChild(modalHost);

  function showElementModal({ title, sub, sections }) {
    const modalEl = document.getElementById('ifcElementModal');
    const bodyEl = document.getElementById('ifcElementModalBody');
    const subEl = document.getElementById('ifcElementModalSub');
    if (!modalEl || !bodyEl) return;

    modalEl.querySelector('.modal-title').textContent = title || 'Detalji elementa';
    if (subEl) subEl.textContent = sub || '';

    const renderKV = (obj) => {
      const entries = Object.entries(obj || {}).filter(([, v]) => v !== null && v !== undefined && v !== '');
      if (entries.length === 0) return `<div class="text-muted small">Nema podataka.</div>`;
      return `
        <div class="table-responsive">
          <table class="table table-sm table-striped align-middle mb-0">
            <tbody>
              ${entries.map(([k, v]) => `<tr><th style="width:45%;">${escapeHtml(k)}</th><td>${escapeHtml(String(v))}</td></tr>`).join('')}
            </tbody>
          </table>
        </div>
      `;
    };

    bodyEl.innerHTML = (sections || []).map((s) => `
      <div class="mb-3">
        <div class="fw-semibold mb-1">${escapeHtml(s.title)}</div>
        ${renderKV(s.data)}
      </div>
    `).join('');

    try {
      const bs = window.bootstrap;
      if (bs?.Modal) {
        bs.Modal.getOrCreateInstance(modalEl).show();
      } else {
        // Fallback: if Bootstrap JS isn't available, just show the block inside the side panel
        setMsg('Modal nije dostupan (bootstrap)');
      }
    } catch (e) {}
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function unwrapIfcValue(v) {
    if (v == null) return null;
    if (typeof v === 'object' && 'value' in v) return v.value;
    return v;
  }

  function psetName(pset) {
    return pset?.Name?.value ?? pset?.Name ?? null;
  }

  function psetPropsToMap(pset) {
    const out = {};
    const props = pset?.HasProperties ?? [];
    for (const p of props) {
      const key = p?.Name?.value ?? p?.Name;
      if (!key) continue;
      out[key] = unwrapIfcValue(p?.NominalValue);
    }
    return out;
  }

  function pickPset(psets, name) {
    return (psets ?? []).find((p) => psetName(p) === name) ?? null;
  }

  function buildReadableSectionsFromPsets(psets) {
    const dimensions = psetPropsToMap(pickPset(psets, 'Dimensions'));
    const materials = psetPropsToMap(pickPset(psets, 'Materials and Finishes'));
    const constraints = psetPropsToMap(pickPset(psets, 'Constraints'));
    const other = psetPropsToMap(pickPset(psets, 'Other'));

    return [
      {
        title: 'Dimensions',
        data: {
          'Area': dimensions['Area'],
          'Perimeter': dimensions['Perimeter'],
          'Thickness': dimensions['Thickness'],
          'Volume': dimensions['Volume'],
          'Elevation at Bottom': dimensions['Elevation at Bottom'],
          'Elevation at Top': dimensions['Elevation at Top'],
        }
      },
      {
        title: 'Materials',
        data: {
          'Structural Material': materials['Structural Material'],
        }
      },
      {
        title: 'Level',
        data: {
          'Level': constraints['Level'],
          'Height Offset From Level': constraints['Height Offset From Level'],
        }
      },
      {
        title: 'Revit export set (Other)',
        data: {
          'Category': other['Category'],
          'Family': other['Family'],
          'Family and Type': other['Family and Type'],
          'Type': other['Type'],
          'Type Id': other['Type Id'],
        }
      },
    ];
  }

  // Hide selected element support (until page reload/reset)
  const hideState = new WeakMap(); // model -> { allIds: number[]|null, hidden: Set<number>, customID: string }
  const visibleCustomId = 'visible_main';

  function getHideStateForModel(m) {
    let st = hideState.get(m);
    if (!st) {
      st = { allIds: null, hidden: new Set(), customID: visibleCustomId };
      hideState.set(m, st);
    }
    return st;
  }

  function traverseAllNodes(node, out) {
    if (!node || typeof node !== 'object') return;
    const expressID = node.expressID ?? node.expressId ?? node.id ?? null;
    if (typeof expressID === 'number' && Number.isFinite(expressID)) out.push(expressID);
    const children = node.children || node.Children || [];
    if (Array.isArray(children)) children.forEach((c) => traverseAllNodes(c, out));
  }

  async function ensureAllIds(ifcModel) {
    const st = getHideStateForModel(ifcModel);
    if (Array.isArray(st.allIds) && st.allIds.length) return st.allIds;
    try {
      const spatial = await ifcModel.getSpatialStructure();
      const ids = [];
      traverseAllNodes(spatial, ids);
      // Remove duplicates + remove the spatial container IDs that aren't renderable (best-effort)
      st.allIds = Array.from(new Set(ids)).filter((id) => typeof id === 'number' && id > 0);
      return st.allIds;
    } catch (e) {
      // Fallback: can't compute; return null
      st.allIds = [];
      return st.allIds;
    }
  }

  async function rebuildVisibleSubset(ifcModel) {
    const st = getHideStateForModel(ifcModel);
    const allIds = await ensureAllIds(ifcModel);
    if (!allIds || allIds.length === 0) return;
    const visibleIds = allIds.filter((id) => !st.hidden.has(id));
    // When we use a visible subset, hide the original model mesh.
    ifcModel.visible = false;
    try {
      ifcModel.createSubset({
        scene,
        ids: visibleIds,
        removePrevious: true,
        customID: st.customID,
      });
    } catch (e) {}
  }

  async function hidePickedElement() {
    const ifcModel = lastPick?.ifcModel || ifcModels[0] || null;
    const expressId = lastPick?.expressId ?? null;
    if (!ifcModel || typeof expressId !== 'number' || !Number.isFinite(expressId)) return;
    const st = getHideStateForModel(ifcModel);
    st.hidden.add(expressId);
    await rebuildVisibleSubset(ifcModel);
    setMsg(`Sakriveno: #${expressId}`);
    setTimeout(() => setMsg(''), 900);
  }

  const scene = new THREE.Scene();
  scene.background = new THREE.Color(0xf6f7f9);

  const width = container.clientWidth || window.innerWidth;
  const height = container.clientHeight || window.innerHeight;

  const camera = new THREE.PerspectiveCamera(60, width / height, 0.1, 5000);
  camera.position.set(8, 8, 8);

  const renderer = new THREE.WebGLRenderer({ antialias: true });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.setSize(width, height);
  // Color management differs across three versions; keep defaults for compatibility.
  renderer.localClippingEnabled = true;
  container.appendChild(renderer.domElement);

  const controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.05;
  controls.rotateSpeed = 0.6;
  controls.zoomSpeed = 1.15;
  controls.panSpeed = 0.85;
  controls.minDistance = 0.3;
  controls.maxDistance = 5000;
  // Prevent flipping under the model too easily
  controls.maxPolarAngle = Math.PI * 0.495;
  // Default controls: left=rotate, middle=zoom, right=pan
  controls.mouseButtons = {
    LEFT: THREE.MOUSE.ROTATE,
    MIDDLE: THREE.MOUSE.DOLLY,
    RIGHT: THREE.MOUSE.PAN,
  };
  // Keep navigation intuitive: zoom towards cursor (supported in newer three versions)
  try { controls.zoomToCursor = true; } catch (e) {}

  // View presets
  const initialCameraPos = camera.position.clone();
  const initialTarget = controls.target.clone();

  // Lights
  scene.add(new THREE.HemisphereLight(0xffffff, 0x444444, 1.1));
  const dir = new THREE.DirectionalLight(0xffffff, 0.9);
  dir.position.set(10, 20, 10);
  scene.add(dir);

  // Grid & axes (optional but useful)
  const grid = new THREE.GridHelper(50, 50, 0x999999, 0xdddddd);
  grid.position.set(0, 0, 0);
  scene.add(grid);
  const axes = new THREE.AxesHelper(3);
  scene.add(axes);

  // IFC Loader
  const loader = new IFCLoader();
  try {
    loader.ifcManager.useWebWorkers(false);
  } catch (e) {}
  // web-ifc expects a directory path; it will request web-ifc.wasm under it.
  // Versioned folder = cache-bust (stari /wasm/web-ifc.wasm često izazove LinkError).
  loader.ifcManager.setWasmPath('/wasm/0.0.39/');
  // Silence noisy internal warnings from web-ifc triangulation/contours
  try {
    loader.ifcManager.ifcAPI.SetLogLevel(0);
  } catch (e) {}

  const ifcUrls = Array.isArray(ifcUrlOrUrls)
    ? ifcUrlOrUrls.filter(Boolean)
    : (ifcUrlOrUrls ? [ifcUrlOrUrls] : []);

  if (ifcUrls.length === 0) {
    console.error('IFC URL(s) not provided');
    return;
  }

  // Federated loading: multiple IFCs (ARCH/HVAC/EL/Plumbing...) into one scene group.
  // Many viewer operations (pick/measure/props) must use the model that was actually hit.
  const modelGroup = new THREE.Group();
  modelGroup.name = 'ifc_federated_group';
  scene.add(modelGroup);

  /** @type {any[]} */
  const ifcModels = [];
  const ifcModelSet = new Set();
  let isolatedModelIndex = null;

  function getModelFromObject(obj) {
    let cur = obj;
    while (cur) {
      if (ifcModelSet.has(cur)) return cur;
      cur = cur.parent;
    }
    return null;
  }

  // If model coordinates are very large (georeferenced), raycasting/measurement can become imprecise.
  // We recenter the whole federated group around origin for numerical stability and keep an offset for reporting.
  let modelOffset = new THREE.Vector3(0, 0, 0);
  let modelBox = null; // Box3 in viewer coords

  for (const url of ifcUrls) {
    try {
      setLoadRow(url, 'load', '');
      const m = await loader.loadAsync(url);
      m.userData = m.userData || {};
      m.userData.__ifcUrl = url;
      modelGroup.add(m);
      ifcModels.push(m);
      ifcModelSet.add(m);
      // Add per-model bbox center to help diagnose alignment in federated views
      try {
        const b = new THREE.Box3().setFromObject(m);
        const c = b.getCenter(new THREE.Vector3());
        const s = b.getSize(new THREE.Vector3());
        setLoadRow(url, 'ok', `center≈(${c.x.toFixed(2)}, ${c.y.toFixed(2)}, ${c.z.toFixed(2)}) · size≈(${s.x.toFixed(2)}, ${s.y.toFixed(2)}, ${s.z.toFixed(2)})`);
      } catch (e) {
        setLoadRow(url, 'ok', '');
      }
      console.log(`IFC loaded (threejs): ${url}`);
    } catch (err) {
      const msg = String(err?.message || err);
      setLoadRow(url, 'err', msg);
      console.error('Error loading IFC (threejs):', url, err);
    }
  }

  const hasAnyModel = ifcModels.length > 0;
  if (!hasAnyModel) {
    const msg = document.createElement('div');
    msg.style.cssText = 'position:fixed; left:12px; bottom:12px; z-index:9999; background:rgba(17,24,39,0.92); color:white; padding:10px 12px; border-radius:10px; font-size:12px; max-width:520px;';
    msg.textContent = 'Nijedan model nije učitan. Proveri Console/Network (IFC URL-ovi, 403/404, i da li se učitava web-ifc.wasm).';
    document.body.appendChild(msg);
    return;
  }

  // Recenter group if far from origin
  try {
    const box = new THREE.Box3().setFromObject(modelGroup);
    modelBox = box.clone();
    const center = box.getCenter(new THREE.Vector3());
    if (Number.isFinite(center.x) && (Math.abs(center.x) + Math.abs(center.y) + Math.abs(center.z) > 1000)) {
      modelOffset.copy(center);
      modelGroup.position.sub(center);
      modelBox = new THREE.Box3().setFromObject(modelGroup);
    }
    // Display whether we recentered the federated group
    try {
      const wrap = document.getElementById('ifcLoadStatus');
      if (wrap) {
        const note = document.createElement('div');
        note.style.cssText = 'margin-top:8px; padding-top:8px; border-top:1px solid rgba(0,0,0,0.06); font-size:11px; color:#6b7280;';
        note.textContent = `Federacija centar: (${center.x.toFixed(2)}, ${center.y.toFixed(2)}, ${center.z.toFixed(2)}) · recenter=${modelOffset.length() > 0 ? 'DA' : 'NE'}`;
        wrap.appendChild(note);
      }
    } catch (e) {}
    renderModelDebugList();
  } catch (e) {}

  fitCameraToObject(camera, controls, modelGroup);

  // Pick + highlight + properties
  const raycaster = new THREE.Raycaster();
  const mouse = new THREE.Vector2();
  const highlightMat = new THREE.MeshBasicMaterial({
    color: 0xffd000,
    transparent: true,
    opacity: 0.35,
    depthTest: true,
    polygonOffset: true,
    polygonOffsetFactor: -1,
    polygonOffsetUnits: -1,
  });
  const dimMat = new THREE.MeshBasicMaterial({ color: 0x000000, transparent: true, opacity: 0.0 });
  const clashMatA = new THREE.MeshBasicMaterial({ color: 0xff4d4f, transparent: true, opacity: 0.35, depthTest: true });
  const clashMatB = new THREE.MeshBasicMaterial({ color: 0x1677ff, transparent: true, opacity: 0.35, depthTest: true });
  const windowVisMat = new THREE.MeshBasicMaterial({
    color: 0x38bdf8,
    transparent: true,
    opacity: 0.35,
    depthWrite: false,
  });
  let pickEnabled = false;
  let lastPick = null; // { point, expressId, ifcType, model } point is in viewer coords (recentered)
  let highlightSubset = null;
  let pickSeq = 0;
  let windowsVisible = true;
  const windowsCustomId = 'windows_vis';
  let clashEnabled = false;
  const clashState = {
    running: false,
    markers: [],
    results: [],
    grouped: [],
    aabbCache: new WeakMap(), // model -> Map(expressId -> THREE.Box3)
    listEl: null,
  };
  const clashStats = {
    candidatesA: 0,
    candidatesB: 0,
    pairsTotal: 0,
    pairsPruned: 0,
    pairsIntersectAabb: 0,
    narrowphaseTested: 0,
    narrowphaseConfirmed: 0,
    rawResults: 0,
    groupedCount: 0,
    ms: 0,
  };

  // Measurement tool (2 points)
  let measureEnabled = false;
  let measureA = null;
  let measureB = null;
  let measureLine = null;
  let measureMarkerA = null;
  let measureMarkerB = null;
  let panEnabled = false;
  let gapEnabled = false;
  let lastHover = null; // { point: THREE.Vector3, distance: number, ts: number, expressId?: number, ifcType?: string }
  let snapEnabled = false;
  /** Max screen px for snap (fallback / secondary check) */
  const snapThresholdPx = 14;
  let snapMarker = null;
  let measureLockedExpressId = null;
  let measureLockedModel = null;
  let measureLockSubset = null;
  const measureLockMat = new THREE.MeshBasicMaterial({ color: 0x000000, transparent: true, opacity: 0.0 });
  let measureAxis = '3d'; // '3d' | 'x' | 'y' | 'z'

  function setToolbarPressed(id, on, titleOn, titleOff) {
    const btn = document.getElementById(id);
    if (!btn) return;
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    if (titleOn || titleOff) btn.title = on ? (titleOn || btn.title) : (titleOff || btn.title);
  }

  function setActiveToolPanel(name) {
    const meta = {
      pick: { icon: '⌖', text: 'Pick' },
      measure: { icon: '📏', text: 'Measure' },
      pan: { icon: '✋', text: 'Pan' },
      section: { icon: '⧉', text: 'Section' },
      clash: { icon: '⚡', text: 'Clash' },
    };

    ['pick', 'measure', 'pan', 'section', 'clash'].forEach((key) => {
      const el = document.getElementById(`ifcToolPanel_${key}`);
      if (!el) return;
      el.classList.toggle('active', key === name);

      const btnId =
        key === 'pick' ? 'ifcPickToggle' :
        key === 'measure' ? 'ifcMeasureToggle' :
        key === 'pan' ? 'ifcPanToggle' :
        key === 'section' ? 'ifcSectionToggle' :
        'ifcClashToggle';
      const btn = document.getElementById(btnId);
      if (btn) btn.classList.toggle('ifc-tool-active', key === name);
    });

    const iconEl = document.getElementById('ifcActiveToolIcon');
    const textEl = document.getElementById('ifcActiveToolText');
    if (iconEl) iconEl.textContent = meta[name]?.icon || '⌖';
    if (textEl) textEl.textContent = meta[name]?.text || 'Pick';
  }

  function setPanEnabled(on) {
    panEnabled = !!on;
    setToolbarPressed('ifcPanToggle', panEnabled, 'Pan: ON', 'Pan: OFF');
    if (panEnabled) setActiveToolPanel('pan');

    // When enabled, make left-drag pan (useful for trackpad/mouse without right button)
    controls.mouseButtons.LEFT = panEnabled ? THREE.MOUSE.PAN : THREE.MOUSE.ROTATE;
    controls.update();
  }

  function setMeasureEnabled(on) {
    measureEnabled = !!on;
    setToolbarPressed('ifcMeasureToggle', measureEnabled, 'Merenje: ON', 'Merenje: OFF');
    if (measureEnabled) setActiveToolPanel('measure');
  }

  function setGapEnabled(on) {
    gapEnabled = !!on;
    const btn = document.getElementById('ifcGapToggle');
    if (btn) btn.textContent = gapEnabled ? 'GAP: ON' : 'GAP: OFF';
    if (btn) btn.style.background = gapEnabled ? '#111827' : 'white';
    if (btn) btn.style.color = gapEnabled ? 'white' : '#111827';
    if (!gapEnabled) {
      lastHover = null;
      setMsg('');
    }
  }

  function setSnapEnabled(on) {
    snapEnabled = !!on;
    const btn = document.getElementById('ifcSnapToggle');
    if (btn) btn.textContent = snapEnabled ? 'Snap: ON' : 'Snap: OFF';
    if (btn) btn.style.background = snapEnabled ? '#111827' : 'white';
    if (btn) btn.style.color = snapEnabled ? 'white' : '#111827';
    if (!snapEnabled && snapMarker) snapMarker.visible = false;
  }

  function updateMeasureBox() {
    const el = document.getElementById('ifcMeasure');
    if (!el) return;
    if (!measureA) { el.textContent = 'Klikni tačku A'; return; }
    const A = measureA.clone().add(modelOffset);
    if (!measureB) { el.textContent = `A: ${A.x.toFixed(3)}, ${A.y.toFixed(3)}, ${A.z.toFixed(3)}\nKlikni tačku B`; return; }
    const B = measureB.clone().add(modelOffset);
    const dx = (measureB.x - measureA.x);
    const dy = (measureB.y - measureA.y);
    const dz = (measureB.z - measureA.z);
    const d3 = Math.sqrt(dx * dx + dy * dy + dz * dz);
    const dAxis =
      measureAxis === 'x' ? Math.abs(dx) :
      measureAxis === 'y' ? Math.abs(dy) :
      measureAxis === 'z' ? Math.abs(dz) :
      d3;
    const axisLabel = measureAxis === '3d' ? '3D' : measureAxis.toUpperCase();
    const dxCm = dx * 100;
    const dyCm = dy * 100;
    const dzCm = dz * 100;
    const dAxisCm = dAxis * 100;
    el.textContent =
      `A: ${A.x.toFixed(3)}, ${A.y.toFixed(3)}, ${A.z.toFixed(3)}\n` +
      `B: ${B.x.toFixed(3)}, ${B.y.toFixed(3)}, ${B.z.toFixed(3)}\n` +
      `ΔX: ${dxCm.toFixed(1)} cm\n` +
      `ΔY: ${dyCm.toFixed(1)} cm\n` +
      `ΔZ: ${dzCm.toFixed(1)} cm\n` +
      `Dužina (${axisLabel}): ${dAxisCm.toFixed(1)} cm`;
  }

  function clearMeasurement() {
    measureA = null;
    measureB = null;
    measureLockedExpressId = null;
    if (measureLockSubset && measureLockedModel) {
      try { measureLockedModel.removeSubset(measureLockMat, 'measure_lock'); } catch (e) {}
      measureLockSubset = null;
    }
    measureLockedModel = null;
    if (measureLine) { scene.remove(measureLine); measureLine.geometry?.dispose?.(); measureLine.material?.dispose?.(); measureLine = null; }
    if (measureMarkerA) { scene.remove(measureMarkerA); measureMarkerA.geometry?.dispose?.(); measureMarkerA.material?.dispose?.(); measureMarkerA = null; }
    if (measureMarkerB) { scene.remove(measureMarkerB); measureMarkerB.geometry?.dispose?.(); measureMarkerB.material?.dispose?.(); measureMarkerB = null; }
    updateMeasureBox();
  }

  function buildMeasurePolylinePoints(a, b) {
    if (!a || !b) return [];
    const A = a.clone();
    const B = b.clone();
    if (measureAxis === 'x') {
      const P = new THREE.Vector3(B.x, A.y, A.z);
      return [A, P, B];
    }
    if (measureAxis === 'y') {
      const P = new THREE.Vector3(A.x, B.y, A.z);
      return [A, P, B];
    }
    if (measureAxis === 'z') {
      const P = new THREE.Vector3(A.x, A.y, B.z);
      return [A, P, B];
    }
    return [A, B]; // 3D
  }

  function getExpressIdFromHit(hit) {
    try {
      const faceIndex = hit?.faceIndex ?? null;
      const geom = hit?.object?.geometry;
      const model = getModelFromObject(hit?.object) || ifcModels[0] || null;
      if (!model || faceIndex === null || !geom) return null;
      const id = model.getExpressId(geom, faceIndex);
      return (typeof id === 'number' && Number.isFinite(id)) ? id : null;
    } catch (e) {
      return null;
    }
  }

  function lockMeasurementToExpressId(expressId, model) {
    const ifcModel = model || ifcModels[0] || null;
    if (!ifcModel) return;
    if (typeof expressId !== 'number' || !Number.isFinite(expressId) || expressId <= 0) return;
    if (measureLockedExpressId === expressId && measureLockSubset && measureLockedModel === ifcModel) return;
    measureLockedExpressId = expressId;
    measureLockedModel = ifcModel;
    try {
      if (measureLockSubset) {
        try { measureLockedModel?.removeSubset(measureLockMat, 'measure_lock'); } catch (e) {}
        measureLockSubset = null;
      }
      measureLockSubset = ifcModel.createSubset({
        scene,
        ids: [expressId],
        removePrevious: true,
        material: measureLockMat,
        customID: 'measure_lock'
      });
    } catch (e) {
      measureLockSubset = null;
    }
  }

  // Storeys (etaže) isolate support
  const storeySelect = document.getElementById('ifcStoreySelect');
  const storeyIsolateBtn = document.getElementById('ifcStoreyIsolate');
  const storeyResetBtn = document.getElementById('ifcStoreyReset');
  const storeyCustomId = 'storey_isolate';
  const storeyMap = new Map(); // storeyExpressId -> { name, ids: number[] }

  function traverseStoreys(node, outStoreys) {
    if (!node || typeof node !== 'object') return;
    const type = node.type || node.ifcType || node.Type || '';
    const name = node.Name?.value || node.name || node.LongName?.value || node.GlobalId?.value || '';
    const expressID = node.expressID ?? node.expressId ?? node.id ?? null;
    const children = node.children || node.Children || [];

    // IFC.js returns type like "IFCBUILDINGSTOREY"
    if (String(type).toUpperCase() === 'IFCBUILDINGSTOREY' && expressID !== null) {
      outStoreys.push({ expressID: Number(expressID), name: String(name || `Storey #${expressID}`), node });
    }
    if (Array.isArray(children)) {
      children.forEach((c) => traverseStoreys(c, outStoreys));
    }
  }

  function collectExpressIdsFromNode(node, out) {
    if (!node || typeof node !== 'object') return;
    const expressID = node.expressID ?? node.expressId ?? null;
    if (typeof expressID === 'number') out.push(expressID);
    const children = node.children || node.Children || [];
    if (Array.isArray(children)) children.forEach((c) => collectExpressIdsFromNode(c, out));
  }

  async function initStoreyList() {
    if (!storeySelect || ifcModels.length === 0) return;
    if (ifcModels.length > 1) {
      storeySelect.innerHTML = '';
      storeySelect.appendChild(new Option('(etaže: dostupno samo za 1 IFC)', ''));
      if (storeyIsolateBtn) storeyIsolateBtn.disabled = true;
      if (storeyResetBtn) storeyResetBtn.disabled = true;
      return;
    }
    const ifcModel = ifcModels[0];
    try {
      const spatial = await ifcModel.getSpatialStructure();
      const storeys = [];
      traverseStoreys(spatial, storeys);

      storeyMap.clear();
      storeySelect.innerHTML = '';
      storeySelect.appendChild(new Option('— izaberi etažu —', ''));

      storeys.forEach((s) => {
        const ids = [];
        // Collect expressIDs of elements contained under this storey node
        collectExpressIdsFromNode(s.node, ids);
        // Remove the storey node id itself
        const filtered = ids.filter((id) => id !== s.expressID);
        storeyMap.set(String(s.expressID), { name: s.name, ids: Array.from(new Set(filtered)) });
        storeySelect.appendChild(new Option(s.name, String(s.expressID)));
      });

      if (storeys.length === 0) {
        storeySelect.appendChild(new Option('(nema etaža u IFC)', ''));
      }
    } catch (e) {
      storeySelect.innerHTML = '';
      storeySelect.appendChild(new Option('(greška pri učitavanju etaža)', ''));
      console.error('Storey list error:', e);
    }
  }

  function resetStoreyIsolation() {
    if (ifcModels.length === 0) return;
    const ifcModel = ifcModels[0];
    try {
      ifcModel.removeSubset(undefined, storeyCustomId);
    } catch (e) {}
    ifcModel.visible = true;
    // Also clear section planes when returning to "show all"
    setSection(false);
    setMsg('Prikaz: sve');
  }

  function isolateStorey(storeyExpressIdStr) {
    if (ifcModels.length === 0) return;
    const ifcModel = ifcModels[0];
    const entry = storeyMap.get(String(storeyExpressIdStr || ''));
    if (!entry || !entry.ids || entry.ids.length === 0) {
      setMsg('Etaža nema elemenata (ili nije parsirano)');
      return;
    }
    // Hide full model and show subset for the chosen storey
    ifcModel.visible = false;
    try {
      ifcModel.createSubset({
        scene,
        ids: entry.ids,
        removePrevious: true,
        customID: storeyCustomId
      });
      setMsg(`Prikaz: ${entry.name}`);
    } catch (e) {
      console.error('Storey isolate error:', e);
      setMsg('Greška pri izolaciji etaže');
    }
  }

  // Section plane
  let sectionEnabled = false;
  let sectionPlane = null;
  let sectionHelper = null;
  function setSection(enabled) {
    sectionEnabled = !!enabled;
    setToolbarPressed('ifcSectionToggle', sectionEnabled, 'Section: ON', 'Section: OFF');
    if (sectionEnabled) setActiveToolPanel('section');
    if (!sectionEnabled) {
      renderer.clippingPlanes = [];
      if (sectionHelper) {
        scene.remove(sectionHelper);
        sectionHelper = null;
      }
      sectionPlane = null;
    } else {
      // if we already have a pick, create plane through it
      if (lastPick?.point) {
        const normal = new THREE.Vector3().subVectors(camera.position, lastPick.point).normalize();
        sectionPlane = new THREE.Plane().setFromNormalAndCoplanarPoint(normal, lastPick.point);
        renderer.clippingPlanes = [sectionPlane];
        if (sectionHelper) scene.remove(sectionHelper);
        sectionHelper = new THREE.PlaneHelper(sectionPlane, 5, 0x111827);
        scene.add(sectionHelper);
      }
    }
  }

  // Section box (6 planes)
  let sectionBoxEnabled = false;
  let sectionBoxHelper = null;
  const sb = { xmin: 0, xmax: 0, ymin: 0, ymax: 0, zmin: 0, zmax: 0 };

  function isPointInsideSectionBox(p) {
    if (!sectionBoxEnabled) return true;
    if (!p) return false;
    // small tolerance to avoid edge flicker
    const eps = 1e-6;
    const xmin = Math.min(sb.xmin, sb.xmax) - eps;
    const xmax = Math.max(sb.xmin, sb.xmax) + eps;
    const ymin = Math.min(sb.ymin, sb.ymax) - eps;
    const ymax = Math.max(sb.ymin, sb.ymax) + eps;
    const zmin = Math.min(sb.zmin, sb.zmax) - eps;
    const zmax = Math.max(sb.zmin, sb.zmax) + eps;
    return (p.x >= xmin && p.x <= xmax && p.y >= ymin && p.y <= ymax && p.z >= zmin && p.z <= zmax);
  }

  function pickFirstVisibleHit(hits) {
    if (!hits || hits.length === 0) return null;
    if (!sectionBoxEnabled) return hits[0];
    for (const h of hits) {
      if (h?.point && isPointInsideSectionBox(h.point)) return h;
    }
    // fallback: return first hit if none are inside (should be rare)
    return hits[0];
  }

  function adjustCameraForSectionBox() {
    if (!sectionBoxEnabled) return;
    try {
      const min = new THREE.Vector3(
        Math.min(sb.xmin, sb.xmax),
        Math.min(sb.ymin, sb.ymax),
        Math.min(sb.zmin, sb.zmax),
      );
      const max = new THREE.Vector3(
        Math.max(sb.xmin, sb.xmax),
        Math.max(sb.ymin, sb.ymax),
        Math.max(sb.zmin, sb.zmax),
      );
      const diag = min.distanceTo(max);
      if (!Number.isFinite(diag) || diag <= 0) return;
      // Make near plane small enough for close zoom into a cropped region
      camera.near = Math.max(0.01, diag / 5000);
      camera.far = Math.max(camera.near * 5000, diag * 50);
      camera.updateProjectionMatrix();
      // allow very close zoom after cropping
      controls.minDistance = Math.min(0.05, Math.max(0.005, diag / 2000));
      controls.update();
    } catch (e) {}
  }

  function setSectionBoxEnabled(on) {
    sectionBoxEnabled = !!on;
    const btn = document.getElementById('ifcSectionBoxToggle');
    const controlsEl = document.getElementById('ifcSectionBoxControls');
    if (btn) btn.textContent = sectionBoxEnabled ? 'Box: ON' : 'Box: OFF';
    if (btn) btn.style.background = sectionBoxEnabled ? '#111827' : 'white';
    if (btn) btn.style.color = sectionBoxEnabled ? 'white' : '#111827';
    if (controlsEl) controlsEl.style.display = sectionBoxEnabled ? 'flex' : 'none';

    if (sectionBoxEnabled) {
      // avoid conflicting clipping sources
      if (sectionEnabled) setSection(false);
      applySectionBoxClipping();
      adjustCameraForSectionBox();
    } else {
      renderer.clippingPlanes = [];
      if (sectionBoxHelper) {
        scene.remove(sectionBoxHelper);
        sectionBoxHelper = null;
      }
    }
  }

  function applySectionBoxClipping() {
    if (!sectionBoxEnabled) return;
    // Ensure min <= max
    if (sb.xmin > sb.xmax) [sb.xmin, sb.xmax] = [sb.xmax, sb.xmin];
    if (sb.ymin > sb.ymax) [sb.ymin, sb.ymax] = [sb.ymax, sb.ymin];
    if (sb.zmin > sb.zmax) [sb.zmin, sb.zmax] = [sb.zmax, sb.zmin];

    // Planes are in world space (viewer coords); keep points inside box
    const planes = [
      new THREE.Plane(new THREE.Vector3(1, 0, 0), -sb.xmin),   // x >= xmin
      new THREE.Plane(new THREE.Vector3(-1, 0, 0), sb.xmax),   // x <= xmax
      new THREE.Plane(new THREE.Vector3(0, 1, 0), -sb.ymin),   // y >= ymin
      new THREE.Plane(new THREE.Vector3(0, -1, 0), sb.ymax),   // y <= ymax
      new THREE.Plane(new THREE.Vector3(0, 0, 1), -sb.zmin),   // z >= zmin
      new THREE.Plane(new THREE.Vector3(0, 0, -1), sb.zmax),   // z <= zmax
    ];
    renderer.clippingPlanes = planes;
    adjustCameraForSectionBox();

    // helper box
    try {
      const b = new THREE.Box3(
        new THREE.Vector3(sb.xmin, sb.ymin, sb.zmin),
        new THREE.Vector3(sb.xmax, sb.ymax, sb.zmax)
      );
      if (sectionBoxHelper) scene.remove(sectionBoxHelper);
      sectionBoxHelper = new THREE.Box3Helper(b, 0x111827);
      sectionBoxHelper.material.transparent = true;
      sectionBoxHelper.material.opacity = 0.45;
      scene.add(sectionBoxHelper);
    } catch (e) {}
  }

  function initSectionBoxFromModel() {
    if (!modelBox) return;
    sb.xmin = modelBox.min.x; sb.xmax = modelBox.max.x;
    sb.ymin = modelBox.min.y; sb.ymax = modelBox.max.y;
    sb.zmin = modelBox.min.z; sb.zmax = modelBox.max.z;

    const pairs = [
      ['sb_xmin', 'sb_xmin_n', 'xmin'],
      ['sb_xmax', 'sb_xmax_n', 'xmax'],
      ['sb_ymin', 'sb_ymin_n', 'ymin'],
      ['sb_ymax', 'sb_ymax_n', 'ymax'],
      ['sb_zmin', 'sb_zmin_n', 'zmin'],
      ['sb_zmax', 'sb_zmax_n', 'zmax'],
    ];
    pairs.forEach(([rid, nid, key]) => {
      const r = document.getElementById(rid);
      const n = document.getElementById(nid);
      if (!r || !n) return;
      const min = modelBox.min[key[0]]; // x/y/z
      const max = modelBox.max[key[0]];
      r.min = String(min);
      r.max = String(max);
      n.min = String(min);
      n.max = String(max);
      r.value = String(sb[key]);
      n.value = String(sb[key]);
      const onChange = (val) => {
        const v = Number(val);
        if (!Number.isFinite(v)) return;
        sb[key] = v;
        r.value = String(v);
        n.value = String(v);
        applySectionBoxClipping();
      };
      r.addEventListener('input', () => onChange(r.value));
      n.addEventListener('change', () => onChange(n.value));
    });
  }

  async function updateProps(expressId) {
    const pre = document.getElementById('ifcProps');
    if (!pre) return;
    const ifcModel = lastPick?.ifcModel || ifcModels[0] || null;
    if (!ifcModel) return;
    try {
      const props = await ifcModel.getItemProperties(expressId, true);
      const psets = await ifcModel.getPropertySets(expressId, true);
      const typeProps = await ifcModel.getTypeProperties(expressId, true);
      pre.textContent = JSON.stringify({ props, psets, typeProps }, null, 2);

      // Show a clean modal summary for the picked element
      const name = props?.Name?.value || props?.Name || props?.ObjectType?.value || '';
      const gid = props?.GlobalId?.value || '';
      const tag = props?.Tag?.value || '';
      const sub = [
        gid ? `GlobalId: ${gid}` : null,
        tag ? `Tag: ${tag}` : null,
        `ExpressID: ${expressId}`,
      ].filter(Boolean).join(' · ');
      const sections = buildReadableSectionsFromPsets(psets);
      showElementModal({
        title: name ? String(name) : 'Detalji elementa',
        sub,
        sections
      });
    } catch (e) {
      pre.textContent = String(e?.message || e);
    }
  }

  function updateRefBox() {
    const ref = document.getElementById('ifcRef');
    const dimsEl = document.getElementById('ifcDims');
    const hideBtn = document.getElementById('ifcHidePickedInline');
    if (!ref) return;
    if (!lastPick) {
      ref.textContent = '—';
      if (dimsEl) dimsEl.textContent = '—';
      if (hideBtn) hideBtn.style.display = 'none';
      return;
    }
    const p = lastPick.point.clone().add(modelOffset);
    if (dimsEl) {
      if (lastPick?.dims) {
        dimsEl.textContent = `${lastPick.dims.x.toFixed(3)} × ${lastPick.dims.y.toFixed(3)} × ${lastPick.dims.z.toFixed(3)} m`;
      } else {
        dimsEl.textContent = '—';
      }
    }
    ref.textContent =
      `ExpressID: ${lastPick.expressId}\n` +
      `IFC Type: ${lastPick.ifcType}\n` +
      `World XYZ: ${p.x.toFixed(3)}, ${p.y.toFixed(3)}, ${p.z.toFixed(3)}\n` +
      `URL: ${location.pathname}`;
    if (hideBtn) hideBtn.style.display = 'inline-block';
  }

  async function highlightExpressId(expressId) {
    const ifcModel = lastPick?.ifcModel || ifcModels[0] || null;
    if (!ifcModel) return;
    try {
      if (highlightSubset) {
        ifcModel.removeSubset(highlightMat, 'highlight');
        highlightSubset = null;
      }
      highlightSubset = ifcModel.createSubset({
        scene,
        ids: [expressId],
        removePrevious: true,
        material: highlightMat,
        customID: 'highlight'
      });
    } catch (e) {}
  }

  async function computeElementDimensions(expressId) {
    const ifcModel = lastPick?.ifcModel || ifcModels[0] || null;
    if (!ifcModel) return null;
    if (typeof expressId !== 'number' || !Number.isFinite(expressId) || expressId <= 0) return null;
    try {
      const tmpId = `dim_tmp_${expressId}`;
      // Create a temporary subset mesh for the single element and measure its bounding box
      const subset = ifcModel.createSubset({
        scene,
        ids: [expressId],
        material: dimMat,
        customID: tmpId
      });
      const box = new THREE.Box3().setFromObject(subset);
      const size = new THREE.Vector3();
      box.getSize(size);
      // cleanup
      try { ifcModel.removeSubset(dimMat, tmpId); } catch (e) {}
      return size;
    } catch (e) {
      return null;
    }
  }

  function setPickEnabled(on) {
    pickEnabled = !!on;
    setToolbarPressed('ifcPickToggle', pickEnabled, 'Pick: ON', 'Pick: OFF');
    if (pickEnabled) setActiveToolPanel('pick');
  }

  function setMsg(text) {
    const el = document.getElementById('ifcMsg');
    if (el) el.textContent = text || '';
  }

  function labelForModel(m, idx) {
    const url = m?.userData?.__ifcUrl || '';
    return getModelDisplayName(url, idx);
  }

  function applyModelVisibilityState() {
    ifcModels.forEach((m, idx) => {
      m.visible = isolatedModelIndex === null ? true : idx === isolatedModelIndex;
    });
    renderModelDebugList();
  }

  function isolateModel(index) {
    isolatedModelIndex = Number.isInteger(index) ? index : null;
    applyModelVisibilityState();
    if (isolatedModelIndex !== null && ifcModels[isolatedModelIndex]) {
      fitCameraToObject(camera, controls, ifcModels[isolatedModelIndex]);
      setMsg(`Izolovan model #${isolatedModelIndex + 1}`);
    } else {
      fitCameraToObject(camera, controls, modelGroup);
      setMsg('Prikaz svih modela');
    }
    setTimeout(() => setMsg(''), 1000);
  }

  function renderModelDebugList() {
    const wrap = document.getElementById('ifcModelDebugList');
    if (!wrap) return;
    wrap.innerHTML = '';
    const federationCenter = modelBox ? modelBox.getCenter(new THREE.Vector3()) : null;
    let worst = null;
    ifcModels.forEach((m, idx) => {
      const url = m?.userData?.__ifcUrl || '';
      const box = new THREE.Box3().setFromObject(m);
      const center = box.getCenter(new THREE.Vector3());
      const size = box.getSize(new THREE.Vector3());
      const dx = federationCenter ? (center.x - federationCenter.x) : 0;
      const dy = federationCenter ? (center.y - federationCenter.y) : 0;
      const dz = federationCenter ? (center.z - federationCenter.z) : 0;
      const offsetLen = Math.sqrt(dx * dx + dy * dy + dz * dz);
      if (!worst || offsetLen > worst.offsetLen) {
        worst = { idx, offsetLen, name: labelForModel(m, idx), dx, dy, dz };
      }
      const meta = getModelMetaByUrl(url);
      const row = document.createElement('div');
      row.style.cssText = 'border:1px solid rgba(0,0,0,0.06); border-radius:10px; background:#fff; padding:8px;';
      row.innerHTML = `
        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px;">
          <div style="font-weight:600; font-size:12px;">${labelForModel(m, idx)}</div>
          <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <button type="button" data-model-focus="${idx}" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:4px 8px; border-radius:10px; font-size:11px;">Fokus</button>
            <button type="button" data-model-isolate="${idx}" style="border:1px solid rgba(0,0,0,0.12); background:${isolatedModelIndex === idx ? '#111827' : 'white'}; color:${isolatedModelIndex === idx ? 'white' : '#111827'}; padding:4px 8px; border-radius:10px; font-size:11px;">${isolatedModelIndex === idx ? 'Izolovan' : 'Izoluj'}</button>
          </div>
        </div>
        <div style="font-size:11px; color:#6b7280; margin-bottom:4px;">${meta?.version ? `v${meta.version} · ` : ''}${url}</div>
        <div style="font-size:11px; line-height:1.4;">
          center≈(${center.x.toFixed(2)}, ${center.y.toFixed(2)}, ${center.z.toFixed(2)})<br>
          size≈(${size.x.toFixed(2)}, ${size.y.toFixed(2)}, ${size.z.toFixed(2)})<br>
          offset from federation≈(${dx.toFixed(2)}, ${dy.toFixed(2)}, ${dz.toFixed(2)}) · |d|≈${offsetLen.toFixed(2)}
        </div>
      `;
      wrap.appendChild(row);
    });

    const resetRow = document.createElement('div');
    resetRow.style.cssText = 'display:flex; justify-content:flex-end;';
    resetRow.innerHTML = `<button type="button" id="ifcModelShowAll" style="border:1px solid rgba(0,0,0,0.12); background:white; padding:5px 10px; border-radius:10px; font-size:11px;">Prikaži sve modele</button>`;
    wrap.appendChild(resetRow);

    wrap.querySelectorAll('[data-model-focus]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const idx = Number(btn.getAttribute('data-model-focus'));
        if (ifcModels[idx]) fitCameraToObject(camera, controls, ifcModels[idx]);
      });
    });
    wrap.querySelectorAll('[data-model-isolate]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const idx = Number(btn.getAttribute('data-model-isolate'));
        isolateModel(isolatedModelIndex === idx ? null : idx);
      });
    });
    document.getElementById('ifcModelShowAll')?.addEventListener('click', () => isolateModel(null));
    const worstEl = document.getElementById('ifcModelWorstOffset');
    if (worstEl) {
      worstEl.textContent = worst
        ? `Najveće odstupanje: ${worst.name} · d≈${worst.offsetLen.toFixed(2)}m · Δ(${worst.dx.toFixed(2)}, ${worst.dy.toFixed(2)}, ${worst.dz.toFixed(2)})`
        : '';
    }
  }

  function ensureClashUI() {
    clashState.listEl = document.getElementById('ifcClashList');
    const selA = document.getElementById('ifcClashModelA');
    const selB = document.getElementById('ifcClashModelB');
    if (!selA || !selB) return;
    selA.innerHTML = '';
    selB.innerHTML = '';
    ifcModels.forEach((m, i) => {
      const label = labelForModel(m, i);
      selA.appendChild(new Option(label, String(i)));
      selB.appendChild(new Option(label, String(i)));
    });
    if (ifcModels.length >= 2) selB.value = '1';
  }

  function setClashEnabled(on) {
    clashEnabled = !!on;
    setToolbarPressed('ifcClashToggle', clashEnabled, 'Clash: ON', 'Clash: OFF');
    if (clashEnabled) setActiveToolPanel('clash');
    const controlsEl = document.getElementById('ifcClashControls');
    const runBtn = document.getElementById('ifcClashRun');
    const clearBtn = document.getElementById('ifcClashClear');
    const exportBtn = document.getElementById('ifcClashExport');
    const isolateBtn = document.getElementById('ifcClashIsolateOthers');
    if (controlsEl) controlsEl.style.display = clashEnabled ? 'flex' : 'none';
    if (runBtn) runBtn.style.display = clashEnabled ? 'inline-block' : 'none';
    if (clearBtn) clearBtn.style.display = clashEnabled ? 'inline-block' : 'none';
    if (exportBtn) exportBtn.style.display = clashEnabled ? 'inline-block' : 'none';
    if (isolateBtn) isolateBtn.style.display = clashEnabled ? 'inline-block' : 'none';
    if (clashEnabled) ensureClashUI();
  }

  function downloadText(filename, text, mime = 'text/plain') {
    const blob = new Blob([text], { type: mime });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2500);
  }

  function clashReportRows() {
    // Legacy helper kept for backward compatibility (not used by the new export).
    return (clashState.grouped || []).map((g, idx) => ({
      groupIndex: idx + 1,
      aExpressId: g.aId,
      bCount: g.bIds.length,
      x: g.center?.x ?? null,
      y: g.center?.y ?? null,
      z: g.center?.z ?? null,
      mode: g.softMm ? 'soft' : 'hard',
      softMm: g.softMm ?? null,
    }));
  }

  async function getIfcNameAndType(ifcModel, expressId) {
    const out = { name: '', type: '', layer: '' };
    if (!ifcModel || typeof expressId !== 'number' || !Number.isFinite(expressId) || expressId <= 0) return out;
    try {
      const props = await ifcModel.getItemProperties(expressId, false);
      out.name = props?.Name?.value || props?.LongName?.value || props?.ObjectType?.value || '';
    } catch (e) {}
    try {
      // IFC type (best-effort)
      const t = await ifcModel.getIfcType?.(expressId);
      if (t) out.type = String(t);
    } catch (e) {}
    // "Layer" is not standardized across IFC exports.
    // We fill it with the model label (discipline/file) in the export caller.
    return out;
  }

  async function exportClashReport() {
    const grouped = clashState.grouped || [];
    if (!grouped.length) {
      setMsg('Nema clash rezultata za export');
      setTimeout(() => setMsg(''), 1000);
      return;
    }

    const ts = new Date().toISOString().replace(/[:.]/g, '-');
    const dateFound = new Date().toISOString();

    // Match the example-style column set (where possible from IFC).
    // One row per (Group, A, B) pair.
    const rows = [];
    for (let gi = 0; gi < grouped.length; gi++) {
      const g = grouped[gi];
      const idxA = ifcModels.indexOf(g.modelA);
      const idxB = ifcModels.indexOf(g.modelB);
      const modelALabel = idxA >= 0 ? labelForModel(g.modelA, idxA) : (g.modelA?.userData?.__ifcUrl || 'Model A');
      const modelBLabel = idxB >= 0 ? labelForModel(g.modelB, idxB) : (g.modelB?.userData?.__ifcUrl || 'Model B');
      const distanceStr = g.softMm ? `${g.softMm}mm` : '0mm';
      const aInfo = await getIfcNameAndType(g.modelA, g.aId);
      const bIds = (g.bIds || []).slice(0, 500);
      for (let bi = 0; bi < bIds.length; bi++) {
        const bId = bIds[bi];
        const bInfo = await getIfcNameAndType(g.modelB, bId);
        const p = g.center ? g.center.clone().add(modelOffset) : null; // world coords
        rows.push({
          'Clash Name': `Clash-${gi + 1}`,
          'Status': 'Active',
          'Distance': distanceStr,
          'Grid Location': '',
          'Description': g.softMm ? 'soft' : 'hard',
          'Date Found': dateFound,
          'Clash Point': p ? `${p.x.toFixed(3)}, ${p.y.toFixed(3)}, ${p.z.toFixed(3)}` : '',

          'Item 1 ID': String(g.aId),
          'Item 1 Layer': modelALabel,
          'Item 1 Name': aInfo.name || '',
          'Item 1 Type': aInfo.type || '',

          'Item 2 ID': String(bId),
          'Item 2 Layer': modelBLabel,
          'Item 2 Name': bInfo.name || '',
          'Item 2 Type': bInfo.type || '',
        });
      }
    }

    // JSON
    downloadText(`clash-report-${ts}.json`, JSON.stringify(rows, null, 2), 'application/json');

    // CSV
    const headers = Object.keys(rows[0] || {});
    const esc = (v) => {
      if (v === null || v === undefined) return '';
      const s = String(v);
      if (/[,"\n]/.test(s)) return `"${s.replace(/"/g, '""')}"`;
      return s;
    };
    const csv = [
      headers.join(','),
      ...rows.map((r) => headers.map((h) => esc(r[h])).join(',')),
    ].join('\n');
    downloadText(`clash-report-${ts}.csv`, csv, 'text/csv');

    setMsg('Exportovan clash report (JSON + CSV)');
    setTimeout(() => setMsg(''), 1200);
  }

  function clearClashMarkers() {
    for (const m of clashState.markers) {
      try {
        scene.remove(m);
        // dispose recursively (group, line, spheres...)
        m.traverse?.((o) => {
          try { o.geometry?.dispose?.(); } catch (e) {}
          try {
            if (Array.isArray(o.material)) o.material.forEach((mm) => mm?.dispose?.());
            else o.material?.dispose?.();
          } catch (e) {}
        });
        try { m.geometry?.dispose?.(); } catch (e) {}
        try {
          if (Array.isArray(m.material)) m.material.forEach((mm) => mm?.dispose?.());
          else m.material?.dispose?.();
        } catch (e) {}
      } catch (e) {}
    }
    clashState.markers = [];
    clashState.results = [];
    clashState.grouped = [];
    const list = clashState.listEl || document.getElementById('ifcClashList');
    if (list) list.innerHTML = '';
    // remove any previous clash highlight subsets
    for (const mod of ifcModels) {
      try { mod.removeSubset(clashMatA, 'clash_a'); } catch (e) {}
      try { mod.removeSubset(clashMatB, 'clash_b'); } catch (e) {}
    }
    // Reset stats UI
    try {
      const el = document.getElementById('ifcClashStats');
      if (el) { el.style.display = 'none'; el.textContent = ''; }
    } catch (e) {}
    // Reset details UI
    try {
      const el = document.getElementById('ifcClashDetails');
      if (el) { el.style.display = 'none'; el.innerHTML = ''; }
    } catch (e) {}
  }

  function closestPointsBetweenBoxes(a, b) {
    // Returns { a: Vector3, b: Vector3, mid: Vector3, dist: number, intersects: boolean }
    const aMin = a.min, aMax = a.max, bMin = b.min, bMax = b.max;
    const pa = new THREE.Vector3();
    const pb = new THREE.Vector3();
    for (const axis of ['x', 'y', 'z']) {
      if (aMax[axis] < bMin[axis]) {
        pa[axis] = aMax[axis];
        pb[axis] = bMin[axis];
      } else if (bMax[axis] < aMin[axis]) {
        pa[axis] = aMin[axis];
        pb[axis] = bMax[axis];
      } else {
        // overlap on this axis -> pick midpoint of overlap interval for both
        const lo = Math.max(aMin[axis], bMin[axis]);
        const hi = Math.min(aMax[axis], bMax[axis]);
        const v = (lo + hi) / 2;
        pa[axis] = v;
        pb[axis] = v;
      }
    }
    const mid = pa.clone().lerp(pb, 0.5);
    const dist = pa.distanceTo(pb);
    return { a: pa, b: pb, mid, dist, intersects: dist === 0 };
  }

  function createClashConnector(aBox, bBox) {
    const { a, b, mid, dist } = closestPointsBetweenBoxes(aBox, bBox);
    const g = new THREE.Group();
    g.renderOrder = 9999;

    const mkSphere = (p, r, color) => {
      const geom = new THREE.SphereGeometry(r, 12, 12);
      const mat = new THREE.MeshBasicMaterial({ color });
      const mesh = new THREE.Mesh(geom, mat);
      mesh.position.copy(p);
      mesh.renderOrder = 9999;
      return mesh;
    };

    // midpoint marker (always)
    g.add(mkSphere(mid, 0.065, 0xff4d4f));

    // endpoints + line only if there is a visible separation or to show direction (very short lines still ok)
    g.add(mkSphere(a, 0.04, 0x2563eb));
    g.add(mkSphere(b, 0.04, 0x16a34a));

    const pts = [a, b];
    const geom = new THREE.BufferGeometry().setFromPoints(pts);
    const mat = new THREE.LineBasicMaterial({ color: 0xff4d4f, linewidth: 1 });
    const line = new THREE.Line(geom, mat);
    line.renderOrder = 9999;
    g.add(line);

    // tiny label by scaling visibility when distance is 0
    if (dist === 0) line.visible = false;

    scene.add(g);
    clashState.markers.push(g);
    return g;
  }

  function getAabbCacheForModel(ifcModel) {
    let m = clashState.aabbCache.get(ifcModel);
    if (!m) {
      m = new Map();
      clashState.aabbCache.set(ifcModel, m);
    }
    return m;
  }

  async function computeElementAABB(ifcModel, expressId) {
    const cache = getAabbCacheForModel(ifcModel);
    if (cache.has(expressId)) return cache.get(expressId);
    try {
      const tmpId = `aabb_${expressId}_${Math.random().toString(16).slice(2)}`;
      const subset = ifcModel.createSubset({
        scene,
        ids: [expressId],
        material: dimMat,
        customID: tmpId
      });
      const box = new THREE.Box3().setFromObject(subset);
      try { ifcModel.removeSubset(dimMat, tmpId); } catch (e) {}
      if (!box || !Number.isFinite(box.min.x)) return null;
      cache.set(expressId, box);
      return box;
    } catch (e) {
      return null;
    }
  }

  async function computeClashGroupBox(group) {
    if (!group) return null;
    const boxes = [];
    const aBox = await computeElementAABB(group.modelA, group.aId);
    if (aBox) boxes.push(aBox);
    for (const id of (group.bIds || []).slice(0, 80)) {
      const bBox = await computeElementAABB(group.modelB, id);
      if (bBox) boxes.push(bBox);
    }
    if (!boxes.length) return null;
    const merged = boxes[0].clone();
    for (let i = 1; i < boxes.length; i++) merged.union(boxes[i]);
    return merged;
  }

  function inflateBox(box, delta) {
    if (!box) return null;
    const b = box.clone();
    b.min.addScalar(-delta);
    b.max.addScalar(delta);
    return b;
  }

  function intersectionCenter(a, b) {
    const inter = a.clone().intersect(b);
    if (inter.isEmpty()) return null;
    return inter.getCenter(new THREE.Vector3());
  }

  function distance(a, b) {
    if (!a || !b) return Infinity;
    const dx = a.x - b.x;
    const dy = a.y - b.y;
    const dz = a.z - b.z;
    return Math.sqrt(dx * dx + dy * dy + dz * dz);
  }

  function groupClashResults(results, tolM) {
    const tol = Math.max(0, Number(tolM || 0));
    const byA = new Map();
    for (const r of results || []) {
      if (!r || typeof r.aId !== 'number' || !r.point) continue;
      const arr = byA.get(r.aId) || [];
      arr.push(r);
      byA.set(r.aId, arr);
    }

    const grouped = [];
    for (const [aId, items] of byA.entries()) {
      const clusters = [];
      for (const it of items) {
        let assigned = false;
        if (tol > 0) {
          for (const c of clusters) {
            if (distance(c.center, it.point) <= tol) {
              c.items.push(it);
              const n = c.items.length;
              c.center.lerp(it.point, 1 / n);
              assigned = true;
              break;
            }
          }
        }
        if (!assigned) clusters.push({ center: it.point.clone(), items: [it] });
      }

      for (const c of clusters) {
        const bIds = Array.from(new Set(c.items.map(x => x.bId).filter(Boolean)));
        grouped.push({
          modelA: c.items[0].modelA,
          modelB: c.items[0].modelB,
          aId,
          center: c.center,
          items: c.items,
          bIds,
          softMm: c.items[0].softMm ?? null,
        });
      }
    }

    grouped.sort((g1, g2) => (g1.aId - g2.aId) || (g2.items.length - g1.items.length));
    return grouped;
  }

  async function getCandidateIdsForModel(ifcModel, opts = {}) {
    const includeFittings = !!opts.includeFittings;
    // v1: limited set of common clash-relevant types
    const types = [
      IFCWALL,
      IFCWALLSTANDARDCASE,
      IFCSLAB,
      IFCBEAM,
      IFCCOLUMN,
      IFCPIPESEGMENT,
      IFCDUCTSEGMENT,
      IFCCABLECARRIERSEGMENT,
      IFCFLOWSEGMENT,
      IFCWINDOW
    ];
    if (includeFittings) types.push(IFCFLOWFITTING);
    const out = [];
    const perTypeLimit = 300; // avoid one dominant type (e.g. fittings) consuming the scan budget
    for (const t of types) {
      try {
        const ids = await ifcModel.getAllItemsOfType(t, false);
        if (Array.isArray(ids) && ids.length) out.push(...ids.slice(0, perTypeLimit));
      } catch (e) {}
    }
    // Unique + positive
    return Array.from(new Set(out)).filter((n) => typeof n === 'number' && n > 0);
  }

  let clashActiveIndex = null;
  let clashIsolateOn = false;
  let clashPrevVisibility = null; // { isolatedModelIndex: number|null, vis: boolean[] }

  function setClashIsolateBtn(on) {
    const btn = document.getElementById('ifcClashIsolateOthers');
    if (!btn) return;
    btn.textContent = on ? 'Sakrij ostalo: ON' : 'Sakrij ostalo: OFF';
    btn.style.background = on ? '#111827' : 'white';
    btn.style.color = on ? 'white' : '#111827';
  }

  function enableClashIsolation() {
    if (clashIsolateOn) return;
    if (clashActiveIndex === null) return;
    const g = clashState.grouped?.[clashActiveIndex];
    if (!g) return;

    // Save current visibility state so we can restore it
    clashPrevVisibility = {
      isolatedModelIndex,
      vis: ifcModels.map((m) => !!m.visible),
    };

    // Hide full models; keep clash subsets visible (they are separate meshes in scene)
    isolatedModelIndex = null;
    ifcModels.forEach((m) => { m.visible = false; });

    clashIsolateOn = true;
    setClashIsolateBtn(true);
    renderModelDebugList();
  }

  function disableClashIsolation() {
    if (!clashIsolateOn) return;
    // Restore previous visibility (including any model isolation the user had)
    if (clashPrevVisibility) {
      isolatedModelIndex = clashPrevVisibility.isolatedModelIndex ?? null;
      if (Array.isArray(clashPrevVisibility.vis) && clashPrevVisibility.vis.length === ifcModels.length) {
        ifcModels.forEach((m, idx) => { m.visible = !!clashPrevVisibility.vis[idx]; });
      } else {
        ifcModels.forEach((m) => { m.visible = true; });
      }
    } else {
      ifcModels.forEach((m) => { m.visible = true; });
    }
    clashPrevVisibility = null;
    clashIsolateOn = false;
    setClashIsolateBtn(false);
    renderModelDebugList();
  }

  function toggleClashIsolation() {
    if (clashIsolateOn) disableClashIsolation();
    else enableClashIsolation();
  }

  function renderClashList() {
    const list = clashState.listEl || document.getElementById('ifcClashList');
    if (!list) return;
    if (!clashState.grouped?.length) {
      list.innerHTML = `<div style="padding:10px; font-size:12px; color:#6b7280;">Nema konflikata (u v1 AABB proveri).</div>`;
      return;
    }
    list.innerHTML = clashState.grouped.slice(0, 200).map((g, idx) => {
      const mm = g.softMm ? ` · soft≈${g.softMm}mm` : '';
      const p = g.center;
      const loc = p ? ` @ ${p.x.toFixed(2)}, ${p.y.toFixed(2)}, ${p.z.toFixed(2)}` : '';
      return `
        <button type="button" data-idx="${idx}"
          style="width:100%; text-align:left; border:0; border-bottom:1px solid rgba(0,0,0,0.06); background:white; padding:8px 10px; font-size:12px; cursor:pointer;">
          <div style="font-weight:600;">Grupa #${idx + 1}${mm}</div>
          <div style="color:#6b7280;">A#${g.aId} · B×${g.bIds.length}${loc}</div>
        </button>
      `;
    }).join('');

    list.querySelectorAll('button[data-idx]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const i = Number(btn.getAttribute('data-idx'));
        const g = clashState.grouped[i];
        if (!g) return;
        clashActiveIndex = i;
        // highlight A + B group first
        try {
          g.modelA.createSubset({ scene, ids: [g.aId], removePrevious: true, material: clashMatA, customID: 'clash_a' });
        } catch (e) {}
        try {
          const ids = g.bIds.slice(0, 80);
          g.modelB.createSubset({ scene, ids, removePrevious: true, material: clashMatB, customID: 'clash_b' });
        } catch (e) {}
        // focus on the actual clash element(s) bounds, fallback to center point
        const clashBox = await computeClashGroupBox(g);
        if (clashBox && !clashBox.isEmpty()) {
          fitCameraToBox(camera, controls, clashBox);
        } else if (g.center) {
          focusAtPoint(g.center);
        }
        // If user previously enabled "hide others", keep it consistent for the newly selected group
        if (clashIsolateOn) {
          enableClashIsolation();
        }
        setMsg(`Grupa #${i + 1} fokus`);
        setTimeout(() => setMsg(''), 900);
        renderClashDetails(g, i);
      });
    });
  }

  async function renderClashDetails(g, idx) {
    const el = document.getElementById('ifcClashDetails');
    if (!el) return;
    el.style.display = 'block';
    el.innerHTML = `<div style="font-weight:600; margin-bottom:6px;">Grupa #${(idx ?? 0) + 1} – elementi</div><div style="color:#6b7280;">Učitavam…</div>`;
    try {
      const idxA = ifcModels.indexOf(g.modelA);
      const idxB = ifcModels.indexOf(g.modelB);
      const modelALabel = idxA >= 0 ? labelForModel(g.modelA, idxA) : 'Model A';
      const modelBLabel = idxB >= 0 ? labelForModel(g.modelB, idxB) : 'Model B';
      const aInfo = await getIfcNameAndType(g.modelA, g.aId);
      const bIds = Array.isArray(g.bIds) ? g.bIds.slice(0, 50) : [];
      const bInfos = [];
      for (const bId of bIds) {
        const bi = await getIfcNameAndType(g.modelB, bId);
        bInfos.push({ id: bId, info: bi });
      }
      const mm = g.softMm ? `soft≈${g.softMm}mm` : 'hard (0mm)';
      const loc = g.center ? `${g.center.x.toFixed(2)}, ${g.center.y.toFixed(2)}, ${g.center.z.toFixed(2)}` : '-';
      const esc = (s) => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      el.innerHTML = `
        <div style="display:flex; justify-content:space-between; gap:10px; align-items:baseline; margin-bottom:6px;">
          <div style="font-weight:600;">Grupa #${(idx ?? 0) + 1}</div>
          <div style="font-size:11px; color:#6b7280;">${mm} · @ ${esc(loc)}</div>
        </div>
        <div style="margin-bottom:8px;">
          <div style="font-size:11px; color:#6b7280; margin-bottom:3px;">Item 1 (Model A)</div>
          <div><span style="color:#6b7280;">Model:</span> ${esc(modelALabel)}</div>
          <div><span style="color:#6b7280;">ExpressID:</span> ${esc(g.aId)}${aInfo.type ? ` · <span style="color:#6b7280;">Type:</span> ${esc(aInfo.type)}` : ''}</div>
          ${aInfo.name ? `<div><span style="color:#6b7280;">Name:</span> ${esc(aInfo.name)}</div>` : ''}
        </div>
        <div>
          <div style="font-size:11px; color:#6b7280; margin-bottom:3px;">Item 2 (Model B) – ${bInfos.length}${Array.isArray(g.bIds) && g.bIds.length > bInfos.length ? ` od ${g.bIds.length}` : ''}</div>
          <div style="margin-bottom:6px;"><span style="color:#6b7280;">Model:</span> ${esc(modelBLabel)}</div>
          <div style="max-height:160px; overflow:auto; border-top:1px solid rgba(0,0,0,0.06); padding-top:6px;">
            ${bInfos.map(({ id, info }) => `
              <div style="padding:4px 0; border-bottom:1px solid rgba(0,0,0,0.04);">
                <div><span style="color:#6b7280;">ExpressID:</span> ${esc(id)}${info?.type ? ` · <span style="color:#6b7280;">Type:</span> ${esc(info.type)}` : ''}</div>
                ${info?.name ? `<div style="color:#374151;"><span style="color:#6b7280;">Name:</span> ${esc(info.name)}</div>` : ''}
              </div>
            `).join('')}
          </div>
        </div>
      `;
    } catch (e) {
      el.innerHTML = `<div style="font-weight:600; margin-bottom:6px;">Elementi</div><div style="color:#b91c1c;">Greška: ${String(e?.message || e)}</div>`;
    }
  }

  function renderClashStats() {
    const el = document.getElementById('ifcClashStats');
    if (!el) return;
    const ms = Number(clashStats.ms || 0);
    const sec = ms ? (ms / 1000).toFixed(2) : '';
    el.style.display = 'block';
    el.textContent =
      `Model A candidates: ${clashStats.candidatesA}\n` +
      `Model B candidates: ${clashStats.candidatesB}\n` +
      `Pairs total: ${clashStats.pairsTotal}\n` +
      `Pairs pruned (no AABB): ${clashStats.pairsPruned}\n` +
      `Pairs intersect AABB: ${clashStats.pairsIntersectAabb}\n` +
      `Narrowphase tested: ${clashStats.narrowphaseTested}\n` +
      `Narrowphase confirmed: ${clashStats.narrowphaseConfirmed}\n` +
      `Results (raw): ${clashStats.rawResults}\n` +
      `Groups: ${clashStats.groupedCount}\n` +
      (sec ? `Time: ${sec}s` : '');
  }

  function ensureBVH(geom) {
    if (!geom) return null;
    if (geom.boundsTree) return geom.boundsTree;
    try {
      geom.boundsTree = new MeshBVH(geom, { lazyGeneration: false });
      return geom.boundsTree;
    } catch (e) {
      return null;
    }
  }

  function meshesIntersectBVH(meshA, meshB) {
    try {
      const geomA = meshA?.geometry;
      const geomB = meshB?.geometry;
      if (!geomA || !geomB) return null;
      const bvhA = ensureBVH(geomA);
      const bvhB = ensureBVH(geomB);
      if (!bvhA || !bvhB) return null;

      // Very small, fast intersection test: if bounding boxes don't intersect, skip.
      if (!geomA.boundingBox) geomA.computeBoundingBox();
      if (!geomB.boundingBox) geomB.computeBoundingBox();
      const boxA = geomA.boundingBox.clone().applyMatrix4(meshA.matrixWorld);
      const boxB = geomB.boundingBox.clone().applyMatrix4(meshB.matrixWorld);
      if (!boxA.intersectsBox(boxB)) return false;

      // Test triangles from A against BVH of B.
      const invMat = new THREE.Matrix4().copy(meshB.matrixWorld).invert();
      const toB = new THREE.Matrix4().multiplyMatrices(invMat, meshA.matrixWorld);

      const tri = new THREE.Triangle();

      let hit = false;
      bvhA.shapecast({
        boundsTraverseOrder: (box) => box,
        intersectsBounds: (box) => {
          // transform A bounds into B space for a tighter check
          const b = box.clone().applyMatrix4(toB);
          return bvhB.intersectsBox(b);
        },
        intersectsTriangle: (triA, triIndexA) => {
          // triA is in A local space; move into B local space
          tri.copy(triA);
          tri.a.applyMatrix4(toB);
          tri.b.applyMatrix4(toB);
          tri.c.applyMatrix4(toB);
          // If this BVH doesn't support triangle tests in this build, fail-open.
          if (typeof bvhB.intersectsTriangle !== 'function') return null;
          if (bvhB.intersectsTriangle(tri)) {
            hit = true;
            return true;
          }
          return false;
        }
      });

      return hit;
    } catch (e) {
      return null;
    }
  }

  async function applyWindowsVisibilityOverlay() {
    if (!windowsVisible) {
      // remove overlays
      for (const m of ifcModels) {
        try { m.removeSubset(windowVisMat, windowsCustomId); } catch (e) {}
      }
      return;
    }

    // Create a translucent subset for IFCWINDOW to make windows readable without picking.
    for (const m of ifcModels) {
      try {
        const ids = await m.getAllItemsOfType(IFCWINDOW, false);
        if (!ids || ids.length === 0) continue;
        m.createSubset({
          scene,
          ids,
          removePrevious: true,
          material: windowVisMat,
          customID: windowsCustomId
        });
      } catch (e) {
        // ignore for models without windows or if API differs
      }
    }
  }

  function focusAtPoint(point) {
    if (!point) return;
    // Preserve camera offset relative to current target to avoid sudden jumps
    const offset = camera.position.clone().sub(controls.target);
    controls.target.copy(point);
    camera.position.copy(point.clone().add(offset));
    controls.update();
  }

  function resetView() {
    // Prefer fitting to loaded model(s) if present; fallback to initial camera.
    if (ifcModels.length > 0) {
      fitCameraToObject(camera, controls, modelGroup);
      return;
    }
    camera.position.copy(initialCameraPos);
    controls.target.copy(initialTarget);
    controls.update();
  }

  function focusModel() {
    if (ifcModels.length === 0) return;
    fitCameraToObject(camera, controls, modelGroup);
  }

  // Default state on every page refresh
  setPickEnabled(false);
  setSection(false);
  setMeasureEnabled(false);
  setGapEnabled(false);
  setSnapEnabled(false);
  setPanEnabled(false);
  setClashEnabled(false);
  setActiveToolPanel('pick');
  setMsg('');
  clearMeasurement();

  document.getElementById('ifcFocusModel')?.addEventListener('click', () => focusModel());
  document.getElementById('ifcResetView')?.addEventListener('click', () => resetView());
  document.getElementById('ifcPickToggle')?.addEventListener('click', () => {
    setActiveToolPanel('pick');
    setPickEnabled(!pickEnabled);
  });
  document.getElementById('ifcMeasureToggle')?.addEventListener('click', () => {
    setActiveToolPanel('measure');
    setMeasureEnabled(!measureEnabled);
    clearMeasurement();
  });
  document.getElementById('ifcPanToggle')?.addEventListener('click', () => {
    setActiveToolPanel('pan');
    setPanEnabled(!panEnabled);
  });
  document.getElementById('ifcSectionToggle')?.addEventListener('click', () => {
    setActiveToolPanel('section');
    setSection(!sectionEnabled);
  });
  document.getElementById('ifcClashToggle')?.addEventListener('click', () => {
    setActiveToolPanel('clash');
    setClashEnabled(!clashEnabled);
  });
  document.getElementById('ifcClashIsolateOthers')?.addEventListener('click', () => {
    // Require a selected group first
    if (clashActiveIndex === null) {
      setMsg('Izaberi clash grupu iz liste');
      setTimeout(() => setMsg(''), 1000);
      return;
    }
    toggleClashIsolation();
  });
  document.getElementById('ifcGapToggle')?.addEventListener('click', () => setGapEnabled(!gapEnabled));
  document.getElementById('ifcSnapToggle')?.addEventListener('click', () => setSnapEnabled(!snapEnabled));
  document.getElementById('ifcWindowsToggle')?.addEventListener('click', async () => {
    windowsVisible = !windowsVisible;
    const btn = document.getElementById('ifcWindowsToggle');
    if (btn) btn.textContent = windowsVisible ? 'Prozori: ON' : 'Prozori: OFF';
    if (btn) btn.style.background = windowsVisible ? '#111827' : 'white';
    if (btn) btn.style.color = windowsVisible ? 'white' : '#111827';
    await applyWindowsVisibilityOverlay();
    setMsg(windowsVisible ? 'Prozori istaknuti' : 'Prozori normalno');
    setTimeout(() => setMsg(''), 900);
  });
  document.getElementById('ifcSectionBoxToggle')?.addEventListener('click', () => setSectionBoxEnabled(!sectionBoxEnabled));
  document.getElementById('ifcSectionBoxReset')?.addEventListener('click', () => {
    initSectionBoxFromModel();
    if (sectionBoxEnabled) applySectionBoxClipping();
  });
  document.getElementById('ifcCopyRef')?.addEventListener('click', async () => {
    if (!lastPick) return;
    try {
      await navigator.clipboard.writeText(document.getElementById('ifcRef')?.textContent || '');
      setMsg('Kopirano');
      setTimeout(() => setMsg(''), 800);
    } catch (e) {
      setMsg('Ne mogu da kopiram (clipboard)');
      setTimeout(() => setMsg(''), 1200);
    }
  });
  document.getElementById('ifcCopyDims')?.addEventListener('click', async () => {
    if (!lastPick?.dims) return;
    const text = `${lastPick.dims.x.toFixed(3)} × ${lastPick.dims.y.toFixed(3)} × ${lastPick.dims.z.toFixed(3)} m`;
    try {
      await navigator.clipboard.writeText(text);
      setMsg('Dimenzije kopirane');
      setTimeout(() => setMsg(''), 900);
    } catch (e) {
      setMsg('Ne mogu da kopiram dimenzije');
      setTimeout(() => setMsg(''), 1200);
    }
  });
  document.getElementById('ifcCopyMeasure')?.addEventListener('click', async () => {
    if (!measureA || !measureB) return;
    const dx = (measureB.x - measureA.x);
    const dy = (measureB.y - measureA.y);
    const dz = (measureB.z - measureA.z);
    const d3 = Math.sqrt(dx * dx + dy * dy + dz * dz);
    const dAxis =
      measureAxis === 'x' ? Math.abs(dx) :
      measureAxis === 'y' ? Math.abs(dy) :
      measureAxis === 'z' ? Math.abs(dz) :
      d3;
    const axisLabel = measureAxis === '3d' ? '3D' : measureAxis.toUpperCase();
    const A = measureA.clone().add(modelOffset);
    const B = measureB.clone().add(modelOffset);
    const dxCm = dx * 100;
    const dyCm = dy * 100;
    const dzCm = dz * 100;
    const dAxisCm = dAxis * 100;
    const text =
      `A(${A.x.toFixed(3)}, ${A.y.toFixed(3)}, ${A.z.toFixed(3)}) ` +
      `B(${B.x.toFixed(3)}, ${B.y.toFixed(3)}, ${B.z.toFixed(3)}) ` +
      `dX=${dxCm.toFixed(1)}cm dY=${dyCm.toFixed(1)}cm dZ=${dzCm.toFixed(1)}cm ` +
      `D(${axisLabel})=${dAxisCm.toFixed(1)}cm`;
    try {
      await navigator.clipboard.writeText(text);
      setMsg('Merenje kopirano');
      setTimeout(() => setMsg(''), 900);
    } catch (e) {
      setMsg('Ne mogu da kopiram merenje');
      setTimeout(() => setMsg(''), 1200);
    }
  });
  document.getElementById('ifcMeasureClear')?.addEventListener('click', () => clearMeasurement());
  document.getElementById('ifcMeasureAxis')?.addEventListener('change', (e) => {
    const v = String(e?.target?.value || '3d').toLowerCase();
    measureAxis = (v === 'x' || v === 'y' || v === 'z') ? v : '3d';
    updateMeasureBox();
  });

  // Collapse + resize sidebar
  document.getElementById('ifcCollapseToggle')?.addEventListener('click', () => {
    ui.classList.toggle('ifc-collapsed');
  });
  (function initResizer() {
    const resizer = document.getElementById('ifcResizer');
    if (!resizer) return;
    let dragging = false;
    let startX = 0;
    let startW = 0;
    const onMove = (e) => {
      if (!dragging) return;
      const dx = (e.clientX - startX);
      const w = Math.max(260, Math.min(520, startW - dx));
      ui.style.width = `${w}px`;
    };
    const onUp = () => {
      dragging = false;
      document.removeEventListener('mousemove', onMove);
      document.removeEventListener('mouseup', onUp);
    };
    resizer.addEventListener('mousedown', (e) => {
      dragging = true;
      startX = e.clientX;
      startW = ui.getBoundingClientRect().width;
      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onUp);
    });
  })();

  document.getElementById('ifcHidePicked')?.addEventListener('click', async () => {
    await hidePickedElement();
  });

  document.getElementById('ifcHidePickedInline')?.addEventListener('click', async () => {
    await hidePickedElement();
  });

  document.getElementById('ifcClashClear')?.addEventListener('click', () => {
    clearClashMarkers();
    setMsg('Clash cleared');
    setTimeout(() => setMsg(''), 800);
  });
  document.getElementById('ifcClashExport')?.addEventListener('click', () => exportClashReport());
  document.getElementById('ifcClashRun')?.addEventListener('click', async () => {
    if (clashState.running) return;
    if (ifcModels.length < 2) {
      setMsg('Clash: potrebno je 2+ IFC modela');
      setTimeout(() => setMsg(''), 1200);
      return;
    }
    const selA = document.getElementById('ifcClashModelA');
    const selB = document.getElementById('ifcClashModelB');
    const modeEl = document.getElementById('ifcClashMode');
    const softMmEl = document.getElementById('ifcClashSoftMm');
    const ia = Number(selA?.value ?? 0);
    const ib = Number(selB?.value ?? 1);
    if (ia === ib) {
      setMsg('Clash: izaberi 2 različita modela');
      setTimeout(() => setMsg(''), 1200);
      return;
    }
    const modelA = ifcModels[ia];
    const modelB = ifcModels[ib];
    const mode = String(modeEl?.value || 'hard');
    const softMm = Math.max(1, Number(softMmEl?.value || 50));
    const softDeltaM = softMm / 1000.0;
    const precise = !!document.getElementById('ifcClashPrecise')?.checked;
    const includeFittings = !!document.getElementById('ifcClashIncludeFittings')?.checked;

    clearClashMarkers();
    clashState.running = true;
    setMsg('Clash: priprema…');

    try {
      const t0 = (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now();
      // reset stats
      clashStats.candidatesA = 0;
      clashStats.candidatesB = 0;
      clashStats.pairsTotal = 0;
      clashStats.pairsPruned = 0;
      clashStats.pairsIntersectAabb = 0;
      clashStats.narrowphaseTested = 0;
      clashStats.narrowphaseConfirmed = 0;
      clashStats.rawResults = 0;
      clashStats.groupedCount = 0;
      clashStats.ms = 0;

      const idsA = await getCandidateIdsForModel(modelA, { includeFittings });
      const idsB = await getCandidateIdsForModel(modelB, { includeFittings });
      const maxPerModel = 800; // v1 safety limit
      const listA = idsA.slice(0, maxPerModel);
      const listB = idsB.slice(0, maxPerModel);
      clashStats.candidatesA = listA.length;
      clashStats.candidatesB = listB.length;
      clashStats.pairsTotal = listA.length * listB.length;
      if (idsA.length > maxPerModel || idsB.length > maxPerModel) {
        setMsg(`Clash v1: limit ${maxPerModel}/model (A=${idsA.length}, B=${idsB.length})`);
      } else {
        setMsg(`Clash: A=${listA.length}, B=${listB.length}…`);
      }

      // Precompute AABBs for B (cache) to speed comparisons
      const boxesB = [];
      for (let i = 0; i < listB.length; i++) {
        if (i % 40 === 0) setMsg(`Clash: priprema B ${i + 1}/${listB.length}`);
        const b = await computeElementAABB(modelB, listB[i]);
        if (b) boxesB.push({ id: listB[i], box: b });
      }

      const results = [];
      for (let i = 0; i < listA.length; i++) {
        if (i % 25 === 0) setMsg(`Clash: sken A ${i + 1}/${listA.length} · found ${results.length}`);
        const aId = listA[i];
        const aBox0 = await computeElementAABB(modelA, aId);
        if (!aBox0) continue;
        const aBox = (mode === 'soft') ? inflateBox(aBox0, softDeltaM) : aBox0;

        for (const bb of boxesB) {
          const bBox0 = bb.box;
          const bBox = (mode === 'soft') ? inflateBox(bBox0, softDeltaM) : bBox0;
          if (!aBox.intersectsBox(bBox)) { clashStats.pairsPruned++; continue; }
          clashStats.pairsIntersectAabb++;

          // v2: narrowphase confirmation for hard clashes (reduces false positives).
          // For soft clashes we keep the AABB-based logic for now.
              if (precise && mode === 'hard') {
            clashStats.narrowphaseTested++;
            // Build lightweight subset meshes for the two elements and test intersection.
            let subA = null;
            let subB = null;
            try {
              subA = modelA.createSubset({ scene, ids: [aId], removePrevious: true, material: dimMat, customID: `clash_tmp_a_${aId}` });
              subB = modelB.createSubset({ scene, ids: [bb.id], removePrevious: true, material: dimMat, customID: `clash_tmp_b_${bb.id}` });
              subA.updateMatrixWorld(true);
              subB.updateMatrixWorld(true);
                  const ok = meshesIntersectBVH(subA, subB);
                  // ok === null => can't confirm (API mismatch / BVH build issue) -> keep AABB result (fail-open)
                  if (ok === false) continue;
                  if (ok === true) clashStats.narrowphaseConfirmed++;
            } catch (e) {
              // if precise fails, fallback to AABB behavior
            } finally {
              try { modelA.removeSubset(dimMat, `clash_tmp_a_${aId}`); } catch (e) {}
              try { modelB.removeSubset(dimMat, `clash_tmp_b_${bb.id}`); } catch (e) {}
            }
          }

          // Marker at intersection center (AABB-based)
          const c = intersectionCenter(aBox0, bBox0) || aBox0.getCenter(new THREE.Vector3()).lerp(bBox0.getCenter(new THREE.Vector3()), 0.5);
          const marker = createClashConnector(aBox0, bBox0);
          results.push({
            modelA,
            modelB,
            aId,
            bId: bb.id,
            point: c,
            marker,
            softMm: (mode === 'soft') ? softMm : null
          });
          // keep v1 bounded
          if (results.length >= 250) break;
        }
        if (results.length >= 250) break;
      }

      clashState.results = results;
      const groupTolMmEl = document.getElementById('ifcClashGroupTolMm');
      const groupTolMm = Math.max(1, Number(groupTolMmEl?.value || 300));
      clashState.grouped = groupClashResults(results, groupTolMm / 1000.0);
      clashStats.rawResults = results.length;
      clashStats.groupedCount = clashState.grouped.length;
      const t1 = (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now();
      clashStats.ms = Math.max(0, (t1 - t0));
      renderClashList();
      renderClashStats();
      setMsg(`Clash: gotovo · ${clashState.grouped.length} grupa (${results.length} parova)`);
      setTimeout(() => setMsg(''), 1400);
    } catch (e) {
      setMsg(`Clash error: ${e?.message || e}`);
      setTimeout(() => setMsg(''), 2400);
    } finally {
      clashState.running = false;
    }
  });

  storeyIsolateBtn?.addEventListener('click', () => {
    const v = storeySelect?.value || '';
    if (!v) return;
    isolateStorey(v);
  });
  storeyResetBtn?.addEventListener('click', () => resetStoreyIsolation());

  // Double-click focuses orbit target at clicked point (helps not getting "lost" while rotating)
  renderer.domElement.addEventListener('dblclick', (event) => {
    if (ifcModels.length === 0) return;
    const rect = renderer.domElement.getBoundingClientRect();
    mouse.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
    mouse.y = -(((event.clientY - rect.top) / rect.height) * 2 - 1);
    raycaster.setFromCamera(mouse, camera);
    const hits = raycaster.intersectObject(modelGroup, true);
    const hit = pickFirstVisibleHit(hits);
    if (!hit) return;
    focusAtPoint(hit.point);
    setMsg('Fokusirano');
    setTimeout(() => setMsg(''), 700);
  });

  // Shift + left drag pans (without needing right mouse button)
  renderer.domElement.addEventListener('pointerdown', (e) => {
    if (e.button !== 0) return;
    if (!e.shiftKey) return;
    if (panEnabled) return; // already mapped to left button
    controls.mouseButtons.LEFT = THREE.MOUSE.PAN;
  });
  renderer.domElement.addEventListener('pointerup', (e) => {
    if (e.button !== 0) return;
    if (panEnabled) return;
    controls.mouseButtons.LEFT = THREE.MOUSE.ROTATE;
  });

  function ensureSnapMarker() {
    if (snapMarker) return;
    const geom = new THREE.SphereGeometry(0.03, 12, 12);
    const mat = new THREE.MeshBasicMaterial({ color: 0x10b981 });
    snapMarker = new THREE.Mesh(geom, mat);
    snapMarker.visible = false;
    scene.add(snapMarker);
  }

  function getNearestVertexSnap(hit, clientX, clientY) {
    if (!snapEnabled) return null;
    if (!hit || !hit.object || !hit.object.geometry) return null;
    const faceIndex = hit.faceIndex ?? null;
    if (faceIndex === null) return null;
    const geom = hit.object.geometry;
    const posAttr = geom.attributes?.position;
    if (!posAttr) return null;

    const idxAttr = geom.index;
    const tri = faceIndex * 3;
    let i0, i1, i2;
    if (idxAttr) {
      i0 = idxAttr.getX(tri);
      i1 = idxAttr.getX(tri + 1);
      i2 = idxAttr.getX(tri + 2);
    } else {
      i0 = tri;
      i1 = tri + 1;
      i2 = tri + 2;
    }

    const v0 = new THREE.Vector3().fromBufferAttribute(posAttr, i0);
    const v1 = new THREE.Vector3().fromBufferAttribute(posAttr, i1);
    const v2 = new THREE.Vector3().fromBufferAttribute(posAttr, i2);

    // local -> world
    hit.object.updateMatrixWorld?.(true);
    v0.applyMatrix4(hit.object.matrixWorld);
    v1.applyMatrix4(hit.object.matrixWorld);
    v2.applyMatrix4(hit.object.matrixWorld);

    const rect = renderer.domElement.getBoundingClientRect();
    const mx = clientX - rect.left;
    const my = clientY - rect.top;
    const w = rect.width || 1;
    const h = rect.height || 1;

    const ray = raycaster.ray;
    const distHit = Number(hit.distance || 0);
    const fovRad = (camera.fov * Math.PI) / 180;
    // ~meters per pixel at hit depth (vertical)
    const metersPerPixel = (2 * Math.tan(fovRad / 2) * distHit) / h;
    const maxDistWorld = Math.max(0.004, metersPerPixel * snapThresholdPx);

    const candidates = [v0, v1, v2];
    let best = null;
    let bestRayD = Infinity;
    let bestPx = Infinity;
    for (const v of candidates) {
      const rayD = ray.distanceToPoint(v);
      const p = v.clone().project(camera);
      const sx = (p.x * 0.5 + 0.5) * w;
      const sy = (-p.y * 0.5 + 0.5) * h;
      const px = Math.hypot(sx - mx, sy - my);
      if (rayD < bestRayD) {
        bestRayD = rayD;
        bestPx = px;
        best = v;
      }
    }
    // Primary: vertex closest to camera ray in 3D (stable on oblique faces)
    if (best && bestRayD <= maxDistWorld) {
      return { point: best, px: bestPx, rayD: bestRayD };
    }
    // Fallback: screen-space only (tighter px) if 3D test misses
    let best2 = null;
    let bestD2 = Infinity;
    for (const v of candidates) {
      const p = v.clone().project(camera);
      const sx = (p.x * 0.5 + 0.5) * w;
      const sy = (-p.y * 0.5 + 0.5) * h;
      const d = Math.hypot(sx - mx, sy - my);
      if (d < bestD2) { bestD2 = d; best2 = v; }
    }
    if (best2 && bestD2 <= snapThresholdPx - 2) {
      return { point: best2, px: bestD2, rayD: null };
    }
    return null;
  }

  // GAP hover: distance from cursor ray to nearest element hit (first intersection)
  renderer.domElement.addEventListener('mousemove', (event) => {
    if (!gapEnabled) return;
    if (ifcModels.length === 0) return;
    const rect = renderer.domElement.getBoundingClientRect();
    mouse.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
    mouse.y = -(((event.clientY - rect.top) / rect.height) * 2 - 1);
    raycaster.setFromCamera(mouse, camera);
    const targetObj = (measureLockedExpressId && measureLockSubset) ? measureLockSubset : modelGroup;
    const hits = raycaster.intersectObject(targetObj, true);
    const hit = pickFirstVisibleHit(hits);
    if (!hit) {
      lastHover = null;
      setMsg('GAP: —');
      return;
    }
    const hitModel = getModelFromObject(hit?.object) || ifcModels[0] || null;
    const expressId = (targetObj === modelGroup) ? getExpressIdFromHit(hit) : measureLockedExpressId;
    let ifcType = '-';
    try { if (expressId && hitModel) ifcType = hitModel.getIfcType(expressId) || '-'; } catch (e) {}
    const snap = getNearestVertexSnap(hit, event.clientX, event.clientY);
    const pPoint = snap?.point ? snap.point.clone() : hit.point.clone();
    lastHover = { point: pPoint, distance: Number(hit.distance || 0), ts: Date.now(), expressId: expressId || undefined, ifcType, snapType: snap ? 'VERTEX' : undefined };
    ensureSnapMarker();
    if (snapMarker) {
      snapMarker.visible = !!snap;
      if (snap) snapMarker.position.copy(pPoint);
    }
    const lockTxt = measureLockedExpressId ? ` · LOCK #${measureLockedExpressId}` : '';
    const elTxt = expressId ? ` · #${expressId} ${ifcType}` : '';
    const snapTxt = snap ? ` · SNAP: VERTEX` : '';
    setMsg(`GAP: ${lastHover.distance.toFixed(3)} m${elTxt}${lockTxt}${snapTxt}`);
  });

  renderer.domElement.addEventListener('click', async (event) => {
    if (ifcModels.length === 0) return;
    const mySeq = ++pickSeq;
    const rect = renderer.domElement.getBoundingClientRect();
    mouse.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
    mouse.y = -(((event.clientY - rect.top) / rect.height) * 2 - 1);
    raycaster.setFromCamera(mouse, camera);
    const hits = raycaster.intersectObject(modelGroup, true);
    const hit = pickFirstVisibleHit(hits);
    if (!hit) return;
    const hitModel = getModelFromObject(hit?.object) || ifcModels[0] || null;
    if (!hitModel) return;

    // Measurement has priority when enabled
    if (measureEnabled) {
      // First click locks the element, next points snap only to that element
      if (!measureLockedExpressId) {
        const id = (lastHover && (Date.now() - (lastHover.ts || 0) < 1500) && lastHover.expressId)
          ? lastHover.expressId
          : getExpressIdFromHit(hit);
        if (id) {
          lockMeasurementToExpressId(id, hitModel);
          setMsg(`Merenje: LOCK #${id}`);
        }
      }

      // Snap to locked element if available; otherwise use hover/click
      let p = null;
      if (measureLockedExpressId && measureLockSubset) {
        const lockHits = raycaster.intersectObject(measureLockSubset, true);
        const lockHit = pickFirstVisibleHit(lockHits);
        if (lockHit) p = lockHit.point.clone();
      }
      if (!p) {
        p = (lastHover && (Date.now() - (lastHover.ts || 0) < 1500) && lastHover.point)
          ? lastHover.point.clone()
          : hit.point.clone();
      }
      if (!measureA) {
        measureA = p;
        const m = new THREE.Mesh(new THREE.SphereGeometry(0.035, 16, 16), new THREE.MeshBasicMaterial({ color: 0x111827 }));
        m.position.copy(measureA);
        scene.add(m);
        measureMarkerA = m;
      } else if (!measureB) {
        measureB = p;
        const m = new THREE.Mesh(new THREE.SphereGeometry(0.035, 16, 16), new THREE.MeshBasicMaterial({ color: 0x2563eb }));
        m.position.copy(measureB);
        scene.add(m);
        measureMarkerB = m;

        const pts = buildMeasurePolylinePoints(measureA, measureB);
        const geom = new THREE.BufferGeometry().setFromPoints(pts);
        const mat = new THREE.LineBasicMaterial({ color: 0x2563eb });
        measureLine = new THREE.Line(geom, mat);
        scene.add(measureLine);
      } else {
        // third click restarts
        clearMeasurement();
        measureA = p;
        const m = new THREE.Mesh(new THREE.SphereGeometry(0.035, 16, 16), new THREE.MeshBasicMaterial({ color: 0x111827 }));
        m.position.copy(measureA);
        scene.add(m);
        measureMarkerA = m;
      }
      updateMeasureBox();
      return;
    }

    if (!pickEnabled) return;
    const faceIndex = hit.faceIndex ?? null;
    const geom = hit.object?.geometry;
    if (faceIndex === null || !geom) return;

    const expressId = hitModel.getExpressId(geom, faceIndex);
    // Set immediately so UI updates fast; fill dims/properties async
    lastPick = { point: hit.point.clone(), expressId, ifcType: '-', dims: null, ifcModel: hitModel };
    updateRefBox();

    const ifcType = await Promise.resolve(hitModel.getIfcType(expressId));
    if (mySeq !== pickSeq) return; // user clicked another element
    lastPick.ifcType = ifcType || '-';
    updateRefBox();

    const dims = await computeElementDimensions(expressId);
    if (mySeq !== pickSeq) return;
    lastPick.dims = dims;
    updateRefBox();

    await highlightExpressId(expressId);
    if (mySeq !== pickSeq) return;
    await updateProps(expressId);
    if (mySeq !== pickSeq) return;

    // Update section plane position when enabled
    if (sectionEnabled) {
      const normal = new THREE.Vector3().subVectors(camera.position, lastPick.point).normalize();
      sectionPlane = new THREE.Plane().setFromNormalAndCoplanarPoint(normal, lastPick.point);
      renderer.clippingPlanes = [sectionPlane];
      if (sectionHelper) scene.remove(sectionHelper);
      sectionHelper = new THREE.PlaneHelper(sectionPlane, 5, 0x111827);
      scene.add(sectionHelper);
    }
  });

  // Build storey list once model is loaded
  try { await initStoreyList(); } catch (e) {}
  try { initSectionBoxFromModel(); } catch (e) {}
  try { await applyWindowsVisibilityOverlay(); } catch (e) {}
  try { ensureClashUI(); } catch (e) {}

  function onResize() {
    const w = container.clientWidth || window.innerWidth;
    const h = container.clientHeight || window.innerHeight;
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(w, h);
  }
  window.addEventListener('resize', onResize);

  function animate() {
    controls.update();
    renderer.render(scene, camera);
    requestAnimationFrame(animate);
  }
  animate();
};


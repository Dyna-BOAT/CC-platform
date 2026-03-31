// resources/js/app.js
import './bootstrap';
import Alpine from 'alpinejs';
import Precognition from 'laravel-precognition-alpine';
import { IfcViewerAPI } from 'web-ifc-viewer';
import { Box3, Vector3 } from 'three';
import './ifc-three-viewer';

window.Alpine = Alpine;
Alpine.plugin(Precognition);
Alpine.start();

// Ova funkcija može da prihvati path iz globalne varijable
window.initIfcViewer = async function (ifcPath) {
    const container = document.getElementById('viewer-container');
    if (!container) {
        console.error('viewer-container not found');
        return;
    }
    container.innerHTML = '';

    const viewer = new IfcViewerAPI({ container });
    // Force single-thread mode to avoid MT wasm/worker incompatibilities
    try { viewer.IFC.loader.ifcManager.useWebWorkers(false); } catch (e) {}
    // Must be awaited (async) to avoid race conditions
    // Use /wasm/ so it's isolated from other JS assets/CDN caching rules
    await viewer.IFC.setWasmPath('/wasm/');
    // viewer.IFC.setWasmPath('/wasm/web-ifc.wasm');
    viewer.grid.setGrid();
    viewer.axes.setAxes();
    // await viewer.IFC.loadIfcUrl(window.ifcFileUrl);
    // viewer.context.renderer.postProduction.active = true;

    try {
        const url = ifcPath || window.ifcFileUrl;
        if (!url) throw new Error('IFC URL not provided');

        // quick sanity check: if the file is not reachable, surface it
        try {
            const head = await fetch(url, { method: 'HEAD', credentials: 'same-origin' });
            if (!head.ok) throw new Error(`IFC file not reachable (HTTP ${head.status})`);
        } catch (e) {
            // Some servers/storage don't support HEAD; ignore and try normal load
        }

        const model = await viewer.IFC.loadIfcUrl(url, true);
        viewer.context.renderer.postProduction.active = true;
        console.log(`IFC fajl "${url}" učitan uspešno.`);

        // Diagnostics: ensure something is actually in the scene
        const models = (viewer?.context?.items?.ifcModels) || [];
        console.log('IFC models in context:', models.length);
        if (models.length > 0) {
            const first = models[0];
            try {
                first.visible = true;
                first.traverse((obj) => {
                    if (obj && obj.material) {
                        const mats = Array.isArray(obj.material) ? obj.material : [obj.material];
                        mats.forEach((m) => {
                            if (!m) return;
                            m.transparent = false;
                            m.opacity = 1;
                            m.depthWrite = true;
                            m.needsUpdate = true;
                        });
                    }
                });
            } catch (e) {}

            try {
                const box = new Box3().setFromObject(first);
                const size = new Vector3();
                box.getSize(size);
                console.log('IFC bbox size:', size);
                // If the model is extremely small/large or off-center, refit again after next frame
                setTimeout(() => {
                    try { viewer.context.fitToFrame(); } catch (e) {}
                }, 50);
                setTimeout(() => {
                    try { viewer.context.fitToFrame(); } catch (e) {}
                }, 300);
            } catch (e) {}
        } else {
            console.warn('IFC loaded but no models attached to context.items.ifcModels');
        }
    } catch (err) {
        console.error('Greška pri učitavanju IFC fajla:', err);
    }
};

// Ako postoji globalna varijabla sa path-om, pozovi odmah
// document.addEventListener('DOMContentLoaded', () => {
//     if (window.IFC_FILE_PATH) {
//         window.initIfcViewer(window.IFC_FILE_PATH);
//     }
// });
document.addEventListener('DOMContentLoaded', () => {
    if(window.ifcFileUrl){
        window.initIfcViewer(window.ifcFileUrl);
    }
});
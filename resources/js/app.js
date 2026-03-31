// resources/js/app.js
import './bootstrap';
import Alpine from 'alpinejs';
import Precognition from 'laravel-precognition-alpine';
import { IfcViewerAPI } from 'web-ifc-viewer';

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
    viewer.IFC.setWasmPath('/js/');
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

        // Fit-to-frame is crucial: models can be far from origin / huge scale
        await viewer.IFC.loadIfcUrl(url, true);
        viewer.context.renderer.postProduction.active = true;
        console.log(`IFC fajl "${url}" učitan uspešno.`);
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
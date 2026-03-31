import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { IFCLoader } from 'web-ifc-three/IFCLoader.js';

function fitCameraToObject(camera, controls, object, offset = 1.25) {
  const box = new THREE.Box3().setFromObject(object);
  const size = box.getSize(new THREE.Vector3());
  const center = box.getCenter(new THREE.Vector3());

  const maxDim = Math.max(size.x, size.y, size.z);
  const fov = (camera.fov * Math.PI) / 180;
  let cameraZ = Math.abs((maxDim / 2) / Math.tan(fov / 2));
  cameraZ *= offset;

  camera.position.set(center.x, center.y + maxDim * 0.25, center.z + cameraZ);
  camera.near = Math.max(0.1, maxDim / 1000);
  camera.far = Math.max(2000, cameraZ * 10);
  camera.updateProjectionMatrix();

  controls.target.copy(center);
  controls.update();
}

window.initIfcThreeViewer = async function initIfcThreeViewer(ifcUrl) {
  const container = document.getElementById('viewer-container');
  if (!container) {
    console.error('viewer-container not found');
    return;
  }

  container.innerHTML = '';

  const scene = new THREE.Scene();
  scene.background = new THREE.Color(0xf6f7f9);

  const width = container.clientWidth || window.innerWidth;
  const height = container.clientHeight || window.innerHeight;

  const camera = new THREE.PerspectiveCamera(60, width / height, 0.1, 5000);
  camera.position.set(8, 8, 8);

  const renderer = new THREE.WebGLRenderer({ antialias: true });
  renderer.setPixelRatio(window.devicePixelRatio || 1);
  renderer.setSize(width, height);
  // Color management differs across three versions; keep defaults for compatibility.
  container.appendChild(renderer.domElement);

  const controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.05;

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
  // Point directly to wasm file to avoid any path resolution/MT selection issues
  loader.ifcManager.setWasmPath('/wasm/web-ifc.wasm');

  if (!ifcUrl) {
    console.error('IFC URL not provided');
    return;
  }

  let ifcModel = null;
  try {
    ifcModel = await loader.loadAsync(ifcUrl);
    scene.add(ifcModel);
    fitCameraToObject(camera, controls, ifcModel);
    console.log(`IFC loaded (threejs): ${ifcUrl}`);
  } catch (err) {
    console.error('Error loading IFC (threejs):', err);
  }

  function onResize() {
    const w = container.clientWidth || window.innerWidth;
    const h = container.clientHeight || window.innerHeight;
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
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


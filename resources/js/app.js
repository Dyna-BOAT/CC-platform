// resources/js/app.js
import './bootstrap';
import Alpine from 'alpinejs';
import Precognition from 'laravel-precognition-alpine';
import './ifc-three-viewer';

window.Alpine = Alpine;
Alpine.plugin(Precognition);
Alpine.start();
// Halaman login back-office (/admin/login). Seluruh back-office lain (bisnis, CMS, chat)
// memakai Inertia + Vue di resources/js/inertia.
import Alpine from 'alpinejs';
import { toggleTheme, watchSystemTheme } from './theme';
import { installErrorBeacon } from './error-beacon';

installErrorBeacon();

window.toggleTheme = toggleTheme;
window.Alpine = Alpine;

watchSystemTheme();
Alpine.start();

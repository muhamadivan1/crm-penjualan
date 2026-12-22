/**
 * Titik masuk MODE DEMO (artefak tanpa server).
 * Memakai halaman, komponen, dan layout yang SAMA dengan aplikasi asli;
 * yang diganti hanya "server"-nya (lihat install.ts & server.ts).
 *
 * Build: npm run build:demo  ->  demo/dist/index.html (satu file)
 */
import '../../css/app.css';

import AppLayout from '@/layouts/AppLayout.vue';
import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from 'ziggy-js';
import DemoBar from './DemoBar.vue';
import { demoClient, initialPage, interceptDownloads } from './install';

const pages = import.meta.glob<DefineComponent>('../pages/**/*.vue', { eager: true });

interceptDownloads((text) => window.dispatchEvent(new CustomEvent('demo:toast', { detail: text })));

createInertiaApp({
    page: initialPage(),
    http: demoClient,
    title: (title) => (title ? `${title} · CRM Penjualan (demo)` : 'CRM Penjualan (demo)'),
    resolve: (name) => {
        const page = pages[`../pages/${name}.vue`];
        if (!name.startsWith('Auth/') && !name.endsWith('/Print')) page.default.layout ??= AppLayout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => [h(App, props), h(DemoBar)] })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: { color: '#4f46e5' },
});

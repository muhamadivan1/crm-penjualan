import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from 'ziggy-js';
import AppLayout from './layouts/AppLayout.vue';

const appName = import.meta.env.VITE_APP_NAME || 'CRM Penjualan';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    // Setiap halaman di resources/js/pages di-load terpisah (code splitting)
    resolve: async (name) => {
        const pages = import.meta.glob<DefineComponent>('./pages/**/*.vue');
        const page = await pages[`./pages/${name}.vue`]();
        // Layout aplikasi untuk semua halaman kecuali halaman Auth (login)
        if (!name.startsWith('Auth/') && !name.endsWith('/Print')) page.default.layout ??= AppLayout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: { color: '#4f46e5' },
});

import { route as routeFn } from 'ziggy-js';

// Agar `route()` dikenali di template Vue (disediakan plugin ZiggyVue)
declare module 'vue' {
    interface ComponentCustomProperties {
        route: typeof routeFn;
    }
}

export {};

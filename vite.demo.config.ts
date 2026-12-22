import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import { viteSingleFile } from 'vite-plugin-singlefile';

/**
 * Build MODE DEMO menjadi SATU file HTML mandiri (untuk artefak / hosting statis).
 * Tidak butuh PHP maupun MySQL: request Inertia dijawab di browser.
 */
export default defineConfig({
    root: 'demo',
    plugins: [vue(), tailwindcss(), viteSingleFile()],
    resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
    build: { outDir: 'dist', emptyOutDir: true },
});

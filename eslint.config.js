import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import vue from 'eslint-plugin-vue';
import tseslint from 'typescript-eslint';

export default tseslint.config(
    { ignores: ['vendor', 'node_modules', 'public', 'bootstrap/ssr', 'resources/js/ziggy.js', 'resources/js/demo/ziggy.js', 'demo/dist', 'playwright-report', 'test-results'] },
    js.configs.recommended,
    ...tseslint.configs.recommended,
    ...vue.configs['flat/recommended'],
    {
        files: ['**/*.vue'],
        languageOptions: { parserOptions: { parser: tseslint.parser } },
    },
    {
        rules: {
            'vue/multi-word-component-names': 'off', // nama halaman Inertia seperti Index.vue, Show.vue
            'vue/no-v-html': 'off',
            'vue/prop-name-casing': 'off', // props Inertia datang dari Laravel dalam snake_case (activity_types, lost_reasons)
            'vue/require-default-prop': 'off',
            'no-undef': 'off', // TypeScript sudah memeriksa variabel global (disarankan typescript-eslint)
        },
    },
    prettier,
);

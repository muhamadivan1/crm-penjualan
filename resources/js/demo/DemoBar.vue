<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { FlaskConical, RotateCcw } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';
import { loginAs, resetDemo } from './install';

/**
 * Panel kecil khusus mode demo: ganti peran sekali klik dan reset data.
 * Tidak ada di aplikasi produksi.
 */
const open = ref(true);
const roles = [
    { label: 'Manajer', email: 'manager@crm.test' },
    { label: 'Sales', email: 'sales@crm.test' },
    { label: 'Sales 2', email: 'maya@crm.test' },
];
const switchTo = (email: string) => {
    loginAs(email);
    router.visit(route('dashboard'));
};
const reset = () => {
    resetDemo();
    router.visit(route('login'));
};
</script>

<template>
    <div class="fixed bottom-4 left-4 z-50 w-[14.5rem] max-w-[calc(100vw-2rem)] rounded-xl bg-ink/95 text-xs text-slate-200 shadow-xl backdrop-blur">
        <button v-if="!open" type="button" class="flex items-center gap-1.5 px-3 py-2 font-medium" @click="open = true">
            <FlaskConical class="h-4 w-4 text-brand-500" /> Mode demo
        </button>
        <div v-else class="p-3">
            <div class="flex items-center justify-between gap-6">
                <p class="flex items-center gap-1.5 font-semibold text-white"><FlaskConical class="h-4 w-4 text-brand-500" /> Mode demo</p>
                <button type="button" class="text-slate-400 hover:text-white" aria-label="Kecilkan" @click="open = false">–</button>
            </div>
            <p class="mt-1 text-slate-400">Data contoh, tersimpan di browser Anda saja.</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <button
                    v-for="r in roles"
                    :key="r.email"
                    type="button"
                    class="rounded-full bg-white/10 px-2.5 py-1 font-medium text-white hover:bg-brand-600"
                    @click="switchTo(r.email)"
                >
                    {{ r.label }}
                </button>
                <button type="button" class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-slate-400 hover:text-white" @click="reset">
                    <RotateCcw class="h-3.5 w-3.5" /> Reset
                </button>
            </div>
        </div>
    </div>
</template>

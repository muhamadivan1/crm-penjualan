<script setup lang="ts">
import type { PageLink } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{ links: PageLink[]; from: number | null; to: number | null; total: number }>();

// Label dari Laravel bisa berupa "&laquo; Sebelumnya"
const clean = (label: string) => label.replace('&laquo;', '‹').replace('&raquo;', '›');
</script>

<template>
    <nav v-if="total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3 text-sm" aria-label="Halaman">
        <p class="text-slate-500">{{ from }}–{{ to }} dari {{ total }}</p>
        <div v-if="links.length > 3" class="flex flex-wrap gap-1">
            <template v-for="(link, i) in links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="rounded-md px-2.5 py-1"
                    :class="link.active ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                    >{{ clean(link.label) }}</Link
                >
                <span v-else class="px-2.5 py-1 text-slate-300">{{ clean(link.label) }}</span>
            </template>
        </div>
    </nav>
</template>

<script setup lang="ts">
// flush = tanpa padding (untuk tabel yang menempel ke tepi kartu)
defineProps<{ title?: string; flush?: boolean }>();
</script>

<template>
    <section class="min-w-0 rounded-xl border border-slate-200 bg-white shadow-xs">
        <header v-if="title || $slots.action" class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
            <h2 class="text-sm font-semibold">{{ title }}</h2>
            <slot name="action" />
        </header>
        <div :class="flush ? '' : 'p-5'"><slot /></div>
    </section>
</template>

<script setup lang="ts">
/** Judul halaman + keterangan singkat + tombol aksi di kanan. */
defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <slot name="before" />
            <h1 class="text-xl font-semibold text-ink">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 text-sm text-slate-500">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap gap-2"><slot /></div>
    </div>
</template>

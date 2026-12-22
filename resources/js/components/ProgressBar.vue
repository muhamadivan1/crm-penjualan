<script setup lang="ts">
import { computed } from 'vue';

/** Bar pencapaian target. Lebih dari 100% tetap penuh tapi berwarna hijau tua. */
const props = defineProps<{ value: number | null; label?: string }>();

const width = computed(() => `${Math.min(100, Math.max(0, props.value ?? 0))}%`);
const tone = computed(() => {
    const v = props.value ?? 0;
    return v >= 100 ? 'bg-emerald-600' : v >= 70 ? 'bg-brand-600' : v >= 40 ? 'bg-amber-500' : 'bg-rose-500';
});
</script>

<template>
    <div
        class="h-2 w-full overflow-hidden rounded-full bg-slate-100"
        role="progressbar"
        :aria-valuenow="Math.round(value ?? 0)"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label ?? 'Pencapaian target'"
    >
        <div class="h-full rounded-full transition-all" :class="tone" :style="{ width }" />
    </div>
</template>

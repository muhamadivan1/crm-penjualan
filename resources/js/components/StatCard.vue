<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ label: string; value: string | number | null; hint?: string; tone?: 'default' | 'danger' | 'warning' | 'success'; href?: string }>();

const tones = { default: 'text-ink', danger: 'text-red-600', warning: 'text-amber-600', success: 'text-emerald-600' };
</script>

<template>
    <component :is="href ? Link : 'div'" :href="href" class="block rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-slate-300">
        <p class="text-xs font-medium text-slate-500">{{ label }}</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums" :class="tones[tone ?? 'default']">{{ value ?? '-' }}</p>
        <p v-if="hint" class="mt-0.5 text-xs text-slate-500">{{ hint }}</p>
    </component>
</template>

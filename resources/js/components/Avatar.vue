<script setup lang="ts">
import { initials } from '@/lib/format';

withDefaults(defineProps<{ name: string; size?: 'sm' | 'md'; staff?: boolean }>(), { size: 'md', staff: false });
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center justify-center rounded-full font-semibold"
        :class="[size === 'sm' ? 'h-7 w-7 text-[11px]' : 'h-9 w-9 text-xs', staff ? 'bg-brand-600 text-white' : 'bg-slate-200 text-slate-700']"
        aria-hidden="true"
    >
        {{ initials(name) }}
    </span>
</template>

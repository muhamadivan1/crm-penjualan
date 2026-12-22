<script setup lang="ts">
import { Inbox } from 'lucide-vue-next';

defineProps<{ title: string; text?: string }>();
</script>

<template>
    <div class="flex flex-col items-center px-6 py-12 text-center">
        <Inbox class="h-8 w-8 text-slate-300" aria-hidden="true" />
        <p class="mt-3 font-medium text-slate-700">{{ title }}</p>
        <p v-if="text" class="mt-1 text-sm text-slate-500">{{ text }}</p>
        <div v-if="$slots.default" class="mt-4"><slot /></div>
    </div>
</template>

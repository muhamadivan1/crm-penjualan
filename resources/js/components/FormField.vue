<script setup lang="ts">
/** Label + slot input + pesan error, agar semua form seragam dan aksesibel. */
defineProps<{ label: string; for: string; error?: string; hint?: string }>();
</script>

<template>
    <div class="space-y-1.5">
        <label :for="$props.for" class="block text-sm font-medium text-slate-700">{{ label }}</label>
        <slot />
        <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
        <p v-else-if="hint" class="text-xs text-slate-500">{{ hint }}</p>
    </div>
</template>

<script setup lang="ts">
import { X } from 'lucide-vue-next';
import { onBeforeUnmount, watch } from 'vue';

const props = defineProps<{ show: boolean; title: string; wide?: boolean }>();
const emit = defineEmits<{ close: [] }>();

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') emit('close');
}
watch(
    () => props.show,
    (open) => (open ? window.addEventListener('keydown', onKey) : window.removeEventListener('keydown', onKey)),
);
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div v-if="show" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/40 p-4 pt-[10vh]" @click.self="emit('close')">
            <div role="dialog" aria-modal="true" :aria-label="title" class="w-full rounded-xl bg-white shadow-xl" :class="wide ? 'max-w-2xl' : 'max-w-lg'">
                <header class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                    <h2 class="font-semibold">{{ title }}</h2>
                    <button type="button" class="rounded p-1 text-slate-500 hover:bg-slate-100" aria-label="Tutup" @click="emit('close')">
                        <X class="h-4 w-4" />
                    </button>
                </header>
                <div class="p-5"><slot /></div>
            </div>
        </div>
    </Teleport>
</template>

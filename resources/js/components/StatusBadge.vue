<script setup lang="ts">
import { computed } from 'vue';

/**
 * Badge status untuk tahap deal dan status penawaran.
 * Warna dipilih dari nilai status agar konsisten di semua halaman.
 */
const props = defineProps<{ status: string; label: string }>();

const tones: Record<string, string> = {
    // Tahap deal
    prospecting: 'bg-slate-100 text-slate-700 ring-slate-200',
    qualification: 'bg-sky-50 text-sky-700 ring-sky-200',
    proposal: 'bg-violet-50 text-violet-700 ring-violet-200',
    negotiation: 'bg-amber-50 text-amber-800 ring-amber-200',
    won: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    lost: 'bg-rose-50 text-rose-700 ring-rose-200',
    // Status penawaran
    draft: 'bg-slate-100 text-slate-700 ring-slate-200',
    pending_approval: 'bg-amber-50 text-amber-800 ring-amber-200',
    approved: 'bg-blue-50 text-blue-700 ring-blue-200',
    sent: 'bg-violet-50 text-violet-700 ring-violet-200',
    accepted: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    rejected: 'bg-rose-50 text-rose-700 ring-rose-200',
    expired: 'bg-slate-50 text-slate-500 ring-slate-200',
    cancelled: 'bg-slate-50 text-slate-500 ring-slate-200 line-through',
};

const classes = computed(() => tones[props.status] ?? tones.draft);
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset"
        :class="classes"
        :data-status="status"
    >
        {{ label }}
    </span>
</template>

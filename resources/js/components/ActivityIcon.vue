<script setup lang="ts">
import type { ActivityType } from '@/types';
import { CalendarClock, CheckSquare, Mail, Phone } from 'lucide-vue-next';

/** Ikon bulat per jenis aktivitas (telepon, pertemuan, email, tugas). */
const props = defineProps<{ type: ActivityType; done?: boolean; overdue?: boolean }>();

const icons = { call: Phone, meeting: CalendarClock, email: Mail, task: CheckSquare };
</script>

<template>
    <span
        class="grid h-8 w-8 shrink-0 place-items-center rounded-full"
        :class="props.done ? 'bg-emerald-50 text-emerald-600' : props.overdue ? 'bg-rose-50 text-rose-600' : 'bg-brand-50 text-brand-600'"
        aria-hidden="true"
    >
        <component :is="icons[props.type]" class="h-4 w-4" />
    </span>
</template>

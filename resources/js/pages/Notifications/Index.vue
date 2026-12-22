<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import { timeAgo } from '@/lib/format';
import type { Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, Clock, Send, ShieldAlert, Trophy, Undo2, UserRoundPlus } from 'lucide-vue-next';
import { route } from 'ziggy-js';

interface NotificationRow {
    id: string;
    read: boolean;
    created_at: string;
    data: { kind: string; title: string; message: string };
}

defineProps<{ notifications: Paginated<NotificationRow> }>();

// Ikon per jenis notifikasi (lihat InventoryNotification di backend)
const icons: Record<string, unknown> = {
    deal_assigned: UserRoundPlus,
    deal_won: Trophy,
    quotation_pending: ShieldAlert,
    quotation_approved: CheckCircle2,
    quotation_returned: Undo2,
    quotation_expired: Clock,
    activity_overdue: AlertTriangle,
};
</script>

<template>
    <Head title="Notifikasi" />
    <div class="mb-6 flex items-end justify-between gap-4">
        <h1 class="text-xl font-semibold">Notifikasi</h1>
        <button type="button" class="btn-secondary" @click="router.post(route('notifications.read-all'), {}, { preserveScroll: true })">
            Tandai semua dibaca
        </button>
    </div>
    <Card flush>
        <ul v-if="notifications.data.length" class="divide-y divide-slate-100">
            <li v-for="n in notifications.data" :key="n.id">
                <Link :href="route('notifications.open', n.id)" class="flex gap-3 px-5 py-4 hover:bg-slate-50">
                    <component
                        :is="icons[n.data.kind] ?? Send"
                        class="mt-0.5 h-4 w-4 shrink-0"
                        :class="['activity_overdue', 'quotation_expired', 'quotation_returned'].includes(n.data.kind) ? 'text-amber-500' : 'text-brand-600'"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm" :class="n.read ? 'text-slate-600' : 'font-medium text-ink'">{{ n.data.title }}</span>
                        <span class="block text-sm text-slate-500">{{ n.data.message }}</span>
                    </span>
                    <span class="flex flex-col items-end gap-1 text-xs whitespace-nowrap text-slate-400">
                        {{ timeAgo(n.created_at) }}
                        <span v-if="!n.read" class="h-2 w-2 rounded-full bg-brand-600" aria-label="Belum dibaca" />
                    </span>
                </Link>
            </li>
        </ul>
        <EmptyState v-else title="Belum ada notifikasi" />
        <Pagination :links="notifications.links" :from="notifications.from" :to="notifications.to" :total="notifications.total" />
    </Card>
</template>

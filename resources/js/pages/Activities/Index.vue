<script setup lang="ts">
import ActivityFormModal from '@/components/ActivityFormModal.vue';
import ActivityList from '@/components/ActivityList.vue';
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import type { ActivityRow, Option, OwnerOption, Paginated, Ref, SharedProps } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { CalendarPlus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

type Tab = 'overdue' | 'today' | 'upcoming' | 'done';

const props = defineProps<{
    activities: Paginated<ActivityRow>;
    counts: Record<'overdue' | 'today' | 'upcoming', number>;
    filters: { tab: Tab; owner: number };
    owners: OwnerOption[];
    activity_types: Option[];
    customers: Ref[];
}>();

const user = computed(() => usePage<SharedProps>().props.auth.user!);
const tabs: { value: Tab; label: string }[] = [
    { value: 'overdue', label: 'Terlambat' },
    { value: 'today', label: 'Hari ini' },
    { value: 'upcoming', label: 'Mendatang' },
    { value: 'done', label: 'Selesai' },
];
const go = (tab: Tab, owner = props.filters.owner) =>
    router.get(route('activities.index'), { tab, owner: owner !== user.value.id ? owner : undefined }, { preserveState: true, replace: true });

const showCreate = ref(false);
const empty: Record<Tab, string> = {
    overdue: 'Mantap, tidak ada follow-up yang terlambat.',
    today: 'Tidak ada agenda hari ini.',
    upcoming: 'Belum ada agenda mendatang.',
    done: 'Belum ada aktivitas yang selesai.',
};
</script>

<template>
    <Head title="Aktivitas" />
    <PageHeader title="Aktivitas follow-up" subtitle="Telepon, pertemuan, email, dan tugas yang terjadwal.">
        <button class="btn-primary" @click="showCreate = true"><CalendarPlus class="h-4 w-4" /> Jadwalkan</button>
    </PageHeader>

    <Card flush>
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3">
            <nav class="flex gap-1" aria-label="Kelompok aktivitas">
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    class="flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm"
                    :class="filters.tab === t.value ? 'bg-brand-50 font-medium text-brand-700' : 'text-slate-600 hover:bg-slate-100'"
                    :aria-current="filters.tab === t.value ? 'page' : undefined"
                    @click="go(t.value)"
                >
                    {{ t.label }}
                    <span
                        v-if="t.value !== 'done' && counts[t.value]"
                        class="rounded-full px-1.5 text-xs"
                        :class="t.value === 'overdue' ? 'bg-rose-100 text-rose-700' : 'bg-slate-200 text-slate-700'"
                        >{{ counts[t.value] }}</span
                    >
                </button>
            </nav>
            <select
                v-if="owners.length"
                :value="filters.owner"
                class="ml-auto input w-auto"
                aria-label="Agenda milik"
                @change="go(filters.tab, Number(($event.target as HTMLSelectElement).value))"
            >
                <option v-for="o in owners" :key="o.id" :value="o.id">{{ o.id === user.id ? 'Agenda saya' : o.name }}</option>
            </select>
        </div>
        <ActivityList v-if="activities.data.length" :activities="activities.data" :types="activity_types" />
        <EmptyState v-else :title="empty[filters.tab]" />
        <Pagination :links="activities.links" :from="activities.from" :to="activities.to" :total="activities.total" />
    </Card>

    <ActivityFormModal :show="showCreate" :types="activity_types" :customers="customers" @close="showCreate = false" />
</template>

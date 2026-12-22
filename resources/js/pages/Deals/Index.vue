<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatRupiah } from '@/lib/format';
import type { DealRow, OwnerOption, Paginated, SharedProps, StageOption } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Columns3, Plus, Search } from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    deals: Paginated<DealRow>;
    filters: { stage: string; owner: number | null; q: string };
    stages: StageOption[];
    owners: OwnerOption[];
}>();

const isManager = computed(() => usePage<SharedProps>().props.auth.user!.role === 'manager');
const f = reactive({ ...props.filters });
const apply = () =>
    router.get(route('deals.index'), { stage: f.stage, owner: f.owner || undefined, q: f.q || undefined }, { preserveState: true, replace: true });
const tabs = computed(() => [
    { value: 'open', label: 'Berjalan' },
    ...props.stages.filter((s) => s.value === 'won' || s.value === 'lost'),
    { value: 'all', label: 'Semua' },
]);
</script>

<template>
    <Head title="Deal" />
    <PageHeader title="Deal" subtitle="Semua peluang penjualan, termasuk yang sudah menang atau kalah.">
        <Link :href="route('deals.board')" class="btn-secondary"><Columns3 class="h-4 w-4" /> Papan</Link>
        <Link :href="route('deals.create')" class="btn-primary"><Plus class="h-4 w-4" /> Deal baru</Link>
    </PageHeader>

    <Card flush>
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3">
            <nav class="flex gap-1" aria-label="Filter tahap">
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    class="rounded-md px-3 py-1.5 text-sm"
                    :class="f.stage === t.value ? 'bg-brand-50 font-medium text-brand-700' : 'text-slate-600 hover:bg-slate-100'"
                    @click="((f.stage = t.value), apply())"
                >
                    {{ t.label }}
                </button>
            </nav>
            <form class="ml-auto flex flex-wrap gap-2" @submit.prevent="apply">
                <select v-if="isManager" v-model="f.owner" class="input w-auto" aria-label="Filter sales" @change="apply">
                    <option :value="null">Semua sales</option>
                    <option v-for="o in owners" :key="o.id" :value="o.id">{{ o.name }}</option>
                </select>
                <div class="relative">
                    <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                    <input v-model="f.q" class="input pl-9" placeholder="Cari deal / pelanggan" aria-label="Cari deal" />
                </div>
            </form>
        </div>

        <div v-if="deals.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Deal</th>
                        <th>Pelanggan</th>
                        <th>Tahap</th>
                        <th class="text-right">Nilai</th>
                        <th>Closing</th>
                        <th v-if="isManager">Sales</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="d in deals.data" :key="d.id" class="hover:bg-slate-50">
                        <td>
                            <Link :href="route('deals.show', d.id)" class="font-medium text-ink hover:text-brand-600">{{ d.title }}</Link>
                            <span class="block text-xs text-slate-500">{{ d.number }}</span>
                        </td>
                        <td>
                            <Link :href="route('customers.show', d.customer.id)" class="hover:text-brand-600">{{ d.customer.name }}</Link>
                        </td>
                        <td><StatusBadge :status="d.stage" :label="d.stage_label" /></td>
                        <td class="text-right tabular-nums">{{ formatRupiah(d.amount) }}</td>
                        <td :class="d.is_stale ? 'text-rose-600' : 'text-slate-600'">
                            {{ d.closed_at ? formatDate(d.closed_at) : formatDate(d.expected_close_date) }}
                            <span v-if="d.is_stale" class="block text-xs">lewat perkiraan</span>
                        </td>
                        <td v-if="isManager" class="text-slate-600">{{ d.owner.name }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Tidak ada deal" text="Ubah filter atau buat deal baru." />
        <Pagination :links="deals.links" :from="deals.from" :to="deals.to" :total="deals.total" />
    </Card>
</template>

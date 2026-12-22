<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatPercent, formatRupiah } from '@/lib/format';
import type { Option, Paginated, QuotationRow } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { reactive } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{ quotations: Paginated<QuotationRow>; filters: { status: string | null; q: string }; statuses: Option[] }>();

const f = reactive({ ...props.filters });
const apply = () => router.get(route('quotations.index'), { status: f.status || undefined, q: f.q || undefined }, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Penawaran" />
    <PageHeader title="Penawaran harga" subtitle="Penawaran dibuat dari halaman deal. Diskon besar menunggu persetujuan manajer." />

    <Card flush>
        <form class="flex flex-wrap gap-2 border-b border-slate-100 p-3" @submit.prevent="apply">
            <div class="relative min-w-56 flex-1 sm:max-w-xs">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="f.q" class="input pl-9" placeholder="Nomor atau pelanggan" aria-label="Cari penawaran" />
            </div>
            <select v-model="f.status" class="input w-auto" aria-label="Filter status" @change="apply">
                <option :value="null">Semua status</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
        </form>
        <div v-if="quotations.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Pelanggan / deal</th>
                        <th>Status</th>
                        <th class="text-right">Diskon maks.</th>
                        <th class="text-right">Total</th>
                        <th>Berlaku s.d.</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="q in quotations.data" :key="q.id" class="hover:bg-slate-50">
                        <td>
                            <Link :href="route('quotations.show', q.id)" class="font-medium text-ink hover:text-brand-600">{{ q.number }}</Link>
                            <span class="block text-xs text-slate-500">{{ q.creator }}</span>
                        </td>
                        <td>
                            {{ q.customer.name }}
                            <Link :href="route('deals.show', q.deal.id)" class="block text-xs text-slate-500 hover:text-brand-600">{{ q.deal.title }}</Link>
                        </td>
                        <td><StatusBadge :status="q.status" :label="q.status_label" /></td>
                        <td class="text-right tabular-nums">{{ formatPercent(q.max_discount_percent) }}</td>
                        <td class="text-right font-medium tabular-nums">{{ formatRupiah(q.total) }}</td>
                        <td class="text-slate-600">{{ formatDate(q.valid_until) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Tidak ada penawaran" />
        <Pagination :links="quotations.links" :from="quotations.from" :to="quotations.to" :total="quotations.total" />
    </Card>
</template>

<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { formatRupiahShort } from '@/lib/format';
import type { Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search } from 'lucide-vue-next';
import { reactive } from 'vue';
import { route } from 'ziggy-js';

interface CustomerRow {
    id: number;
    code: string;
    name: string;
    industry: string | null;
    city: string | null;
    phone: string | null;
    is_active: boolean;
    owner: string;
    open_deals: number;
    open_amount: number;
}

const props = defineProps<{ customers: Paginated<CustomerRow>; filters: { q: string; mine: boolean; industry: string | null }; industries: string[] }>();

const f = reactive({ ...props.filters });
const apply = () =>
    router.get(
        route('customers.index'),
        { q: f.q || undefined, mine: f.mine ? 1 : undefined, industry: f.industry || undefined },
        { preserveState: true, replace: true },
    );
</script>

<template>
    <Head title="Pelanggan" />
    <PageHeader title="Pelanggan" subtitle="Direktori perusahaan. Cek di sini dulu sebelum mendekati calon pelanggan agar tidak dobel.">
        <Link :href="route('customers.create')" class="btn-primary"><Plus class="h-4 w-4" /> Pelanggan baru</Link>
    </PageHeader>

    <Card flush>
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3" @submit.prevent="apply">
            <div class="relative min-w-56 flex-1 sm:max-w-xs">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="f.q" class="input pl-9" placeholder="Nama, kode, atau kota" aria-label="Cari pelanggan" />
            </div>
            <select v-model="f.industry" class="input w-auto" aria-label="Filter industri" @change="apply">
                <option :value="null">Semua industri</option>
                <option v-for="i in industries" :key="i" :value="i">{{ i }}</option>
            </select>
            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input v-model="f.mine" type="checkbox" class="rounded border-slate-300" @change="apply" /> Hanya milik saya
            </label>
        </form>

        <div v-if="customers.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Pelanggan</th>
                        <th>Industri</th>
                        <th>Kota</th>
                        <th>Pemilik akun</th>
                        <th class="text-right">Deal berjalan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="c in customers.data" :key="c.id" class="hover:bg-slate-50" :class="c.is_active ? '' : 'opacity-60'">
                        <td>
                            <Link :href="route('customers.show', c.id)" class="font-medium text-ink hover:text-brand-600">{{ c.name }}</Link>
                            <span class="block text-xs text-slate-500">{{ c.code }}<template v-if="!c.is_active"> · nonaktif</template></span>
                        </td>
                        <td class="text-slate-600">{{ c.industry ?? '-' }}</td>
                        <td class="text-slate-600">{{ c.city ?? '-' }}</td>
                        <td class="text-slate-600">{{ c.owner }}</td>
                        <td class="text-right tabular-nums">
                            <template v-if="c.open_deals">{{ c.open_deals }} · {{ formatRupiahShort(c.open_amount) }}</template>
                            <span v-else class="text-slate-400">-</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Pelanggan tidak ditemukan" text="Coba kata kunci lain, atau tambahkan pelanggan baru." />
        <Pagination :links="customers.links" :from="customers.from" :to="customers.to" :total="customers.total" />
    </Card>
</template>

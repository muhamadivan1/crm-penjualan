<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { formatMonth, formatPercent, formatRupiah, formatRupiahShort } from '@/lib/format';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, CopyCheck } from 'lucide-vue-next';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    period: string;
    rows: { user_id: number; name: string; target: number; won: number; previous_target: number }[];
}>();

const form = useForm({ period: props.period, targets: props.rows.map((r) => ({ user_id: r.user_id, amount: r.target })) });

/** Geser bulan: "2026-12" + 1 -> "2027-01" */
function shift(months: number) {
    const [y, m] = props.period.split('-').map(Number);
    const d = new Date(Date.UTC(y, m - 1 + months, 1));
    router.get(route('targets.index'), { period: `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}` });
}
const copyPrevious = () => props.rows.forEach((r, i) => (form.targets[i].amount = r.previous_target));
const total = computed(() => form.targets.reduce((s, t) => s + (t.amount || 0), 0));
// Error per baris ("targets.0.amount") dibaca sebagai peta biasa
const errors = computed(() => form.errors as Record<string, string | undefined>);
const save = () => form.put(route('targets.update'), { preserveScroll: true });
</script>

<template>
    <Head title="Target penjualan" />
    <PageHeader title="Target penjualan" subtitle="Target bulanan per sales. Pencapaian dihitung dari deal yang menang di bulan itu.">
        <div class="flex items-center gap-1 rounded-lg border border-slate-200 bg-white p-1">
            <button class="rounded p-1.5 hover:bg-slate-100" aria-label="Bulan sebelumnya" @click="shift(-1)"><ChevronLeft class="h-4 w-4" /></button>
            <span class="min-w-32 text-center text-sm font-medium">{{ formatMonth(period, true) }}</span>
            <button class="rounded p-1.5 hover:bg-slate-100" aria-label="Bulan berikutnya" @click="shift(1)"><ChevronRight class="h-4 w-4" /></button>
        </div>
    </PageHeader>

    <form @submit.prevent="save">
        <Card flush>
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Sales</th>
                        <th class="w-56">Target (Rp)</th>
                        <th class="text-right">Menang</th>
                        <th class="w-48">Pencapaian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(r, i) in rows" :key="r.user_id">
                        <td class="font-medium">
                            {{ r.name }}
                            <span class="block text-xs font-normal text-slate-500"
                                >Bulan lalu: {{ r.previous_target ? formatRupiahShort(r.previous_target) : '-' }}</span
                            >
                        </td>
                        <td>
                            <input
                                v-model.number="form.targets[i].amount"
                                type="number"
                                min="0"
                                step="5000000"
                                class="input text-right"
                                :aria-label="`Target ${r.name}`"
                            />
                            <p v-if="errors[`targets.${i}.amount`]" class="mt-1 text-xs text-red-600">{{ errors[`targets.${i}.amount`] }}</p>
                        </td>
                        <td class="text-right tabular-nums">{{ formatRupiah(r.won) }}</td>
                        <td>
                            <ProgressBar :value="form.targets[i].amount ? (r.won * 100) / form.targets[i].amount : null" :label="`Pencapaian ${r.name}`" />
                            <span class="text-xs text-slate-500">{{
                                form.targets[i].amount ? formatPercent(Math.round((r.won * 1000) / form.targets[i].amount) / 10) : '-'
                            }}</span>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t border-slate-200 font-semibold">
                        <td class="px-4 py-3">Total tim</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ formatRupiah(total) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ formatRupiah(rows.reduce((s, r) => s + r.won, 0)) }}</td>
                        <td />
                    </tr>
                </tfoot>
            </table>
        </Card>
        <div class="mt-4 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="copyPrevious"><CopyCheck class="h-4 w-4" /> Salin dari bulan lalu</button>
            <button class="btn-primary" :disabled="form.processing">Simpan target</button>
        </div>
    </form>
</template>

<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { formatMonth, formatPercent, formatRupiah, formatRupiahShort } from '@/lib/format';
import type { MonthlyPoint, PipelineStage } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { BarElement, CategoryScale, Chart as ChartJS, Legend, LinearScale, Tooltip } from 'chart.js';
import { Download } from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import { Bar } from 'vue-chartjs';
import { route } from 'ziggy-js';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

const props = defineProps<{
    filters: { from: string; to: string };
    summary: { won: number; lost: number; rate: number | null; avg_cycle_days: number | null; won_amount: number };
    reps: {
        id: number;
        name: string;
        is_active: boolean;
        won_count: number;
        lost_count: number;
        won_amount: number;
        win_rate: number | null;
        avg_cycle_days: number | null;
    }[];
    lost_reasons: { reason: string; count: number; amount: number }[];
    monthly: MonthlyPoint[];
    pipeline: PipelineStage[];
}>();

const form = reactive({ ...props.filters });
const apply = () => router.get(route('reports.index'), form, { preserveState: true, preserveScroll: true });
const csv = computed(() => route('reports.deals', props.filters));

const chartData = computed(() => ({
    labels: props.monthly.map((m) => formatMonth(m.period)),
    datasets: [
        { label: 'Menang', data: props.monthly.map((m) => m.won), backgroundColor: '#4f46e5', borderRadius: 4 },
        { label: 'Target', data: props.monthly.map((m) => m.target), backgroundColor: '#e2e8f0', borderRadius: 4 },
    ],
}));
const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { position: 'bottom' as const, labels: { boxWidth: 12 } },
        tooltip: {
            callbacks: { label: (c: { dataset: { label?: string }; parsed: { y: number | null } }) => `${c.dataset.label}: ${formatRupiah(c.parsed.y ?? 0)}` },
        },
    },
    scales: { y: { ticks: { callback: (v: string | number) => formatRupiahShort(Number(v)) } } },
};
const lostTotal = computed(() =>
    Math.max(
        1,
        props.lost_reasons.reduce((s, r) => s + r.count, 0),
    ),
);
const weighted = computed(() => props.pipeline.reduce((s, p) => s + p.weighted, 0));
</script>

<template>
    <Head title="Laporan" />
    <PageHeader title="Laporan penjualan" subtitle="Kinerja deal yang ditutup (menang/kalah) pada rentang tanggal.">
        <a :href="csv" class="btn-secondary"><Download class="h-4 w-4" /> Unduh deal (CSV)</a>
    </PageHeader>

    <Card>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
            <label class="text-sm"><span class="mb-1 block text-slate-600">Dari</span><input v-model="form.from" type="date" class="input" /></label>
            <label class="text-sm"><span class="mb-1 block text-slate-600">Sampai</span><input v-model="form.to" type="date" class="input" /></label>
            <button class="btn-primary">Terapkan</button>
        </form>
    </Card>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard label="Penjualan menang" :value="formatRupiahShort(summary.won_amount)" :hint="`${summary.won} deal`" tone="success" />
        <StatCard label="Win rate" :value="formatPercent(summary.rate)" :hint="`${summary.won} menang dari ${summary.won + summary.lost} deal ditutup`" />
        <StatCard
            label="Rata-rata siklus"
            :value="summary.avg_cycle_days !== null ? `${summary.avg_cycle_days.toLocaleString('id-ID')} hari` : '-'"
            hint="Deal dibuat sampai menang"
        />
        <StatCard label="Perkiraan pipeline" :value="formatRupiahShort(weighted)" hint="Deal terbuka saat ini, tertimbang" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <Card class="lg:col-span-2" title="Menang vs target per bulan">
            <div class="h-64"><Bar :data="chartData" :options="chartOptions" /></div>
        </Card>
        <Card title="Alasan kalah">
            <ul v-if="lost_reasons.length" class="space-y-3">
                <li v-for="r in lost_reasons" :key="r.reason" class="text-sm">
                    <div class="mb-1 flex justify-between gap-2">
                        <span>{{ r.reason }}</span><span class="text-slate-500 tabular-nums">{{ r.count }} · {{ formatRupiahShort(r.amount) }}</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-rose-400" :style="{ width: `${(r.count / lostTotal) * 100}%` }" />
                    </div>
                </li>
            </ul>
            <EmptyState v-else title="Tidak ada deal kalah" />
        </Card>
    </div>

    <Card class="mt-6" title="Kinerja per sales" flush>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Sales</th>
                        <th class="text-right">Menang</th>
                        <th class="text-right">Kalah</th>
                        <th class="text-right">Win rate</th>
                        <th class="text-right">Nilai menang</th>
                        <th class="text-right">Siklus rata-rata</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="r in reps" :key="r.id">
                        <td class="font-medium">{{ r.name }}<span v-if="!r.is_active" class="ml-1 text-xs text-slate-400">(nonaktif)</span></td>
                        <td class="text-right tabular-nums">{{ r.won_count }}</td>
                        <td class="text-right tabular-nums">{{ r.lost_count }}</td>
                        <td class="text-right tabular-nums">{{ formatPercent(r.win_rate) }}</td>
                        <td class="text-right tabular-nums">{{ formatRupiah(r.won_amount) }}</td>
                        <td class="text-right tabular-nums">{{ r.avg_cycle_days !== null ? `${r.avg_cycle_days.toLocaleString('id-ID')} hari` : '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>
</template>

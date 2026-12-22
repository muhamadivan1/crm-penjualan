<script setup lang="ts">
import ActivityList from '@/components/ActivityList.vue';
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatMonth, formatPercent, formatRupiah, formatRupiahShort } from '@/lib/format';
import type { ActivityRow, DealRow, MonthlyPoint, Option, PipelineStage, QuotationRow, SharedProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BarController, BarElement, CategoryScale, Chart as ChartJS, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js';
import { AlertCircle, Trophy } from 'lucide-vue-next';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';
import { route } from 'ziggy-js';

ChartJS.register(CategoryScale, LinearScale, BarController, BarElement, LineController, LineElement, PointElement, Tooltip, Legend);

const props = defineProps<{
    summary: {
        period: string;
        target: number;
        won: number;
        achievement: number | null;
        open_count: number;
        open_amount: number;
        weighted: number;
        overdue_activities: number;
    };
    pipeline: PipelineStage[];
    monthly: MonthlyPoint[];
    win_rate: { won: number; lost: number; rate: number | null; avg_cycle_days: number | null };
    agenda: ActivityRow[];
    closing: DealRow[];
    leaderboard: { id: number; name: string; target: number; won: number; won_count: number; achievement: number | null; open_amount: number }[] | null;
    approvals: QuotationRow[] | null;
    activity_types: Option[];
}>();

const user = computed(() => usePage<SharedProps>().props.auth.user!);
const isManager = computed(() => user.value.role === 'manager');
const greeting = computed(() => {
    const h = Number(new Intl.DateTimeFormat('id-ID', { hour: 'numeric', hour12: false, timeZone: 'Asia/Jakarta' }).format(new Date()));
    return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam';
});

// Grafik: penjualan menang vs target per bulan (6 bulan)
const chartData = computed(() => ({
    labels: props.monthly.map((m) => formatMonth(m.period)),
    datasets: [
        { type: 'bar' as const, label: 'Menang', data: props.monthly.map((m) => m.won), backgroundColor: '#4f46e5', borderRadius: 4, order: 2 },
        {
            type: 'line' as const,
            label: 'Target',
            data: props.monthly.map((m) => m.target || null), // bulan tanpa target tidak digambar
            borderColor: '#f59e0b',
            backgroundColor: '#f59e0b',
            borderDash: [5, 4],
            pointRadius: 3,
            order: 1,
        },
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

const maxStage = computed(() => Math.max(1, ...props.pipeline.map((s) => s.amount)));
const stageColor: Record<string, string> = { prospecting: 'bg-slate-400', qualification: 'bg-sky-500', proposal: 'bg-violet-500', negotiation: 'bg-amber-500' };

const approve = (q: QuotationRow) => router.post(route('quotations.approve', q.id), {}, { preserveScroll: true });
</script>

<template>
    <Head title="Dashboard" />
    <div class="mb-6">
        <h1 class="text-xl font-semibold">{{ greeting }}, {{ user.name.split(' ')[0] }}</h1>
        <p class="mt-1 text-sm text-slate-500">
            {{ isManager ? 'Ringkasan kinerja tim penjualan' : 'Ringkasan penjualan Anda' }} · {{ formatMonth(summary.period, true) }}
        </p>
    </div>

    <!-- Target bulan ini -->
    <div class="grid gap-4 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <div class="flex items-baseline justify-between gap-3">
                <p class="text-xs font-medium text-slate-500">{{ isManager ? 'Target tim' : 'Target saya' }} bulan ini</p>
                <p class="text-xs font-semibold" :class="(summary.achievement ?? 0) >= 100 ? 'text-emerald-600' : 'text-slate-600'" data-testid="achievement">
                    {{ formatPercent(summary.achievement) }}
                </p>
            </div>
            <p class="mt-1 text-2xl font-semibold text-ink tabular-nums">{{ formatRupiahShort(summary.won) }}</p>
            <p class="mb-2 text-xs text-slate-500">dari {{ summary.target ? formatRupiahShort(summary.target) : 'target belum ditetapkan' }}</p>
            <ProgressBar :value="summary.achievement" />
        </div>
        <StatCard
            label="Pipeline terbuka"
            :value="formatRupiahShort(summary.open_amount)"
            :hint="`${summary.open_count} deal berjalan`"
            :href="route('deals.board')"
        />
        <StatCard label="Perkiraan pendapatan" :value="formatRupiahShort(summary.weighted)" hint="Nilai × peluang tiap tahap" />
        <StatCard
            label="Win rate 90 hari"
            :value="formatPercent(win_rate.rate)"
            :hint="`${win_rate.won} menang · ${win_rate.lost} kalah${win_rate.avg_cycle_days ? ` · siklus ${win_rate.avg_cycle_days.toLocaleString('id-ID')} hari` : ''}`"
        />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <!-- Antrean persetujuan (manajer) -->
            <Card v-if="approvals && approvals.length" title="Menunggu persetujuan diskon" flush>
                <ul class="divide-y divide-slate-100">
                    <li v-for="q in approvals" :key="q.id" class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm">
                        <div class="min-w-0 flex-1">
                            <Link :href="route('quotations.show', q.id)" class="font-medium text-ink hover:text-brand-600">{{ q.number }}</Link>
                            <span class="text-slate-500"> · {{ q.customer.name }} · oleh {{ q.creator }}</span>
                            <p class="text-xs text-slate-500">
                                {{ formatRupiah(q.total) }} · diskon hingga <b class="text-amber-700">{{ formatPercent(q.max_discount_percent) }}</b>
                            </p>
                        </div>
                        <Link :href="route('quotations.show', q.id)" class="btn-secondary h-8 px-3 text-xs">Tinjau</Link>
                        <button v-if="q.can_approve" class="btn-primary h-8 px-3 text-xs" @click="approve(q)">Setujui</button>
                    </li>
                </ul>
            </Card>

            <Card title="Penjualan menang vs target (6 bulan)">
                <div class="h-64"><Bar :data="chartData as never" :options="chartOptions" /></div>
            </Card>

            <Card title="Pipeline per tahap">
                <template #action>
                    <Link :href="route('deals.board')" class="text-sm text-brand-600 hover:underline">Buka papan</Link>
                </template>
                <ul class="space-y-3">
                    <li v-for="s in pipeline" :key="s.stage" class="text-sm">
                        <div class="mb-1 flex justify-between gap-3">
                            <span class="font-medium"
                                >{{ s.label }} <span class="font-normal text-slate-500">· {{ s.count }} deal · peluang {{ s.probability }}%</span></span
                            >
                            <span class="tabular-nums">{{ formatRupiahShort(s.amount) }}</span>
                        </div>
                        <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full" :class="stageColor[s.stage]" :style="{ width: `${(s.amount / maxStage) * 100}%` }" />
                        </div>
                    </li>
                </ul>
            </Card>

            <!-- Peringkat sales (manajer) -->
            <Card v-if="leaderboard" title="Peringkat sales bulan ini" flush>
                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Sales</th>
                                <th class="text-right">Menang</th>
                                <th class="text-right">Target</th>
                                <th class="w-40">Pencapaian</th>
                                <th class="text-right">Pipeline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(r, i) in leaderboard" :key="r.id">
                                <td class="font-medium">
                                    <Trophy v-if="i === 0 && r.won > 0" class="mr-1 inline h-4 w-4 text-amber-500" aria-label="Peringkat 1" />{{ r.name }}
                                    <span class="block text-xs font-normal text-slate-500">{{ r.won_count }} deal menang</span>
                                </td>
                                <td class="text-right tabular-nums">{{ formatRupiahShort(r.won) }}</td>
                                <td class="text-right text-slate-500 tabular-nums">{{ r.target ? formatRupiahShort(r.target) : '-' }}</td>
                                <td>
                                    <ProgressBar :value="r.achievement" :label="`Pencapaian ${r.name}`" />
                                    <span class="text-xs text-slate-500">{{ formatPercent(r.achievement) }}</span>
                                </td>
                                <td class="text-right text-slate-500 tabular-nums">{{ formatRupiahShort(r.open_amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>
        </div>

        <div class="space-y-6">
            <Card :title="isManager ? 'Agenda tim hari ini' : 'Agenda hari ini'" flush>
                <template #action>
                    <Link :href="route('activities.index')" class="text-sm text-brand-600 hover:underline">Semua</Link>
                </template>
                <p v-if="summary.overdue_activities" class="flex items-center gap-2 border-b border-rose-100 bg-rose-50 px-5 py-2 text-xs text-rose-700">
                    <AlertCircle class="h-3.5 w-3.5" /> {{ summary.overdue_activities }} follow-up terlambat
                </p>
                <ActivityList v-if="agenda.length" :activities="agenda" :types="activity_types" :show-owner="isManager" />
                <EmptyState v-else title="Tidak ada agenda hari ini" text="Jadwalkan follow-up dari halaman deal atau pelanggan." />
            </Card>

            <Card title="Target closing bulan ini" flush>
                <ul v-if="closing.length" class="divide-y divide-slate-100">
                    <li v-for="d in closing" :key="d.id" class="px-5 py-3 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <Link :href="route('deals.show', d.id)" class="font-medium text-ink hover:text-brand-600">{{ d.title }}</Link>
                            <StatusBadge :status="d.stage" :label="d.stage_label" />
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ d.customer.name }} · {{ formatRupiahShort(d.amount) }} ·
                            <span :class="d.is_stale ? 'font-medium text-rose-600' : ''"
                                >{{ formatDate(d.expected_close_date) }}{{ d.is_stale ? ' (lewat)' : '' }}</span
                            >
                            <template v-if="isManager"> · {{ d.owner.name }}</template>
                        </p>
                    </li>
                </ul>
                <EmptyState v-else title="Belum ada deal yang dijadwalkan closing bulan ini" />
            </Card>
        </div>
    </div>
</template>

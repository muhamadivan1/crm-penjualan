<script setup lang="ts">
import LostDealModal from '@/components/LostDealModal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatDate, formatRupiahShort } from '@/lib/format';
import type { DealRow, DealStage, OwnerOption, SharedProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarClock, GripVertical, List, Plus, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { route } from 'ziggy-js';

interface Column {
    stage: DealStage;
    label: string;
    probability: number;
    amount: number;
    deals: DealRow[];
}

const props = defineProps<{ columns: Column[]; filters: { owner: number | null; q: string }; owners: OwnerOption[]; lost_reasons: string[] }>();

const isManager = computed(() => usePage<SharedProps>().props.auth.user!.role === 'manager');

// Salinan lokal agar kartu langsung pindah saat di-drop (optimistic UI);
// jika server menolak (mis. deal sudah diubah orang lain), props baru dari server menimpa salinan ini.
const copy = (cols: Column[]): Column[] => JSON.parse(JSON.stringify(cols));
const board = ref<Column[]>(copy(props.columns));
watch(
    () => props.columns,
    (cols) => (board.value = copy(cols)),
);

const q = ref(props.filters.q);
const owner = ref<number | null>(props.filters.owner);
function applyFilters() {
    router.get(route('deals.board'), { q: q.value || undefined, owner: owner.value || undefined }, { preserveState: true, replace: true });
}

// ---------- drag & drop ----------
const dragging = ref<{ deal: DealRow; from: DealStage } | null>(null);
const over = ref<DealStage | null>(null);

function onDragStart(e: DragEvent, deal: DealRow, from: DealStage) {
    dragging.value = { deal, from };
    e.dataTransfer?.setData('text/plain', String(deal.id));
    if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
}
function onDrop(to: DealStage) {
    over.value = null;
    if (!dragging.value || dragging.value.from === to) return;
    move(dragging.value.deal, dragging.value.from, to);
    dragging.value = null;
}

/** Pindah tahap: kartu dipindah lokal dulu, lalu dikirim ke server bersama lock_version. */
function move(deal: DealRow, from: DealStage, to: DealStage) {
    const src = board.value.find((c) => c.stage === from)!;
    const dst = board.value.find((c) => c.stage === to)!;
    src.deals = src.deals.filter((d) => d.id !== deal.id);
    src.amount -= deal.amount;
    dst.deals = [{ ...deal, stage: to }, ...dst.deals];
    dst.amount += deal.amount;
    router.post(route('deals.stage', deal.id), { stage: to, lock_version: deal.lock_version }, { preserveScroll: true });
}

function onSelect(deal: DealRow, from: DealStage, e: Event) {
    const value = (e.target as HTMLSelectElement).value;
    (e.target as HTMLSelectElement).value = '';
    if (value === 'lost') lostDeal.value = deal;
    else if (value) move(deal, from, value as DealStage);
}

const lostDeal = ref<DealRow | null>(null);
const total = computed(() => board.value.reduce((s, c) => s + c.amount, 0));
const weighted = computed(() => board.value.reduce((s, c) => s + Math.floor((c.amount * c.probability) / 100), 0));
const accent: Record<string, string> = {
    prospecting: 'border-t-slate-400',
    qualification: 'border-t-sky-500',
    proposal: 'border-t-violet-500',
    negotiation: 'border-t-amber-500',
};
</script>

<template>
    <Head title="Pipeline" />
    <PageHeader
        title="Pipeline penjualan"
        :subtitle="`Total ${formatRupiahShort(total)} · perkiraan ${formatRupiahShort(weighted)}. Geser kartu untuk memindah tahap.`"
    >
        <Link :href="route('deals.index')" class="btn-secondary"><List class="h-4 w-4" /> Daftar</Link>
        <Link :href="route('deals.create')" class="btn-primary"><Plus class="h-4 w-4" /> Deal baru</Link>
    </PageHeader>

    <form class="mb-4 flex flex-wrap gap-2" @submit.prevent="applyFilters">
        <div class="relative min-w-56 flex-1 sm:max-w-xs">
            <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
            <input v-model="q" class="input pl-9" placeholder="Cari judul, nomor, pelanggan" aria-label="Cari deal" />
        </div>
        <select v-if="isManager" v-model="owner" class="input w-auto" aria-label="Filter sales" @change="applyFilters">
            <option :value="null">Semua sales</option>
            <option v-for="o in owners" :key="o.id" :value="o.id">{{ o.name }}</option>
        </select>
    </form>

    <div class="-mx-4 overflow-x-auto px-4 pb-4 sm:mx-0 sm:px-0">
        <div class="grid min-w-[60rem] grid-cols-4 gap-4">
            <section
                v-for="col in board"
                :key="col.stage"
                class="flex min-h-[24rem] flex-col rounded-xl border border-t-4 border-slate-200 bg-slate-100/60 transition"
                :class="[accent[col.stage], over === col.stage ? 'ring-2 ring-brand-500/40' : '']"
                :data-column="col.stage"
                :aria-label="`Tahap ${col.label}`"
                @dragover.prevent="over = col.stage"
                @dragleave="over = over === col.stage ? null : over"
                @drop.prevent="onDrop(col.stage)"
            >
                <header class="px-3 pt-3 pb-2">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold">
                            {{ col.label }} <span class="font-normal text-slate-500">({{ col.deals.length }})</span>
                        </h2>
                        <span class="text-xs text-slate-500">{{ col.probability }}%</span>
                    </div>
                    <p class="text-xs text-slate-500 tabular-nums">{{ formatRupiahShort(col.amount) }}</p>
                </header>

                <ul class="flex-1 space-y-2 px-2 pb-2">
                    <li
                        v-for="deal in col.deals"
                        :key="deal.id"
                        draggable="true"
                        class="group cursor-grab rounded-lg border border-slate-200 bg-white p-3 shadow-xs active:cursor-grabbing"
                        :data-deal="deal.number"
                        @dragstart="onDragStart($event, deal, col.stage)"
                        @dragend="over = null"
                    >
                        <div class="flex items-start gap-1">
                            <Link :href="route('deals.show', deal.id)" class="min-w-0 flex-1 text-sm font-medium text-ink hover:text-brand-600">{{
                                deal.title
                            }}</Link>
                            <GripVertical class="h-4 w-4 shrink-0 text-slate-300 group-hover:text-slate-400" aria-hidden="true" />
                        </div>
                        <p class="mt-0.5 truncate text-xs text-slate-500">{{ deal.customer.name }}</p>
                        <p class="mt-2 text-sm font-semibold tabular-nums">{{ formatRupiahShort(deal.amount) }}</p>
                        <div class="mt-2 flex items-center justify-between gap-2 text-xs text-slate-500">
                            <span class="flex items-center gap-1" :class="deal.is_stale ? 'font-medium text-rose-600' : ''">
                                <CalendarClock class="h-3.5 w-3.5" /> {{ deal.expected_close_date ? formatDate(deal.expected_close_date) : 'Tanpa tanggal' }}
                            </span>
                            <span v-if="isManager" class="truncate">{{ deal.owner.name.split(' ')[0] }}</span>
                        </div>
                        <!-- Alternatif tanpa drag (keyboard / layar sentuh) -->
                        <select
                            class="mt-2 w-full rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-600"
                            :aria-label="`Pindah tahap ${deal.number}`"
                            @change="onSelect(deal, col.stage, $event)"
                        >
                            <option value="">Pindah ke…</option>
                            <option v-for="c in board.filter((x) => x.stage !== col.stage)" :key="c.stage" :value="c.stage">{{ c.label }}</option>
                            <option value="lost">Kalah…</option>
                        </select>
                    </li>
                </ul>
                <p v-if="!col.deals.length" class="px-3 pb-6 text-center text-xs text-slate-400">Belum ada deal</p>
            </section>
        </div>
    </div>
    <p class="text-xs text-slate-500">Deal menang dicatat lewat penawaran yang diterima pelanggan, bukan dengan menggeser kartu.</p>

    <LostDealModal :deal="lostDeal" :reasons="lost_reasons" @close="lostDeal = null" />
</template>

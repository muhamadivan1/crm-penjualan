<script setup lang="ts">
import ActivityFormModal from '@/components/ActivityFormModal.vue';
import ActivityList from '@/components/ActivityList.vue';
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import LostDealModal from '@/components/LostDealModal.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatDateTime, formatRupiah } from '@/lib/format';
import type { ActivityRow, DealRow, DealStage, Option, OwnerOption, QuotationStatus, StageOption } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CalendarPlus, Check, FilePlus2, Pencil, RotateCcw, UserRoundCog, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    deal: DealRow & {
        source: string | null;
        lost_reason: string | null;
        lost_note: string | null;
        probability: number;
        contact: { id: number; name: string; position: string | null; phone: string | null; email: string | null } | null;
        won_quotation_id: number | null;
        created_at: string;
    };
    histories: { id: number; from: string | null; to: string; to_stage: DealStage; amount: number; user: string; note: string | null; created_at: string }[];
    quotations: { id: number; number: string; status: QuotationStatus; status_label: string; total: number; valid_until: string; creator: string }[];
    activities: ActivityRow[];
    can: { update: boolean; reassign: boolean; reopen: boolean };
    stages: StageOption[];
    lost_reasons: string[];
    owners: OwnerOption[];
    activity_types: Option[];
}>();

// Stepper tahap: 4 tahap terbuka lalu hasil akhir (menang / kalah)
const openStages = computed(() => props.stages.filter((s) => s.value !== 'won' && s.value !== 'lost'));
const currentIndex = computed(() => openStages.value.findIndex((s) => s.value === props.deal.stage));
const closed = computed(() => props.deal.stage === 'won' || props.deal.stage === 'lost');

function moveTo(stage: DealStage) {
    if (!props.can.update || stage === props.deal.stage) return;
    router.post(route('deals.stage', props.deal.id), { stage, lock_version: props.deal.lock_version }, { preserveScroll: true });
}

const showLost = ref(false);
const showActivity = ref(false);
const showReassign = ref(false);
const reassign = useForm({ owner_id: props.deal.owner.id });
const submitReassign = () => reassign.post(route('deals.reassign', props.deal.id), { preserveScroll: true, onSuccess: () => (showReassign.value = false) });
const reopen = () => router.post(route('deals.reopen', props.deal.id), {}, { preserveScroll: true });

const pendingActivities = computed(() => props.activities.filter((a) => !a.done_at).length);
</script>

<template>
    <Head :title="deal.title" />
    <PageHeader :title="deal.title" :subtitle="`${deal.number} · dibuat ${formatDate(deal.created_at)}`">
        <template #before>
            <Link :href="route('deals.board')" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand-600"
                ><ArrowLeft class="h-4 w-4" /> Pipeline</Link
            >
        </template>
        <button v-if="can.reopen" class="btn-secondary" @click="reopen"><RotateCcw class="h-4 w-4" /> Buka kembali</button>
        <button v-if="can.reassign" class="btn-secondary" @click="showReassign = true"><UserRoundCog class="h-4 w-4" /> Pindah sales</button>
        <Link v-if="can.update" :href="route('deals.edit', deal.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Ubah</Link>
        <Link v-if="can.update" :href="route('quotations.create', deal.id)" class="btn-primary"><FilePlus2 class="h-4 w-4" /> Buat penawaran</Link>
    </PageHeader>

    <!-- Stepper tahap -->
    <Card>
        <ol class="grid gap-2 sm:grid-cols-5" aria-label="Tahap deal">
            <li v-for="(s, i) in openStages" :key="s.value">
                <button
                    type="button"
                    class="flex w-full items-center gap-2 rounded-lg border px-3 py-2 text-left text-sm transition"
                    :class="[
                        s.value === deal.stage ? 'border-brand-500 bg-brand-50 font-semibold text-brand-700' : '',
                        !closed && i < currentIndex ? 'border-brand-200 text-brand-700' : 'border-slate-200 text-slate-600',
                        can.update && s.value !== deal.stage ? 'hover:border-brand-400' : 'cursor-default',
                    ]"
                    :aria-current="s.value === deal.stage ? 'step' : undefined"
                    :disabled="!can.update"
                    :title="can.update && s.value !== deal.stage ? `Pindah ke ${s.label}` : undefined"
                    @click="moveTo(s.value)"
                >
                    <span
                        class="grid h-5 w-5 shrink-0 place-items-center rounded-full text-[10px]"
                        :class="!closed && i <= currentIndex ? 'bg-brand-600 text-white' : 'bg-slate-200 text-slate-600'"
                    >
                        <Check v-if="!closed && i < currentIndex" class="h-3 w-3" /><template v-else>{{ i + 1 }}</template>
                    </span>
                    {{ s.label }}
                </button>
            </li>
            <li>
                <div
                    v-if="closed"
                    class="flex h-full items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold"
                    :class="deal.stage === 'won' ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'"
                    data-testid="final-stage"
                >
                    <Check v-if="deal.stage === 'won'" class="h-4 w-4" /><XCircle v-else class="h-4 w-4" /> {{ deal.stage_label }}
                </div>
                <button v-else-if="can.update" type="button" class="btn-secondary h-full w-full text-rose-700" @click="showLost = true">
                    <XCircle class="h-4 w-4" /> Tandai kalah
                </button>
            </li>
        </ol>
        <p v-if="deal.stage === 'lost'" class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-800">
            Alasan: <b>{{ deal.lost_reason }}</b><template v-if="deal.lost_note"> · {{ deal.lost_note }}</template>
        </p>
        <p v-else-if="!closed && can.update" class="mt-3 text-xs text-slate-500">
            Klik tahap untuk memindah deal. Deal dimenangkan dengan menandai penawaran sebagai "Diterima".
        </p>
    </Card>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <Card title="Penawaran harga" flush>
                <template #action>
                    <Link v-if="can.update" :href="route('quotations.create', deal.id)" class="text-sm text-brand-600 hover:underline">+ Penawaran</Link>
                </template>
                <table v-if="quotations.length" class="table-base">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Status</th>
                            <th class="text-right">Total</th>
                            <th>Berlaku s.d.</th>
                            <th>Dibuat oleh</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="q in quotations" :key="q.id" :class="q.id === deal.won_quotation_id ? 'bg-emerald-50/60' : ''">
                            <td>
                                <Link :href="route('quotations.show', q.id)" class="font-medium text-ink hover:text-brand-600">{{ q.number }}</Link>
                            </td>
                            <td><StatusBadge :status="q.status" :label="q.status_label" /></td>
                            <td class="text-right tabular-nums">{{ formatRupiah(q.total) }}</td>
                            <td class="text-slate-600">{{ formatDate(q.valid_until) }}</td>
                            <td class="text-slate-600">{{ q.creator }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="Belum ada penawaran" text="Buat penawaran setelah kebutuhan pelanggan jelas." />
            </Card>

            <Card :title="`Aktivitas (${pendingActivities} terjadwal)`" flush>
                <template #action>
                    <button v-if="can.update" class="text-sm text-brand-600 hover:underline" @click="showActivity = true">
                        <CalendarPlus class="mr-1 inline h-4 w-4" />Jadwalkan
                    </button>
                </template>
                <ActivityList v-if="activities.length" :activities="activities" :types="activity_types" :show-deal="false" :show-customer="false" show-owner />
                <EmptyState v-else title="Belum ada aktivitas" text="Deal tanpa follow-up berisiko terlupakan." />
            </Card>
        </div>

        <div class="space-y-6">
            <Card title="Ringkasan">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-slate-500">Nilai deal</dt>
                        <dd class="text-xl font-semibold text-ink tabular-nums">{{ formatRupiah(deal.amount) }}</dd>
                        <dd v-if="!closed" class="text-xs text-slate-500">Tertimbang {{ formatRupiah(deal.weighted) }} (peluang {{ deal.probability }}%)</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Pelanggan</dt>
                        <dd class="text-right">
                            <Link :href="route('customers.show', deal.customer.id)" class="font-medium text-brand-600 hover:underline">{{
                                deal.customer.name
                            }}</Link>
                        </dd>
                    </div>
                    <div v-if="deal.contact" class="flex justify-between gap-3">
                        <dt class="text-slate-500">Kontak</dt>
                        <dd class="text-right">
                            {{ deal.contact.name }}<span v-if="deal.contact.position" class="block text-xs text-slate-500">{{ deal.contact.position }}</span>
                            <span v-if="deal.contact.phone" class="block text-xs text-slate-500">{{ deal.contact.phone }}</span>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Sales</dt>
                        <dd>{{ deal.owner.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ closed ? 'Ditutup' : 'Perkiraan closing' }}</dt>
                        <dd :class="deal.is_stale ? 'font-medium text-rose-600' : ''">
                            {{ closed ? formatDate(deal.closed_at) : formatDate(deal.expected_close_date) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Sumber</dt>
                        <dd>{{ deal.source ?? '-' }}</dd>
                    </div>
                </dl>
            </Card>

            <Card title="Riwayat tahap">
                <ol class="relative space-y-4 border-l border-slate-200 pl-5">
                    <li v-for="h in [...histories].reverse()" :key="h.id" class="relative text-sm">
                        <span
                            class="absolute top-1 -left-[25px] h-2.5 w-2.5 rounded-full ring-4 ring-white"
                            :class="h.to_stage === 'won' ? 'bg-emerald-500' : h.to_stage === 'lost' ? 'bg-rose-500' : 'bg-brand-500'"
                        />
                        <p>
                            <template v-if="h.from">{{ h.from }} → </template><b>{{ h.to }}</b>
                        </p>
                        <p class="text-xs text-slate-500">{{ h.user }} · {{ formatDateTime(h.created_at) }}</p>
                        <p v-if="h.note" class="mt-0.5 text-xs text-slate-600">{{ h.note }}</p>
                    </li>
                </ol>
            </Card>
        </div>
    </div>

    <LostDealModal :deal="showLost ? deal : null" :reasons="lost_reasons" @close="showLost = false" />
    <ActivityFormModal :show="showActivity" :types="activity_types" :customer-id="deal.customer.id" :deal-id="deal.id" @close="showActivity = false" />
    <Modal :show="showReassign" title="Pindahkan ke sales lain" @close="showReassign = false">
        <form class="space-y-4" @submit.prevent="submitReassign">
            <p class="text-sm text-slate-600">Aktivitas yang belum selesai ikut dipindahkan. Sales baru mendapat notifikasi.</p>
            <select v-model="reassign.owner_id" class="input" aria-label="Sales baru">
                <option v-for="o in owners" :key="o.id" :value="o.id">{{ o.name }}</option>
            </select>
            <p v-if="reassign.errors.owner_id" class="text-sm text-red-600">{{ reassign.errors.owner_id }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="showReassign = false">Batal</button>
                <button class="btn-primary" :disabled="reassign.processing || reassign.owner_id === deal.owner.id">Pindahkan</button>
            </div>
        </form>
    </Modal>
</template>

<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatDateTime, formatPercent, formatRupiah } from '@/lib/format';
import type { QuotationStatus } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Ban, CheckCircle2, Copy, Pencil, Printer, Send, ShieldCheck, ThumbsDown, Undo2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    quotation: {
        id: number;
        number: string;
        status: QuotationStatus;
        status_label: string;
        subtotal: number;
        discount_total: number;
        tax_rate: number;
        tax_amount: number;
        total: number;
        max_discount_percent: number;
        notes: string | null;
        review_note: string | null;
        valid_until: string;
        is_expired: boolean;
        needs_approval: boolean;
        creator: string;
        approver: string | null;
        created_at: string;
        submitted_at: string | null;
        approved_at: string | null;
        sent_at: string | null;
        decided_at: string | null;
        items: {
            id: number;
            sku: string;
            description: string;
            unit: string;
            quantity: number;
            unit_price: number;
            discount_percent: number;
            line_total: number;
        }[];
    };
    deal: { id: number; number: string; title: string; customer: string; owner: string };
    customer: { id: number; name: string; address: string | null; city: string | null; phone: string | null; email: string | null };
    contact: { name: string; position: string | null; phone: string | null; email: string | null } | null;
    can: { edit: boolean; submit: boolean; approve: boolean; send: boolean; decide: boolean; cancel: boolean; duplicate: boolean };
    threshold: number;
}>();

const post = (name: string, confirmText?: string) => {
    if (confirmText && !confirm(confirmText)) return;
    router.post(route(name, props.quotation.id), {}, { preserveScroll: true });
};

// Modal catatan: kembalikan ke sales (manajer) atau ditolak pelanggan (sales)
const noteMode = ref<'return' | 'reject' | null>(null);
const noteForm = useForm({ note: '' });
function submitNote() {
    noteForm.post(route(noteMode.value === 'return' ? 'quotations.return' : 'quotations.reject', props.quotation.id), {
        preserveScroll: true,
        onSuccess: () => ((noteMode.value = null), noteForm.reset()),
    });
}

const timeline = computed(() =>
    [
        { label: 'Dibuat', by: props.quotation.creator, at: props.quotation.created_at },
        { label: 'Diajukan', at: props.quotation.submitted_at },
        { label: props.quotation.approver ? `Disetujui ${props.quotation.approver}` : 'Siap dikirim', at: props.quotation.approved_at },
        { label: 'Dikirim ke pelanggan', at: props.quotation.sent_at },
        { label: props.quotation.status_label, at: props.quotation.decided_at },
    ].filter((t) => t.at),
);
</script>

<template>
    <Head :title="quotation.number" />
    <PageHeader :title="`Penawaran ${quotation.number}`" :subtitle="`${deal.customer} · ${deal.title}`">
        <template #before>
            <Link :href="route('deals.show', deal.id)" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand-600"
                ><ArrowLeft class="h-4 w-4" /> {{ deal.number }}</Link
            >
        </template>
        <a :href="route('quotations.print', quotation.id)" target="_blank" rel="noopener" class="btn-secondary"><Printer class="h-4 w-4" /> Cetak / PDF</a>
        <Link v-if="can.edit" :href="route('quotations.edit', quotation.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Ubah</Link>
        <button v-if="can.duplicate" class="btn-secondary" @click="post('quotations.duplicate')"><Copy class="h-4 w-4" /> Buat revisi</button>
        <button v-if="can.submit" class="btn-primary" @click="post('quotations.submit')"><Send class="h-4 w-4" /> Ajukan</button>
        <template v-if="can.approve">
            <button class="btn-secondary" @click="noteMode = 'return'"><Undo2 class="h-4 w-4" /> Kembalikan</button>
            <button class="btn-primary" @click="post('quotations.approve')"><ShieldCheck class="h-4 w-4" /> Setujui diskon</button>
        </template>
        <button v-if="can.send" class="btn-primary" :disabled="quotation.is_expired" @click="post('quotations.send')">
            <Send class="h-4 w-4" /> Tandai terkirim
        </button>
        <template v-if="can.decide">
            <button class="btn-secondary" @click="noteMode = 'reject'"><ThumbsDown class="h-4 w-4" /> Ditolak</button>
            <button
                class="btn-primary bg-emerald-600 hover:bg-emerald-700"
                :disabled="quotation.is_expired"
                @click="post('quotations.accept', 'Tandai penawaran diterima? Deal akan ditutup sebagai MENANG.')"
            >
                <CheckCircle2 class="h-4 w-4" /> Diterima pelanggan
            </button>
        </template>
    </PageHeader>

    <div v-if="quotation.status === 'pending_approval'" class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="status">
        Menunggu persetujuan manajer karena diskon tertinggi {{ formatPercent(quotation.max_discount_percent) }} melebihi batas {{ formatPercent(threshold) }}.
        <template v-if="!can.approve"> Pembuat penawaran tidak bisa menyetujui sendiri.</template>
    </div>
    <div v-else-if="quotation.review_note" class="mb-4 rounded-lg bg-slate-100 p-3 text-sm text-slate-700">
        Catatan: <b>{{ quotation.review_note }}</b>
    </div>
    <div v-if="quotation.is_expired" class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">
        Masa berlaku penawaran sudah lewat. Batalkan lalu buat revisi dengan tanggal baru.
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <Card class="lg:col-span-2" flush>
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
                <div class="text-sm">
                    <p class="text-xs text-slate-500">Kepada</p>
                    <p class="font-semibold">{{ customer.name }}</p>
                    <p v-if="contact" class="text-slate-600">u.p. {{ contact.name }}{{ contact.position ? `, ${contact.position}` : '' }}</p>
                    <p class="text-slate-500">{{ customer.address }}{{ customer.city ? `, ${customer.city}` : '' }}</p>
                </div>
                <div class="text-right text-sm">
                    <StatusBadge :status="quotation.status" :label="quotation.status_label" />
                    <p class="mt-1 text-slate-500">
                        Berlaku s.d. <b :class="quotation.is_expired ? 'text-rose-600' : 'text-ink'">{{ formatDate(quotation.valid_until) }}</b>
                    </p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th class="text-right">Jumlah</th>
                            <th class="text-right">Harga</th>
                            <th class="text-right">Diskon</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="i in quotation.items" :key="i.id">
                            <td>
                                {{ i.description }}<span class="block text-xs text-slate-500">{{ i.sku }}</span>
                            </td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ i.quantity }} {{ i.unit }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.unit_price) }}</td>
                            <td class="text-right tabular-nums" :class="i.discount_percent > threshold ? 'font-semibold text-amber-700' : ''">
                                {{ i.discount_percent ? formatPercent(i.discount_percent) : '-' }}
                            </td>
                            <td class="text-right font-medium whitespace-nowrap tabular-nums">{{ formatRupiah(i.line_total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end border-t border-slate-100 px-5 py-4">
                <dl class="w-full max-w-xs space-y-1.5 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Subtotal</dt>
                        <dd class="tabular-nums">{{ formatRupiah(quotation.subtotal) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Diskon</dt>
                        <dd class="tabular-nums">−{{ formatRupiah(quotation.discount_total) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">PPN {{ formatPercent(quotation.tax_rate) }}</dt>
                        <dd class="tabular-nums">{{ formatRupiah(quotation.tax_amount) }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 pt-1.5 text-base font-semibold">
                        <dt>Total</dt>
                        <dd class="tabular-nums" data-testid="quotation-total">{{ formatRupiah(quotation.total) }}</dd>
                    </div>
                </dl>
            </div>
            <p v-if="quotation.notes" class="border-t border-slate-100 px-5 py-4 text-sm whitespace-pre-line text-slate-600">{{ quotation.notes }}</p>
        </Card>

        <div class="space-y-6">
            <Card title="Perjalanan dokumen">
                <ol class="space-y-3 text-sm">
                    <li v-for="t in timeline" :key="t.label" class="flex justify-between gap-3">
                        <span
                            >{{ t.label }}<span v-if="t.by" class="block text-xs text-slate-500">{{ t.by }}</span></span
                        >
                        <span class="text-right text-xs text-slate-500">{{ formatDateTime(t.at) }}</span>
                    </li>
                </ol>
            </Card>
            <Card v-if="can.cancel">
                <button class="btn-secondary w-full text-rose-700" @click="post('quotations.cancel', 'Batalkan penawaran ini?')">
                    <Ban class="h-4 w-4" /> Batalkan penawaran
                </button>
            </Card>
        </div>
    </div>

    <Modal :show="!!noteMode" :title="noteMode === 'return' ? 'Kembalikan ke sales' : 'Penawaran ditolak pelanggan'" @close="noteMode = null">
        <form class="space-y-4" @submit.prevent="submitNote">
            <FormField :label="noteMode === 'return' ? 'Catatan revisi untuk sales' : 'Alasan dari pelanggan'" for="note" :error="noteForm.errors.note">
                <textarea id="note" v-model="noteForm.note" rows="3" class="input" required />
            </FormField>
            <p v-if="noteMode === 'reject'" class="text-xs text-slate-500">Deal tetap terbuka. Anda bisa membuat revisi penawaran.</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="noteMode = null">Batal</button>
                <button class="btn-primary" :disabled="noteForm.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>

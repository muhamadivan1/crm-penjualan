<script setup lang="ts">
import { formatDate, formatPercent, formatRupiah } from '@/lib/format';
import { Head } from '@inertiajs/vue3';
import { Printer } from 'lucide-vue-next';

/**
 * Versi cetak penawaran (tanpa layout aplikasi). Simpan sebagai PDF lewat dialog cetak browser.
 * Penawaran yang belum disetujui diberi tanda air "DRAF" agar tidak terkirim tidak sengaja.
 */
defineProps<{
    quotation: {
        number: string;
        status: string;
        subtotal: number;
        discount_total: number;
        tax_rate: number;
        tax_amount: number;
        total: number;
        notes: string | null;
        valid_until: string;
        created_at: string;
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
    deal: { number: string; title: string };
    customer: { name: string; address: string | null; city: string | null; phone: string | null; email: string | null };
    contact: { name: string; position: string | null } | null;
    sales: { name: string; email: string; phone: string | null };
}>();

const printPage = () => window.print();
</script>

<template>
    <Head :title="`Cetak ${quotation.number}`" />
    <div class="min-h-screen bg-slate-100 py-8 print:bg-white print:py-0">
        <div class="mx-auto mb-4 flex max-w-[210mm] justify-end print:hidden">
            <button class="btn-primary" @click="printPage"><Printer class="h-4 w-4" /> Cetak / simpan PDF</button>
        </div>
        <article class="relative mx-auto max-w-[210mm] bg-white p-12 text-sm text-slate-800 shadow print:p-0 print:shadow-none">
            <p
                v-if="['draft', 'pending_approval'].includes(quotation.status)"
                class="pointer-events-none absolute inset-0 grid place-items-center text-8xl font-bold text-slate-200/70 select-none"
                aria-hidden="true"
                style="transform: rotate(-24deg)"
            >
                DRAF
            </p>
            <header class="relative flex items-start justify-between border-b-2 border-ink pb-4">
                <div>
                    <p class="text-lg font-bold text-ink">PT Solusi Digital Nusantara</p>
                    <p class="text-xs text-slate-500">Jl. Soekarno-Hatta No. 590, Bandung · (022) 8765-4321 · sales@solusidigital.example</p>
                </div>
                <div class="text-right">
                    <p class="text-xl font-semibold tracking-wide whitespace-nowrap text-ink">PENAWARAN HARGA</p>
                    <p class="font-mono">{{ quotation.number }}</p>
                </div>
            </header>

            <section class="relative mt-6 grid grid-cols-2 gap-6">
                <div>
                    <p class="text-xs text-slate-500 uppercase">Kepada</p>
                    <p class="font-semibold">{{ customer.name }}</p>
                    <p v-if="contact">u.p. {{ contact.name }}{{ contact.position ? `, ${contact.position}` : '' }}</p>
                    <p>{{ customer.address }}{{ customer.city ? `, ${customer.city}` : '' }}</p>
                </div>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-0.5 self-start">
                    <dt class="text-slate-500">Tanggal</dt>
                    <dd>{{ formatDate(quotation.created_at) }}</dd>
                    <dt class="text-slate-500">Berlaku s.d.</dt>
                    <dd>{{ formatDate(quotation.valid_until) }}</dd>
                    <dt class="text-slate-500">Perihal</dt>
                    <dd>{{ deal.title }}</dd>
                </dl>
            </section>

            <table class="relative mt-6 w-full border-collapse text-left">
                <thead>
                    <tr class="border-y border-slate-300 bg-slate-50 text-xs">
                        <th class="py-2 pl-2">No</th>
                        <th class="py-2">Uraian</th>
                        <th class="py-2 text-right">Jumlah</th>
                        <th class="py-2 text-right">Harga</th>
                        <th class="py-2 text-right">Disc</th>
                        <th class="py-2 pr-2 text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(i, n) in quotation.items" :key="i.id" class="border-b border-slate-200 align-top">
                        <td class="py-2 pl-2">{{ n + 1 }}</td>
                        <td class="py-2">
                            {{ i.description }}<span class="block text-xs text-slate-500">{{ i.sku }}</span>
                        </td>
                        <td class="py-2 text-right whitespace-nowrap">{{ i.quantity }} {{ i.unit }}</td>
                        <td class="py-2 text-right whitespace-nowrap">{{ formatRupiah(i.unit_price) }}</td>
                        <td class="py-2 text-right">{{ i.discount_percent ? formatPercent(i.discount_percent) : '-' }}</td>
                        <td class="py-2 pr-2 text-right whitespace-nowrap">{{ formatRupiah(i.line_total) }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="relative mt-4 flex justify-end">
                <dl class="w-72 space-y-1">
                    <div class="flex justify-between">
                        <dt>Subtotal</dt>
                        <dd>{{ formatRupiah(quotation.subtotal) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Diskon</dt>
                        <dd>−{{ formatRupiah(quotation.discount_total) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>PPN {{ formatPercent(quotation.tax_rate) }}</dt>
                        <dd>{{ formatRupiah(quotation.tax_amount) }}</dd>
                    </div>
                    <div class="flex justify-between border-t-2 border-ink pt-1 text-base font-bold">
                        <dt>Total</dt>
                        <dd>{{ formatRupiah(quotation.total) }}</dd>
                    </div>
                </dl>
            </div>

            <section v-if="quotation.notes" class="relative mt-8">
                <p class="text-xs text-slate-500 uppercase">Syarat & ketentuan</p>
                <p class="whitespace-pre-line">{{ quotation.notes }}</p>
            </section>

            <footer class="relative mt-14 flex justify-end">
                <div class="w-56 text-center">
                    <p>Hormat kami,</p>
                    <div class="h-16" />
                    <p class="font-semibold underline">{{ sales.name }}</p>
                    <p class="text-xs text-slate-500">{{ sales.email }}{{ sales.phone ? ` · ${sales.phone}` : '' }}</p>
                </div>
            </footer>
        </article>
    </div>
</template>

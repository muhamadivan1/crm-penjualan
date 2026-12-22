<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuotationLinesEditor from '@/components/QuotationLinesEditor.vue';
import type { ProductOption, QuotationLine, QuotationRules } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MessageSquareWarning } from 'lucide-vue-next';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    quotation: { id: number; number: string; valid_until: string; notes: string | null; review_note: string | null; items: QuotationLine[] } | null;
    deal: { id: number; number: string; title: string; customer: string };
    default_valid_until: string;
    products: ProductOption[];
    rules: QuotationRules;
}>();

const form = useForm({
    valid_until: props.quotation?.valid_until ?? props.default_valid_until,
    notes: props.quotation?.notes ?? 'Harga sudah termasuk instalasi standar. Pembayaran 50% di muka, 50% setelah go-live.',
    items: (props.quotation?.items.map((i) => ({ ...i })) ?? [
        { product_id: null, description: null, quantity: 1, unit_price: null, discount_percent: 0 },
    ]) as QuotationLine[],
    // Nama `and_submit` (bukan `submit`) karena `submit` adalah nama method bawaan useForm
    and_submit: false,
});

// Error per baris ("items.0.quantity") tidak ada di tipe form, jadi dibaca sebagai peta biasa
const errors = computed(() => form.errors as Record<string, string | undefined>);

function save(andSubmit: boolean) {
    form.and_submit = andSubmit;
    if (props.quotation) form.put(route('quotations.update', props.quotation.id));
    else form.post(route('quotations.store', props.deal.id));
}
</script>

<template>
    <Head :title="quotation ? `Ubah ${quotation.number}` : 'Penawaran baru'" />
    <PageHeader :title="quotation ? `Ubah penawaran ${quotation.number}` : 'Penawaran baru'" :subtitle="`${deal.customer} · ${deal.title} (${deal.number})`" />

    <p v-if="quotation?.review_note" class="mb-4 flex gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
        <MessageSquareWarning class="mt-0.5 h-4 w-4 shrink-0" />
        <span
            >Catatan manajer: <b>{{ quotation.review_note }}</b></span
        >
    </p>

    <form @submit.prevent="save(true)">
        <Card title="Produk & harga">
            <QuotationLinesEditor v-model="form.items" :products="products" :rules="rules" :errors="errors" />
        </Card>
        <Card class="mt-4" title="Ketentuan">
            <div class="grid gap-5 sm:grid-cols-[14rem_1fr]">
                <FormField label="Berlaku sampai" for="valid_until" :error="form.errors.valid_until">
                    <input id="valid_until" v-model="form.valid_until" type="date" class="input" required />
                </FormField>
                <FormField label="Catatan untuk pelanggan" for="notes" :error="form.errors.notes">
                    <textarea id="notes" v-model="form.notes" rows="3" class="input" />
                </FormField>
            </div>
            <p v-if="errors.status" class="mt-3 text-sm text-red-600">{{ errors.status }}</p>
        </Card>
        <div class="mt-4 flex flex-wrap justify-end gap-2">
            <Link :href="quotation ? route('quotations.show', quotation.id) : route('deals.show', deal.id)" class="btn-secondary">Batal</Link>
            <button type="button" class="btn-secondary" :disabled="form.processing" @click="save(false)">Simpan draf</button>
            <button class="btn-primary" :disabled="form.processing">Simpan & ajukan</button>
        </div>
    </form>
</template>

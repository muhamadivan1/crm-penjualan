<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatRupiah } from '@/lib/format';
import type { CustomerOption, OwnerOption, SharedProps, StageOption } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    deal: {
        id: number;
        number: string;
        title: string;
        customer_id: number;
        contact_id: number | null;
        amount: number;
        source: string | null;
        expected_close_date: string | null;
    } | null;
    preset_customer: number | null;
    customers: CustomerOption[];
    owners: OwnerOption[];
    stages: StageOption[];
    sources: string[];
}>();

const user = computed(() => usePage<SharedProps>().props.auth.user!);
const editing = computed(() => !!props.deal);

const form = useForm({
    title: props.deal?.title ?? '',
    customer_id: props.deal?.customer_id ?? props.preset_customer ?? (null as number | null),
    contact_id: props.deal?.contact_id ?? (null as number | null),
    amount: props.deal?.amount ?? (null as number | null),
    expected_close_date: props.deal?.expected_close_date ?? '',
    source: props.deal?.source ?? '',
    stage: 'prospecting',
    owner_id: user.value.role === 'manager' && !props.deal ? user.value.id : (null as number | null),
});

const customer = computed(() => props.customers.find((c) => c.id === form.customer_id));
// Ganti pelanggan -> kontak utama pelanggan itu dipilih otomatis
watch(
    () => form.customer_id,
    (id) => {
        if (editing.value) return;
        form.contact_id = props.customers.find((c) => c.id === id)?.contacts[0]?.id ?? null;
        // Manajer: pemilik deal default mengikuti pemilik akun pelanggan
        if (user.value.role === 'manager' && customer.value) form.owner_id = customer.value.owner_id;
    },
);

function submit() {
    // Field yang tidak berlaku saat mengubah deal tidak dikirim (server menolaknya)
    const t = form.transform((d) => {
        const data: Record<string, unknown> = { ...d, source: d.source || null, expected_close_date: d.expected_close_date || null };
        if (editing.value) ['customer_id', 'stage', 'owner_id'].forEach((k) => delete data[k]);
        else if (user.value.role !== 'manager') delete data.owner_id;
        return data;
    });
    if (editing.value) t.put(route('deals.update', props.deal!.id));
    else t.post(route('deals.store'));
}
</script>

<template>
    <Head :title="editing ? `Ubah ${deal!.number}` : 'Deal baru'" />
    <PageHeader :title="editing ? `Ubah deal ${deal!.number}` : 'Deal baru'" subtitle="Catat peluang penjualan sejak pertama kali muncul, sekecil apa pun." />

    <form class="max-w-3xl" @submit.prevent="submit">
        <Card>
            <div class="grid gap-5 sm:grid-cols-2">
                <FormField label="Judul deal" for="title" :error="form.errors.title" class="sm:col-span-2" hint="Contoh: Implementasi ERP 20 pengguna">
                    <input id="title" v-model="form.title" class="input" required />
                </FormField>
                <FormField label="Pelanggan" for="customer_id" :error="form.errors.customer_id">
                    <select id="customer_id" v-model="form.customer_id" class="input" :disabled="editing" required>
                        <option :value="null" disabled>Pilih pelanggan</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </FormField>
                <FormField label="Kontak (PIC)" for="contact_id" :error="form.errors.contact_id">
                    <select id="contact_id" v-model="form.contact_id" class="input">
                        <option :value="null">Tanpa kontak</option>
                        <option v-for="k in customer?.contacts ?? []" :key="k.id" :value="k.id">{{ k.name }}{{ k.position ? ` · ${k.position}` : '' }}</option>
                    </select>
                </FormField>
                <FormField
                    label="Estimasi nilai (Rp)"
                    for="amount"
                    :error="form.errors.amount"
                    :hint="form.amount ? formatRupiah(form.amount) : 'Akan mengikuti total penawaran yang dikirim'"
                >
                    <input id="amount" v-model.number="form.amount" type="number" min="0" step="100000" class="input" required />
                </FormField>
                <FormField label="Perkiraan closing" for="expected_close_date" :error="form.errors.expected_close_date">
                    <input id="expected_close_date" v-model="form.expected_close_date" type="date" class="input" />
                </FormField>
                <FormField label="Sumber" for="source" :error="form.errors.source">
                    <select id="source" v-model="form.source" class="input">
                        <option value="">Tidak diketahui</option>
                        <option v-for="s in sources" :key="s" :value="s">{{ s }}</option>
                    </select>
                </FormField>
                <FormField v-if="!editing" label="Tahap awal" for="stage" :error="form.errors.stage">
                    <select id="stage" v-model="form.stage" class="input">
                        <option v-for="s in stages" :key="s.value" :value="s.value">{{ s.label }} ({{ s.probability }}%)</option>
                    </select>
                </FormField>
                <FormField
                    v-if="!editing && user.role === 'manager'"
                    label="Pemilik deal"
                    for="owner_id"
                    :error="form.errors.owner_id"
                    hint="Sales yang menangani deal ini"
                >
                    <select id="owner_id" v-model="form.owner_id" class="input" required>
                        <option v-for="o in owners" :key="o.id" :value="o.id">{{ o.name }}</option>
                    </select>
                </FormField>
            </div>
        </Card>
        <div class="mt-4 flex justify-end gap-2">
            <Link :href="editing ? route('deals.show', deal!.id) : route('deals.board')" class="btn-secondary">Batal</Link>
            <button class="btn-primary" :disabled="form.processing">{{ editing ? 'Simpan perubahan' : 'Buat deal' }}</button>
        </div>
    </form>
</template>

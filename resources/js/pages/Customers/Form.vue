<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { OwnerOption, SharedProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { route } from 'ziggy-js';

interface CustomerData {
    id: number;
    code: string;
    name: string;
    industry: string | null;
    city: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    owner_id: number;
    is_active: boolean;
}

const props = defineProps<{ customer: CustomerData | null; owners: OwnerOption[]; industries: string[] }>();
const user = computed(() => usePage<SharedProps>().props.auth.user!);
const isManager = computed(() => user.value.role === 'manager');

const form = useForm({
    name: props.customer?.name ?? '',
    industry: props.customer?.industry ?? '',
    city: props.customer?.city ?? '',
    address: props.customer?.address ?? '',
    phone: props.customer?.phone ?? '',
    email: props.customer?.email ?? '',
    website: props.customer?.website ?? '',
    owner_id: props.customer?.owner_id ?? user.value.id,
    is_active: props.customer?.is_active ?? true,
});

function submit() {
    const t = form.transform((d) => ({ ...d, industry: d.industry || null, ...(isManager.value ? {} : { owner_id: undefined }) }));
    if (props.customer) t.put(route('customers.update', props.customer.id));
    else t.post(route('customers.store'));
}
</script>

<template>
    <Head :title="customer ? `Ubah ${customer.name}` : 'Pelanggan baru'" />
    <PageHeader :title="customer ? `Ubah ${customer.code}` : 'Pelanggan baru'" />

    <form class="max-w-3xl" @submit.prevent="submit">
        <Card>
            <div class="grid gap-5 sm:grid-cols-2">
                <FormField label="Nama perusahaan" for="name" :error="form.errors.name" class="sm:col-span-2">
                    <input id="name" v-model="form.name" class="input" placeholder="PT ..." required />
                </FormField>
                <FormField label="Industri" for="industry" :error="form.errors.industry">
                    <select id="industry" v-model="form.industry" class="input">
                        <option value="">Pilih industri</option>
                        <option v-for="i in industries" :key="i" :value="i">{{ i }}</option>
                    </select>
                </FormField>
                <FormField label="Kota" for="city" :error="form.errors.city">
                    <input id="city" v-model="form.city" class="input" />
                </FormField>
                <FormField label="Alamat" for="address" :error="form.errors.address" class="sm:col-span-2">
                    <input id="address" v-model="form.address" class="input" />
                </FormField>
                <FormField label="Telepon" for="phone" :error="form.errors.phone">
                    <input id="phone" v-model="form.phone" class="input" />
                </FormField>
                <FormField label="Email" for="email" :error="form.errors.email">
                    <input id="email" v-model="form.email" type="email" class="input" />
                </FormField>
                <FormField label="Website" for="website" :error="form.errors.website">
                    <input id="website" v-model="form.website" class="input" placeholder="www.contoh.co.id" />
                </FormField>
                <FormField v-if="isManager" label="Pemilik akun" for="owner_id" :error="form.errors.owner_id">
                    <select id="owner_id" v-model="form.owner_id" class="input">
                        <option v-for="o in owners" :key="o.id" :value="o.id">{{ o.name }}</option>
                    </select>
                </FormField>
                <label v-if="customer" class="flex items-center gap-2 text-sm text-slate-700">
                    <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Pelanggan aktif
                </label>
            </div>
        </Card>
        <div class="mt-4 flex justify-end gap-2">
            <Link :href="customer ? route('customers.show', customer.id) : route('customers.index')" class="btn-secondary">Batal</Link>
            <button class="btn-primary" :disabled="form.processing">Simpan</button>
        </div>
    </form>
</template>

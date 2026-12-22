<script setup lang="ts">
import { route } from 'ziggy-js';
import FormField from '@/components/FormField.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CheckCircle2, TrendingUp } from 'lucide-vue-next';

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(route('login.store'), { onFinish: () => form.reset('password') });

// Akun demo dari seeder (untuk portofolio)
const demo = [
    { label: 'Manajer Penjualan', email: 'manager@crm.test' },
    { label: 'Sales', email: 'sales@crm.test' },
];
const useDemo = (email: string) => {
    form.email = email;
    form.password = 'Password123';
};
</script>

<template>
    <Head title="Masuk" />
    <div class="grid min-h-screen lg:grid-cols-2">
        <div class="relative hidden overflow-hidden bg-ink p-12 text-white lg:flex lg:flex-col">
            <div class="flex items-center gap-2.5">
                <span class="grid h-9 w-9 place-items-center rounded-lg bg-brand-600"><TrendingUp class="h-5 w-5" /></span>
                <span class="text-lg font-semibold">CRM Penjualan</span>
            </div>
            <div class="mt-auto max-w-md">
                <h1 class="text-4xl leading-tight font-semibold text-white">Tidak ada lagi peluang penjualan yang terlewat.</h1>
                <ul class="mt-8 space-y-3 text-slate-300">
                    <li
                        v-for="t in [
                            'Pipeline kanban dengan nilai tertimbang per tahap',
                            'Penawaran harga dengan persetujuan diskon manajer',
                            'Agenda follow-up dan target penjualan per sales',
                        ]"
                        :key="t"
                        class="flex gap-3"
                    >
                        <CheckCircle2 class="h-5 w-5 shrink-0 text-brand-500" /> {{ t }}
                    </li>
                </ul>
            </div>
            <p class="mt-auto pt-12 text-sm text-slate-500">Laravel · Vue 3 · Inertia · MySQL</p>
        </div>

        <div class="flex items-center justify-center p-6">
            <div class="w-full max-w-sm">
                <h2 class="text-2xl font-semibold">Masuk</h2>
                <p class="mt-1 text-sm text-slate-500">Gunakan akun kantor Anda. Belum punya akun? Hubungi Manajer Penjualan.</p>

                <form class="mt-8 space-y-4" novalidate @submit.prevent="submit">
                    <FormField label="Email" for="email" :error="form.errors.email">
                        <input id="email" v-model="form.email" type="email" autocomplete="username" class="input" required autofocus />
                    </FormField>
                    <FormField label="Password" for="password" :error="form.errors.password">
                        <input id="password" v-model="form.password" type="password" autocomplete="current-password" class="input" required />
                    </FormField>
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        <input v-model="form.remember" type="checkbox" class="rounded border-slate-300" /> Ingat saya
                    </label>
                    <button type="submit" class="btn-primary w-full" :disabled="form.processing">Masuk</button>
                </form>

                <div class="mt-8 rounded-lg border border-dashed border-slate-300 p-4">
                    <p class="text-xs font-medium text-slate-500">Akun demo · password <code>Password123</code></p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button v-for="d in demo" :key="d.email" type="button" class="btn-secondary px-3 py-1 text-xs" @click="useDemo(d.email)">
                            {{ d.label }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

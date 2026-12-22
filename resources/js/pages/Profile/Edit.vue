<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

defineProps<{ profile: { name: string; email: string; department: string | null; phone: string | null; role: string } }>();

const form = useForm({ current_password: '', password: '', password_confirmation: '' });
const submit = () => form.put(route('profile.password'), { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <Head title="Profil" />
    <h1 class="mb-6 text-2xl font-semibold">Profil Saya</h1>
    <div class="grid gap-6 lg:grid-cols-2">
        <Card title="Data akun">
            <dl class="grid grid-cols-[8rem_1fr] gap-y-3 text-sm">
                <dt class="text-slate-500">Nama</dt>
                <dd class="font-medium">{{ profile.name }}</dd>
                <dt class="text-slate-500">Email</dt>
                <dd>{{ profile.email }}</dd>
                <dt class="text-slate-500">Departemen</dt>
                <dd>{{ profile.department ?? '-' }}</dd>
                <dt class="text-slate-500">Telepon</dt>
                <dd>{{ profile.phone ?? '-' }}</dd>
                <dt class="text-slate-500">Peran</dt>
                <dd>{{ profile.role }}</dd>
            </dl>
            <p class="mt-4 text-xs text-slate-500">Perubahan data akun dilakukan oleh Manajer Penjualan.</p>
        </Card>
        <Card title="Ganti password">
            <form class="space-y-4" @submit.prevent="submit">
                <FormField label="Password saat ini" for="current_password" :error="form.errors.current_password">
                    <input id="current_password" v-model="form.current_password" type="password" autocomplete="current-password" class="input" />
                </FormField>
                <FormField label="Password baru" for="password" :error="form.errors.password" hint="Minimal 8 karakter, berisi huruf dan angka.">
                    <input id="password" v-model="form.password" type="password" autocomplete="new-password" class="input" />
                </FormField>
                <FormField label="Ulangi password baru" for="password_confirmation">
                    <input id="password_confirmation" v-model="form.password_confirmation" type="password" autocomplete="new-password" class="input" />
                </FormField>
                <button type="submit" class="btn-primary" :disabled="form.processing">Simpan password</button>
            </form>
        </Card>
    </div>
</template>

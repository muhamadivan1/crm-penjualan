<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import type { Option } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Search } from 'lucide-vue-next';
import { reactive, ref, watch } from 'vue';
import { route } from 'ziggy-js';

interface UserRow {
    id: number;
    name: string;
    email: string;
    department: string | null;
    phone: string | null;
    is_active: boolean;
    role: string;
    role_label: string;
}
const props = defineProps<{
    users: { data: UserRow[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    filters: { q: string; role: string | null };
    roles: Option[];
}>();

const filter = reactive({ ...props.filters });
let t: ReturnType<typeof setTimeout>;
watch(filter, () => {
    clearTimeout(t);
    t = setTimeout(
        () => router.get(route('admin.users.index'), { q: filter.q || undefined, role: filter.role || undefined }, { preserveState: true, replace: true }),
        300,
    );
});

const editing = ref<UserRow | null>(null);
const open = ref(false);
const form = useForm({ name: '', email: '', role: 'sales', department: '', phone: '', is_active: true, password: '' });

function openForm(user: UserRow | null) {
    editing.value = user;
    form.clearErrors();
    Object.assign(
        form,
        user
            ? { ...user, department: user.department ?? '', phone: user.phone ?? '', password: '' }
            : { name: '', email: '', role: 'sales', department: '', phone: '', is_active: true, password: '' },
    );
    open.value = true;
}
const submit = () => {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('admin.users.update', editing.value.id), opts);
    else form.post(route('admin.users.store'), opts);
};
const roleTone: Record<string, string> = {
    manager: 'bg-brand-50 text-brand-700',
    sales: 'bg-slate-100 text-slate-600',
};
</script>

<template>
    <Head title="Pengguna" />
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Pengguna</h1>
            <p class="mt-1 text-sm text-slate-500">Akun manajer dan sales. Tidak ada registrasi mandiri.</p>
        </div>
        <button type="button" class="btn-primary" @click="openForm(null)"><Plus class="h-4 w-4" /> Tambah Pengguna</button>
    </div>

    <Card flush>
        <div class="flex flex-wrap gap-3 p-4">
            <div class="relative min-w-56 flex-1">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="filter.q" type="search" class="input pl-9" placeholder="Cari nama atau email" aria-label="Cari pengguna" />
            </div>
            <select v-model="filter.role" class="input w-auto" aria-label="Filter peran">
                <option :value="null">Semua peran</option>
                <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
            </select>
        </div>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead class="bg-slate-50/70">
                    <tr>
                        <th>Nama</th>
                        <th>Peran</th>
                        <th class="hidden md:table-cell">Tim</th>
                        <th>Status</th>
                        <th />
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="u in users.data" :key="u.id">
                        <td>
                            <p class="font-medium">{{ u.name }}</p>
                            <p class="text-xs text-slate-500">{{ u.email }}</p>
                        </td>
                        <td>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="roleTone[u.role]">{{ u.role_label }}</span>
                        </td>
                        <td class="hidden text-slate-600 md:table-cell">{{ u.department ?? '-' }}</td>
                        <td>
                            <span :class="u.is_active ? 'text-emerald-600' : 'text-slate-400'" class="text-xs font-medium">{{
                                u.is_active ? 'Aktif' : 'Nonaktif'
                            }}</span>
                        </td>
                        <td class="text-right"><button type="button" class="text-sm text-brand-700 hover:underline" @click="openForm(u)">Ubah</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav v-if="users.links.length > 3" class="flex flex-wrap gap-1 border-t border-slate-100 p-3 text-sm">
            <template v-for="(l, i) in users.links" :key="i">
                <Link v-if="l.url" :href="l.url" class="rounded px-2.5 py-1" :class="l.active ? 'bg-brand-600 text-white' : 'hover:bg-slate-100'">{{
                    l.label.replace('&laquo;', '‹').replace('&raquo;', '›')
                }}</Link>
            </template>
        </nav>
    </Card>

    <Modal :show="open" :title="editing ? 'Ubah Pengguna' : 'Tambah Pengguna'" @close="open = false">
        <form class="space-y-4" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Nama" for="u-name" :error="form.errors.name"><input id="u-name" v-model="form.name" class="input" /></FormField>
                <FormField label="Email" for="u-email" :error="form.errors.email"
                    ><input id="u-email" v-model="form.email" type="email" class="input"
                /></FormField>
                <FormField label="Peran" for="u-role" :error="form.errors.role">
                    <select id="u-role" v-model="form.role" class="input">
                        <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
                    </select>
                </FormField>
                <FormField label="Tim / wilayah" for="u-dept" :error="form.errors.department"
                    ><input id="u-dept" v-model="form.department" class="input"
                /></FormField>
                <FormField label="Telepon" for="u-phone" :error="form.errors.phone"><input id="u-phone" v-model="form.phone" class="input" /></FormField>
                <FormField :label="editing ? 'Reset password (opsional)' : 'Password awal'" for="u-pass" :error="form.errors.password">
                    <input id="u-pass" v-model="form.password" type="password" autocomplete="new-password" class="input" />
                </FormField>
            </div>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Akun aktif (bisa login)</label
            >
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" class="btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>

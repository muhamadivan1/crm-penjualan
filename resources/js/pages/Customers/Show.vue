<script setup lang="ts">
import ActivityFormModal from '@/components/ActivityFormModal.vue';
import ActivityList from '@/components/ActivityList.vue';
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatRupiah } from '@/lib/format';
import type { ActivityRow, DealRow, Option, Ref } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CalendarPlus, Mail, Pencil, Phone, Plus, Star, Trash2, UserPlus } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

interface Contact {
    id: number;
    name: string;
    position: string | null;
    phone: string | null;
    email: string | null;
    is_primary: boolean;
}

const props = defineProps<{
    customer: {
        id: number;
        code: string;
        name: string;
        industry: string | null;
        city: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        website: string | null;
        is_active: boolean;
        owner: Ref;
        created_at: string;
    };
    contacts: Contact[];
    deals: DealRow[];
    hidden_deals: number;
    activities: ActivityRow[];
    can: { update: boolean };
    activity_types: Option[];
}>();

// Modal tambah / ubah kontak
const editing = ref<Contact | null>(null);
const showContact = ref(false);
const contact = useForm({ name: '', position: '', phone: '', email: '', is_primary: false });
function openContact(c: Contact | null) {
    editing.value = c;
    contact.clearErrors();
    contact.defaults({ name: c?.name ?? '', position: c?.position ?? '', phone: c?.phone ?? '', email: c?.email ?? '', is_primary: c?.is_primary ?? false });
    contact.reset();
    showContact.value = true;
}
function saveContact() {
    const opts = { preserveScroll: true, onSuccess: () => (showContact.value = false) };
    if (editing.value) contact.put(route('contacts.update', editing.value.id), opts);
    else contact.post(route('contacts.store', props.customer.id), opts);
}
function removeContact(c: Contact) {
    if (confirm(`Hapus kontak ${c.name}?`)) router.delete(route('contacts.destroy', c.id), { preserveScroll: true });
}

const showActivity = ref(false);
</script>

<template>
    <Head :title="customer.name" />
    <PageHeader :title="customer.name" :subtitle="`${customer.code} · ${customer.industry ?? 'Industri belum diisi'} · ${customer.city ?? '-'}`">
        <template #before>
            <Link :href="route('customers.index')" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand-600"
                ><ArrowLeft class="h-4 w-4" /> Pelanggan</Link
            >
        </template>
        <Link v-if="can.update" :href="route('customers.edit', customer.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Ubah</Link>
        <Link :href="route('deals.create', { customer: customer.id })" class="btn-primary"><Plus class="h-4 w-4" /> Deal baru</Link>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <Card title="Deal" flush>
                <table v-if="deals.length" class="table-base">
                    <thead>
                        <tr>
                            <th>Deal</th>
                            <th>Tahap</th>
                            <th class="text-right">Nilai</th>
                            <th>Sales</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="d in deals" :key="d.id">
                            <td>
                                <Link :href="route('deals.show', d.id)" class="font-medium text-ink hover:text-brand-600">{{ d.title }}</Link>
                                <span class="block text-xs text-slate-500">{{ d.number }}</span>
                            </td>
                            <td><StatusBadge :status="d.stage" :label="d.stage_label" /></td>
                            <td class="text-right tabular-nums">{{ formatRupiah(d.amount) }}</td>
                            <td class="text-slate-600">{{ d.owner.name }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else-if="!hidden_deals" title="Belum ada deal dengan pelanggan ini" />
                <p v-if="hidden_deals" class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
                    + {{ hidden_deals }} deal milik sales lain (tidak ditampilkan). Koordinasikan dengan pemilik akun sebelum menawarkan.
                </p>
            </Card>

            <Card title="Aktivitas" flush>
                <template #action>
                    <button class="text-sm text-brand-600 hover:underline" @click="showActivity = true">
                        <CalendarPlus class="mr-1 inline h-4 w-4" />Jadwalkan
                    </button>
                </template>
                <ActivityList v-if="activities.length" :activities="activities" :types="activity_types" :show-customer="false" show-owner />
                <EmptyState v-else title="Belum ada aktivitas" />
            </Card>
        </div>

        <div class="space-y-6">
            <Card title="Profil">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Pemilik akun</dt>
                        <dd class="font-medium">{{ customer.owner.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Telepon</dt>
                        <dd>{{ customer.phone ?? '-' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Email</dt>
                        <dd class="truncate">{{ customer.email ?? '-' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Website</dt>
                        <dd>{{ customer.website ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Alamat</dt>
                        <dd>{{ customer.address ?? '-' }}{{ customer.city ? `, ${customer.city}` : '' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Terdaftar</dt>
                        <dd>{{ formatDate(customer.created_at) }}</dd>
                    </div>
                    <p v-if="!customer.is_active" class="rounded bg-slate-100 px-2 py-1 text-xs text-slate-600">Pelanggan nonaktif</p>
                </dl>
            </Card>

            <Card title="Kontak" flush>
                <template #action>
                    <button v-if="can.update" class="text-sm text-brand-600 hover:underline" @click="openContact(null)">
                        <UserPlus class="mr-1 inline h-4 w-4" />Tambah
                    </button>
                </template>
                <ul v-if="contacts.length" class="divide-y divide-slate-100">
                    <li v-for="c in contacts" :key="c.id" class="group px-5 py-3 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-medium">
                                {{ c.name }} <Star v-if="c.is_primary" class="inline h-3.5 w-3.5 fill-amber-400 text-amber-400" aria-label="Kontak utama" />
                                <span v-if="c.position" class="block text-xs font-normal text-slate-500">{{ c.position }}</span>
                            </p>
                            <div v-if="can.update" class="flex gap-1 opacity-60 group-hover:opacity-100">
                                <button class="rounded p-1 hover:bg-slate-100" :aria-label="`Ubah ${c.name}`" @click="openContact(c)">
                                    <Pencil class="h-3.5 w-3.5" />
                                </button>
                                <button class="rounded p-1 hover:bg-red-50 hover:text-red-600" :aria-label="`Hapus ${c.name}`" @click="removeContact(c)">
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                        <p v-if="c.phone" class="mt-1 flex items-center gap-1.5 text-xs text-slate-600"><Phone class="h-3 w-3" /> {{ c.phone }}</p>
                        <p v-if="c.email" class="flex items-center gap-1.5 text-xs text-slate-600"><Mail class="h-3 w-3" /> {{ c.email }}</p>
                    </li>
                </ul>
                <EmptyState v-else title="Belum ada kontak" />
            </Card>
        </div>
    </div>

    <Modal :show="showContact" :title="editing ? 'Ubah kontak' : 'Tambah kontak'" @close="showContact = false">
        <form class="space-y-4" @submit.prevent="saveContact">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Nama" for="c_name" :error="contact.errors.name"
                    ><input id="c_name" v-model="contact.name" class="input" required
                /></FormField>
                <FormField label="Jabatan" for="c_position" :error="contact.errors.position"
                    ><input id="c_position" v-model="contact.position" class="input"
                /></FormField>
                <FormField label="Telepon" for="c_phone" :error="contact.errors.phone"><input id="c_phone" v-model="contact.phone" class="input" /></FormField>
                <FormField label="Email" for="c_email" :error="contact.errors.email"
                    ><input id="c_email" v-model="contact.email" type="email" class="input"
                /></FormField>
            </div>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="contact.is_primary" type="checkbox" class="rounded border-slate-300" /> Jadikan kontak utama</label
            >
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="showContact = false">Batal</button>
                <button class="btn-primary" :disabled="contact.processing">Simpan</button>
            </div>
        </form>
    </Modal>
    <ActivityFormModal :show="showActivity" :types="activity_types" :customer-id="customer.id" @close="showActivity = false" />
</template>

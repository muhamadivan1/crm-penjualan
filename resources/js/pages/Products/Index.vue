<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { formatNumber, formatRupiah } from '@/lib/format';
import type { Paginated, SharedProps } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

interface ProductRow {
    id: number;
    sku: string;
    name: string;
    unit: string;
    price: number;
    description: string | null;
    is_active: boolean;
    sold_quantity: number;
}

const props = defineProps<{ products: Paginated<ProductRow>; filters: { q: string }; units: string[] }>();
const isManager = computed(() => usePage<SharedProps>().props.auth.user!.role === 'manager');

const q = ref(props.filters.q);
const search = () => router.get(route('products.index'), { q: q.value || undefined }, { preserveState: true, replace: true });

const editing = ref<ProductRow | null>(null);
const show = ref(false);
const form = useForm({ sku: '', name: '', unit: 'unit', price: 0, description: '', is_active: true });
function open(p: ProductRow | null) {
    editing.value = p;
    form.clearErrors();
    form.defaults(
        p
            ? { sku: p.sku, name: p.name, unit: p.unit, price: p.price, description: p.description ?? '', is_active: p.is_active }
            : { sku: '', name: '', unit: 'unit', price: 0, description: '', is_active: true },
    );
    form.reset();
    show.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (show.value = false) };
    if (editing.value) form.put(route('products.update', editing.value.id), opts);
    else form.post(route('products.store'), opts);
}
</script>

<template>
    <Head title="Produk" />
    <PageHeader title="Katalog produk & layanan" subtitle="Harga standar sebagai acuan. Harga final ditentukan di tiap penawaran.">
        <button v-if="isManager" class="btn-primary" @click="open(null)"><Plus class="h-4 w-4" /> Produk baru</button>
    </PageHeader>

    <Card flush>
        <form class="border-b border-slate-100 p-3" @submit.prevent="search">
            <div class="relative max-w-xs">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="q" class="input pl-9" placeholder="Nama atau SKU" aria-label="Cari produk" />
            </div>
        </form>
        <div v-if="products.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Satuan</th>
                        <th class="text-right">Harga standar</th>
                        <th class="text-right">Terjual</th>
                        <th v-if="isManager" class="w-12"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="p in products.data" :key="p.id" :class="p.is_active ? '' : 'opacity-60'">
                        <td>
                            <span class="font-medium text-ink">{{ p.name }}</span>
                            <span class="block text-xs text-slate-500">{{ p.sku }}<template v-if="!p.is_active"> · tidak dijual</template></span>
                        </td>
                        <td class="text-slate-600">{{ p.unit }}</td>
                        <td class="text-right tabular-nums">{{ formatRupiah(p.price) }}</td>
                        <td class="text-right text-slate-600 tabular-nums">{{ formatNumber(p.sold_quantity) }}</td>
                        <td v-if="isManager">
                            <button class="rounded p-1.5 text-slate-500 hover:bg-slate-100" :aria-label="`Ubah ${p.name}`" @click="open(p)">
                                <Pencil class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Produk tidak ditemukan" />
        <Pagination :links="products.links" :from="products.from" :to="products.to" :total="products.total" />
    </Card>

    <Modal :show="show" :title="editing ? 'Ubah produk' : 'Produk baru'" @close="show = false">
        <form class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-[10rem_1fr]">
                <FormField label="SKU" for="sku" :error="form.errors.sku"><input id="sku" v-model="form.sku" class="input uppercase" required /></FormField>
                <FormField label="Nama" for="p_name" :error="form.errors.name"><input id="p_name" v-model="form.name" class="input" required /></FormField>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Satuan" for="unit" :error="form.errors.unit">
                    <select id="unit" v-model="form.unit" class="input">
                        <option v-for="u in units" :key="u" :value="u">{{ u }}</option>
                    </select>
                </FormField>
                <FormField label="Harga standar (Rp)" for="price" :error="form.errors.price" :hint="formatRupiah(form.price)">
                    <input id="price" v-model.number="form.price" type="number" min="0" step="1000" class="input" required />
                </FormField>
            </div>
            <FormField label="Keterangan" for="desc" :error="form.errors.description"><input id="desc" v-model="form.description" class="input" /></FormField>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Masih dijual</label
            >
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="show = false">Batal</button>
                <button class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>

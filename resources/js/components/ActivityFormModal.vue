<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import { toLocalInput } from '@/lib/format';
import type { Option, Ref } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import { route } from 'ziggy-js';

/**
 * Jadwalkan aktivitas baru. Dari halaman deal/pelanggan, pelanggan & deal sudah terisi;
 * dari halaman Aktivitas, pengguna memilih pelanggan dulu.
 */
const props = defineProps<{
    show: boolean;
    types: Option[];
    customerId?: number | null;
    dealId?: number | null;
    customers?: Ref[];
}>();
const emit = defineEmits<{ close: [] }>();

// Default: besok jam 09.00 WIB
const tomorrowNine = () => {
    const d = new Date(Date.now() + 24 * 3600e3);
    return `${toLocalInput(d).slice(0, 10)}T09:00`;
};

const form = useForm({ type: 'call', subject: '', notes: '', due_at: tomorrowNine(), customer_id: null as number | null, deal_id: null as number | null });

watch(
    () => props.show,
    (open) => {
        if (!open) return;
        form.reset();
        form.clearErrors();
        form.due_at = tomorrowNine();
        form.customer_id = props.customerId ?? null;
        form.deal_id = props.dealId ?? null;
    },
);

function submit() {
    form.post(route('activities.store'), { preserveScroll: true, onSuccess: () => emit('close') });
}
</script>

<template>
    <Modal :show="show" title="Jadwalkan aktivitas" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="submit">
            <FormField v-if="customers" label="Pelanggan" for="act_customer" :error="form.errors.customer_id">
                <select id="act_customer" v-model="form.customer_id" class="input" required>
                    <option :value="null" disabled>Pilih pelanggan</option>
                    <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Jenis" for="act_type" :error="form.errors.type">
                    <select id="act_type" v-model="form.type" class="input">
                        <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                    </select>
                </FormField>
                <FormField label="Jadwal" for="act_due" :error="form.errors.due_at">
                    <input id="act_due" v-model="form.due_at" type="datetime-local" class="input" required />
                </FormField>
            </div>
            <FormField label="Judul" for="act_subject" :error="form.errors.subject">
                <input id="act_subject" v-model="form.subject" class="input" placeholder="mis. Telepon konfirmasi jadwal demo" required />
            </FormField>
            <FormField label="Catatan" for="act_notes" :error="form.errors.notes">
                <textarea id="act_notes" v-model="form.notes" rows="2" class="input" />
            </FormField>
            <p v-if="form.errors.deal_id" class="text-sm text-red-600">{{ form.errors.deal_id }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="emit('close')">Batal</button>
                <button class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>

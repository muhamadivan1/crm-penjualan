<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import { route } from 'ziggy-js';

/** Tandai deal kalah: alasan wajib dipilih (dipakai untuk laporan alasan kalah). */
const props = defineProps<{ deal: { id: number; title: string; lock_version: number } | null; reasons: string[] }>();
const emit = defineEmits<{ close: [] }>();

const form = useForm({ stage: 'lost', lock_version: 0, lost_reason: '', note: '' });
watch(
    () => props.deal,
    (deal) => {
        form.reset();
        form.clearErrors();
        if (deal) form.lock_version = deal.lock_version;
    },
);

function submit() {
    form.post(route('deals.stage', props.deal!.id), { preserveScroll: true, onSuccess: () => emit('close') });
}
</script>

<template>
    <Modal :show="!!deal" title="Tandai deal kalah" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="submit">
            <p class="text-sm text-slate-600">
                <span class="font-medium text-ink">{{ deal?.title }}</span> akan ditutup. Penawaran yang masih berjalan ikut dibatalkan.
            </p>
            <FormField label="Alasan kalah" for="lost_reason" :error="form.errors.lost_reason">
                <select id="lost_reason" v-model="form.lost_reason" class="input" required>
                    <option value="" disabled>Pilih alasan</option>
                    <option v-for="r in reasons" :key="r" :value="r">{{ r }}</option>
                </select>
            </FormField>
            <FormField label="Catatan (opsional)" for="lost_note" :error="form.errors.note">
                <textarea id="lost_note" v-model="form.note" rows="2" class="input" placeholder="mis. kompetitor menawarkan harga 20% lebih murah" />
            </FormField>
            <p v-if="form.errors.stage" class="text-sm text-red-600">{{ form.errors.stage }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="emit('close')">Batal</button>
                <button class="btn-danger" :disabled="form.processing || !form.lost_reason">Tandai kalah</button>
            </div>
        </form>
    </Modal>
</template>

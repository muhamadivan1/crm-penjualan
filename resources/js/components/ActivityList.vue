<script setup lang="ts">
import ActivityIcon from '@/components/ActivityIcon.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import { formatDateTime, toLocalInput } from '@/lib/format';
import type { ActivityRow, Option } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { Check } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

/**
 * Daftar aktivitas + tombol "Selesai" (modal isi hasil & opsional jadwalkan follow-up berikutnya).
 * Dipakai di dashboard, detail deal, detail pelanggan, dan halaman Aktivitas.
 */
withDefaults(defineProps<{ activities: ActivityRow[]; types: Option[]; showCustomer?: boolean; showDeal?: boolean; showOwner?: boolean }>(), {
    showCustomer: true,
    showDeal: true,
    showOwner: false,
});

const current = ref<ActivityRow | null>(null);
const form = useForm({ outcome: '', next_subject: '', next_due_at: '', next_type: 'call' });

function open(activity: ActivityRow) {
    current.value = activity;
    form.reset();
    form.clearErrors();
    form.next_type = activity.type;
    form.next_due_at = `${toLocalInput(new Date(Date.now() + 2 * 24 * 3600e3)).slice(0, 10)}T09:00`;
}

function submit(withFollowUp: boolean) {
    form.transform((data) => (withFollowUp ? data : { outcome: data.outcome })).post(route('activities.complete', current.value!.id), {
        preserveScroll: true,
        onSuccess: () => (current.value = null),
    });
}
</script>

<template>
    <ul class="divide-y divide-slate-100">
        <li v-for="a in activities" :key="a.id" class="flex gap-3 px-5 py-3" :data-activity="a.id">
            <ActivityIcon :type="a.type" :done="!!a.done_at" :overdue="a.is_overdue" />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-medium" :class="a.done_at ? 'text-slate-500' : 'text-ink'">{{ a.subject }}</p>
                <p class="mt-0.5 flex flex-wrap gap-x-2 text-xs text-slate-500">
                    <span :class="a.is_overdue ? 'font-medium text-rose-600' : ''">
                        {{ a.type_label }} · {{ formatDateTime(a.due_at) }}<template v-if="a.is_overdue"> (terlambat)</template>
                    </span>
                    <Link v-if="showCustomer" :href="route('customers.show', a.customer.id)" class="hover:text-brand-600">{{ a.customer.name }}</Link>
                    <Link v-if="showDeal && a.deal" :href="route('deals.show', a.deal.id)" class="hover:text-brand-600">{{ a.deal.number }}</Link>
                    <span v-if="showOwner">· {{ a.owner.name }}</span>
                </p>
                <p v-if="a.notes && !a.done_at" class="mt-1 text-xs text-slate-600">{{ a.notes }}</p>
                <p v-if="a.outcome" class="mt-1 text-xs text-emerald-700">Hasil: {{ a.outcome }}</p>
            </div>
            <button
                v-if="!a.done_at && a.can_update"
                class="btn-secondary h-8 self-center px-2.5 text-xs"
                :aria-label="`Selesaikan: ${a.subject}`"
                @click="open(a)"
            >
                <Check class="h-3.5 w-3.5" /> Selesai
            </button>
        </li>
    </ul>

    <Modal :show="!!current" title="Selesaikan aktivitas" @close="current = null">
        <form class="space-y-4" @submit.prevent="submit(!!form.next_subject)">
            <p class="text-sm text-slate-600">{{ current?.subject }} · {{ current?.customer.name }}</p>
            <FormField label="Hasil" for="outcome" :error="form.errors.outcome">
                <textarea id="outcome" v-model="form.outcome" rows="2" class="input" placeholder="mis. Pelanggan setuju jadwal demo hari Kamis" required />
            </FormField>
            <fieldset class="space-y-3 rounded-lg border border-slate-200 p-3">
                <legend class="px-1 text-xs font-medium text-slate-500">Follow-up berikutnya (opsional)</legend>
                <FormField label="Judul" for="next_subject" :error="form.errors.next_subject">
                    <input id="next_subject" v-model="form.next_subject" class="input" placeholder="Kosongkan jika tidak perlu" />
                </FormField>
                <div class="grid gap-3 sm:grid-cols-2">
                    <FormField label="Jenis" for="next_type">
                        <select id="next_type" v-model="form.next_type" class="input">
                            <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </FormField>
                    <FormField label="Jadwal" for="next_due" :error="form.errors.next_due_at">
                        <input id="next_due" v-model="form.next_due_at" type="datetime-local" class="input" />
                    </FormField>
                </div>
            </fieldset>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="current = null">Batal</button>
                <button class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>

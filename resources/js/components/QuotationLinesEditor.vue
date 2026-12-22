<script setup lang="ts">
import { formatPercent, formatRupiah } from '@/lib/format';
import { lineTotal, quotationTotals } from '@/lib/quotation';
import type { ProductOption, QuotationLine, QuotationRules } from '@/types';
import { AlertTriangle, Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Tabel baris produk di form penawaran + pratinjau total.
 * Rumus total memakai lib/quotation.ts (salinan QuotationCalculator.php),
 * tetapi angka final tetap dihitung ulang server saat disimpan.
 */
const props = defineProps<{ products: ProductOption[]; rules: QuotationRules; errors: Record<string, string | undefined> }>();
const lines = defineModel<QuotationLine[]>({ required: true });

const byId = computed(() => new Map(props.products.map((p) => [p.id, p])));
const used = computed(() => new Set(lines.value.map((l) => l.product_id)));

function add() {
    lines.value.push({ product_id: null, description: null, quantity: 1, unit_price: null, discount_percent: 0 });
}
function remove(i: number) {
    lines.value.splice(i, 1);
}
/** Pilih produk -> harga standar terisi sebagai saran (masih bisa diubah). */
function pick(line: QuotationLine) {
    const p = line.product_id ? byId.value.get(line.product_id) : null;
    if (p) line.unit_price = p.price;
}

const numeric = (l: QuotationLine) => ({ quantity: l.quantity ?? 0, unit_price: l.unit_price ?? 0, discount_percent: l.discount_percent ?? 0 });
const totals = computed(() => quotationTotals(lines.value.map(numeric), props.rules.tax_rate));
const needsApproval = computed(() => totals.value.max_discount_percent > props.rules.approval_threshold);
</script>

<template>
    <div>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th class="min-w-64">Produk</th>
                        <th class="w-24 text-right">Jumlah</th>
                        <th class="w-40 text-right">Harga satuan</th>
                        <th class="w-24 text-right">Diskon %</th>
                        <th class="w-36 text-right">Total</th>
                        <th class="w-10"><span class="sr-only">Hapus</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, i) in lines" :key="i" :data-line="i">
                        <td>
                            <select v-model="line.product_id" class="input" :aria-label="`Produk baris ${i + 1}`" @change="pick(line)">
                                <option :value="null" disabled>Pilih produk</option>
                                <option v-for="p in products" :key="p.id" :value="p.id" :disabled="used.has(p.id) && p.id !== line.product_id">
                                    {{ p.sku }} · {{ p.name }}
                                </option>
                            </select>
                            <input
                                v-model="line.description"
                                class="mt-1.5 input text-xs"
                                :aria-label="`Keterangan baris ${i + 1}`"
                                placeholder="Keterangan di dokumen (kosong = nama produk)"
                            />
                            <p v-if="errors[`items.${i}.product_id`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.product_id`] }}</p>
                        </td>
                        <td>
                            <input v-model.number="line.quantity" type="number" min="1" class="input text-right" :aria-label="`Jumlah baris ${i + 1}`" />
                            <p class="mt-1 text-right text-xs text-slate-500">{{ line.product_id ? byId.get(line.product_id)?.unit : '' }}</p>
                            <p v-if="errors[`items.${i}.quantity`]" class="text-xs text-red-600">{{ errors[`items.${i}.quantity`] }}</p>
                        </td>
                        <td>
                            <input
                                v-model.number="line.unit_price"
                                type="number"
                                min="0"
                                step="1000"
                                class="input text-right"
                                :aria-label="`Harga baris ${i + 1}`"
                            />
                            <p v-if="errors[`items.${i}.unit_price`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.unit_price`] }}</p>
                        </td>
                        <td>
                            <input
                                v-model.number="line.discount_percent"
                                type="number"
                                min="0"
                                :max="rules.max_discount"
                                step="0.5"
                                class="input text-right"
                                :class="(line.discount_percent ?? 0) > rules.approval_threshold ? 'border-amber-400 bg-amber-50' : ''"
                                :aria-label="`Diskon baris ${i + 1}`"
                            />
                            <p v-if="errors[`items.${i}.discount_percent`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.discount_percent`] }}</p>
                        </td>
                        <td class="pt-5 text-right font-medium tabular-nums">
                            {{ formatRupiah(lineTotal(numeric(line).quantity, numeric(line).unit_price, numeric(line).discount_percent)) }}
                        </td>
                        <td class="pt-4">
                            <button
                                type="button"
                                class="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                :aria-label="`Hapus baris ${i + 1}`"
                                :disabled="lines.length === 1"
                                @click="remove(i)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="errors.items" class="mt-2 text-sm text-red-600">{{ errors.items }}</p>
        <button type="button" class="mt-3 btn-secondary" :disabled="lines.length >= rules.max_lines" @click="add">
            <Plus class="h-4 w-4" /> Tambah produk
        </button>

        <div class="mt-5 flex flex-col-reverse gap-4 sm:flex-row sm:items-start sm:justify-between">
            <p v-if="needsApproval" class="flex max-w-sm gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-800" role="status">
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                Ada diskon di atas {{ formatPercent(rules.approval_threshold) }}. Setelah diajukan, penawaran menunggu persetujuan manajer.
            </p>
            <span v-else />
            <dl class="w-full max-w-xs space-y-1.5 text-sm" data-testid="totals">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Subtotal</dt>
                    <dd class="tabular-nums">{{ formatRupiah(totals.subtotal) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Diskon</dt>
                    <dd class="tabular-nums">−{{ formatRupiah(totals.discount_total) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">PPN {{ formatPercent(rules.tax_rate) }}</dt>
                    <dd class="tabular-nums">{{ formatRupiah(totals.tax_amount) }}</dd>
                </div>
                <div class="flex justify-between border-t border-slate-200 pt-1.5 text-base font-semibold">
                    <dt>Total</dt>
                    <dd class="tabular-nums" data-testid="grand-total">{{ formatRupiah(totals.total) }}</dd>
                </div>
            </dl>
        </div>
    </div>
</template>

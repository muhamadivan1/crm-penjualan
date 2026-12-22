<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi form penawaran. Total TIDAK dikirim dari browser; server menghitung sendiri.
 */
class QuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation
            ? $this->user()->can('update', $quotation)
            : $this->user()->can('update', $this->route('deal'));
    }

    public function rules(): array
    {
        return [
            'valid_until' => ['required', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('crm.max_quotation_lines')],
            'items.*.product_id' => ['required', 'distinct', Rule::exists('products', 'id')->where('is_active', true)],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'items.*.discount_percent' => ['required', 'numeric', 'min:0', 'max:'.config('crm.max_discount_percent')],
            'and_submit' => ['boolean'], // simpan lalu langsung ajukan
        ];
    }

    public function attributes(): array
    {
        return [
            'valid_until' => 'berlaku sampai',
            'items' => 'produk',
            'items.*.product_id' => 'produk',
            'items.*.quantity' => 'jumlah',
            'items.*.unit_price' => 'harga',
            'items.*.discount_percent' => 'diskon',
        ];
    }

    public function messages(): array
    {
        return ['items.*.product_id.distinct' => 'Produk yang sama tidak boleh muncul dua kali. Gabungkan jumlahnya.'];
    }
}

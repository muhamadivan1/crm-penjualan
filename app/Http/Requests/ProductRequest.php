<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isManager();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['sku' => strtoupper(trim((string) $this->input('sku')))]);
    }

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('products', 'sku')->ignore($this->route('product'))],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'unit' => ['required', Rule::in(config('crm.units'))],
            'price' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama produk', 'unit' => 'satuan', 'price' => 'harga'];
    }

    public function messages(): array
    {
        return ['sku.regex' => 'SKU hanya boleh huruf besar, angka, dan tanda minus.'];
    }
}

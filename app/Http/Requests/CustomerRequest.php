<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer === null || $this->user()->can('update', $customer);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150', Rule::unique('customers', 'name')->ignore($this->route('customer'))],
            'industry' => ['nullable', Rule::in(config('crm.industries'))],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'website' => ['nullable', 'string', 'max:150'],
            // Hanya manajer yang boleh menentukan pemilik akun; sales otomatis menjadi pemilik
            'owner_id' => [Rule::requiredIf($this->user()->isManager()), 'nullable', Rule::exists('users', 'id')->where('is_active', true)],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama perusahaan', 'industry' => 'industri', 'city' => 'kota', 'owner_id' => 'pemilik akun'];
    }

    public function messages(): array
    {
        return ['name.unique' => 'Pelanggan dengan nama ini sudah terdaftar. Cari dulu di daftar pelanggan agar tidak dobel.'];
    }
}

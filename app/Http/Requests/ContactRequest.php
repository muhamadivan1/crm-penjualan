<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer') ?? $this->route('contact')?->customer;

        return $this->user()->can('update', $customer);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'position' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'is_primary' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama', 'position' => 'jabatan', 'phone' => 'telepon'];
    }
}

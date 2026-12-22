<?php

namespace App\Http\Requests;

use App\Enums\DealStage;
use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DealRequest extends FormRequest
{
    public function authorize(): bool
    {
        $deal = $this->route('deal');

        return $deal === null || $this->user()->can('update', $deal);
    }

    public function rules(): array
    {
        $creating = $this->route('deal') === null;

        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'customer_id' => [$creating ? 'required' : 'prohibited', Rule::exists('customers', 'id')->where('is_active', true)],
            'contact_id' => ['nullable', 'integer'],
            'amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'expected_close_date' => ['nullable', 'date'],
            'source' => ['nullable', Rule::in(config('crm.sources'))],
            'stage' => [$creating ? 'nullable' : 'prohibited', Rule::in(array_map(fn ($s) => $s->value, DealStage::open()))],
            // Sales selalu menjadi pemilik deal yang dibuatnya; manajer boleh memilih pemilik
            'owner_id' => [$creating && $this->user()->isManager() ? 'required' : 'prohibited', Rule::exists('users', 'id')->where('is_active', true)],
        ];
    }

    /** Kontak harus milik pelanggan deal ini. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $contactId = $this->input('contact_id');
            if (! $contactId) {
                return;
            }
            $customerId = $this->route('deal')?->customer_id ?? $this->input('customer_id');
            if (! Contact::query()->whereKey($contactId)->where('customer_id', $customerId)->exists()) {
                $validator->errors()->add('contact_id', 'Kontak tidak terdaftar pada pelanggan ini.');
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'title' => 'judul deal', 'customer_id' => 'pelanggan', 'amount' => 'estimasi nilai',
            'expected_close_date' => 'perkiraan closing', 'source' => 'sumber', 'owner_id' => 'pemilik',
        ];
    }
}

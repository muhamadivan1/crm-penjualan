<?php

namespace App\Http\Requests;

use App\Enums\ActivityType;
use App\Models\Deal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $activity = $this->route('activity');

        return $activity === null || $this->user()->can('update', $activity);
    }

    public function rules(): array
    {
        $creating = $this->route('activity') === null;

        return [
            'type' => ['required', Rule::enum(ActivityType::class)],
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['required', 'date'],
            'customer_id' => [$creating ? 'required' : 'prohibited', Rule::exists('customers', 'id')],
            'deal_id' => [$creating ? 'nullable' : 'prohibited', 'integer'],
        ];
    }

    /** Deal (jika diisi) harus milik pelanggan yang sama dan boleh diakses pengguna. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $this->input('deal_id')) {
                return;
            }
            $deal = Deal::query()->find($this->input('deal_id'));
            if (! $deal || $deal->customer_id !== (int) $this->input('customer_id') || ! $this->user()->can('view', $deal)) {
                $validator->errors()->add('deal_id', 'Deal tidak valid untuk pelanggan ini.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['type' => 'jenis', 'subject' => 'judul', 'due_at' => 'jadwal', 'customer_id' => 'pelanggan'];
    }
}

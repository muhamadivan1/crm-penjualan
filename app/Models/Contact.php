<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Orang yang bisa dihubungi di perusahaan pelanggan (PIC). */
class Contact extends Model
{
    protected $attributes = ['is_primary' => false];

    protected $fillable = ['customer_id', 'name', 'position', 'phone', 'email', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

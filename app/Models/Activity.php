<?php

namespace App\Models;

use App\Enums\ActivityType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aktivitas follow-up (telepon, pertemuan, email, tugas) yang terjadwal.
 *
 * @property ActivityType $type
 */
class Activity extends Model
{
    protected $fillable = ['customer_id', 'deal_id', 'owner_id', 'type', 'subject', 'notes', 'due_at', 'done_at', 'outcome'];

    protected function casts(): array
    {
        return ['type' => ActivityType::class, 'due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Deal, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('done_at');
    }

    /** Belum selesai dan jatuh temponya sudah lewat. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereNull('done_at')->where('due_at', '<', now());
    }

    public function isOverdue(): bool
    {
        return $this->done_at === null && $this->due_at->isPast();
    }
}

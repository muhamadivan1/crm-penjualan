<?php

namespace App\Models;

use App\Enums\QuotationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penawaran harga untuk satu deal. Total selalu dihitung server (QuotationCalculator),
 * angka dari browser tidak pernah dipercaya.
 *
 * @property QuotationStatus $status
 */
class Quotation extends Model
{
    protected $fillable = [
        'number', 'deal_id', 'created_by', 'status', 'valid_until', 'subtotal', 'discount_total', 'tax_rate', 'tax_amount',
        'total', 'max_discount_percent', 'notes', 'approved_by', 'submitted_at', 'approved_at', 'sent_at', 'decided_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'status' => QuotationStatus::class,
            'valid_until' => 'date',
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'tax_rate' => 'float',
            'tax_amount' => 'integer',
            'total' => 'integer',
            'max_discount_percent' => 'float',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Deal, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<QuotationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('id');
    }

    /** Diskon tertinggi melebihi batas -> harus disetujui manajer sebelum dikirim. */
    public function needsApproval(): bool
    {
        return $this->max_discount_percent > (float) config('crm.discount_approval_threshold');
    }
}

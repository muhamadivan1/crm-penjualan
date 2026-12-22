<?php

namespace App\Models;

use App\Enums\DealStage;
use App\Enums\QuotationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Peluang penjualan (opportunity). Perubahan tahap WAJIB lewat DealService
 * supaya riwayat tahap, optimistic locking, dan notifikasi selalu konsisten.
 *
 * @property DealStage $stage
 */
class Deal extends Model
{
    /** Nilai default sama dengan default kolom DB, agar model yang baru dibuat langsung punya nilainya. */
    protected $attributes = ['stage' => 'prospecting', 'amount' => 0, 'lock_version' => 0];

    protected $fillable = [
        'number', 'title', 'customer_id', 'contact_id', 'owner_id', 'stage', 'amount', 'expected_close_date',
        'source', 'lost_reason', 'lost_note', 'won_quotation_id', 'stage_changed_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'stage' => DealStage::class,
            'amount' => 'integer',
            'expected_close_date' => 'date',
            'stage_changed_at' => 'datetime',
            'closed_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<DealStageHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(DealStageHistory::class)->orderBy('id');
    }

    /** @return HasMany<Quotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderByDesc('id');
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** Deal yang masih berjalan (belum menang/kalah). */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('stage', array_map(fn (DealStage $s) => $s->value, DealStage::open()));
    }

    /** Sales hanya melihat deal miliknya; manajer melihat semua. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isManager() ? $query : $query->where('owner_id', $user->id);
    }

    /** Nilai tertimbang = nilai × peluang tahap (untuk perkiraan pendapatan). */
    public function weightedAmount(): int
    {
        return intdiv($this->amount * $this->stage->probability(), 100);
    }

    public function hasOpenQuotation(): bool
    {
        return $this->quotations()->whereIn('status', array_map(fn ($s) => $s->value, QuotationStatus::openStatuses()))->exists();
    }
}

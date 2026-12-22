<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Perusahaan pelanggan / calon pelanggan. Satu pelanggan dipegang satu sales (owner). */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['code', 'name', 'industry', 'city', 'address', 'phone', 'email', 'website', 'owner_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class)->orderByDesc('is_primary')->orderBy('name');
    }

    /** @return HasMany<Deal, $this> */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** Kode berikutnya: CUS-0001, CUS-0002, ... (dipanggil di dalam transaksi). */
    public static function nextCode(): string
    {
        $last = static::query()->orderByDesc('code')->lockForUpdate()->value('code');

        return 'CUS-'.str_pad((string) ($last ? ((int) substr($last, 4)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}

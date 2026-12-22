<?php

namespace App\Models;

use App\Enums\DealStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Jejak perpindahan tahap deal. Append-only: baris yang sudah ditulis
 * tidak boleh diubah atau dihapus (dijaga di event model di bawah).
 */
class DealStageHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['deal_id', 'from_stage', 'to_stage', 'amount', 'user_id', 'note'];

    protected function casts(): array
    {
        return ['from_stage' => DealStage::class, 'to_stage' => DealStage::class, 'amount' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat tahap deal tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat tahap deal tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

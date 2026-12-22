<?php

namespace App\Enums;

/**
 * Status penawaran harga (quotation) sebagai state machine kecil:
 *
 *   draft ──ajukan──> pending_approval ──setujui──> approved ──kirim──> sent ──> accepted / rejected / expired
 *     │  (diskon ≤ batas langsung approved)  │tolak ──> draft (dengan catatan)
 *     └─────────────── cancelled (bisa dari draft s.d. sent)
 */
enum QuotationStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::PendingApproval => 'Menunggu Persetujuan',
            self::Approved => 'Siap Dikirim',
            self::Sent => 'Terkirim',
            self::Accepted => 'Diterima',
            self::Rejected => 'Ditolak Pelanggan',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /** Penawaran yang masih "hidup" (belum final). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Draft, self::PendingApproval, self::Approved, self::Sent], true);
    }

    public function canEdit(): bool
    {
        return $this === self::Draft;
    }

    public function canCancel(): bool
    {
        return $this->isOpen();
    }

    /** @return list<self> */
    public static function openStatuses(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isOpen()));
    }
}

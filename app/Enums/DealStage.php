<?php

namespace App\Enums;

/**
 * Tahap pipeline penjualan.
 *
 * Empat tahap pertama adalah tahap "terbuka" yang boleh dipindah maju-mundur
 * (drag di papan kanban). Won dan Lost adalah tahap akhir:
 *  - Won HANYA lewat penawaran yang diterima pelanggan, supaya nilai deal yang
 *    menang selalu sama dengan dokumen penawaran (bukan angka ketikan bebas).
 *  - Lost wajib menyertakan alasan, dan hanya manajer yang boleh membukanya lagi.
 */
enum DealStage: string
{
    case Prospecting = 'prospecting';
    case Qualification = 'qualification';
    case Proposal = 'proposal';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Prospecting => 'Prospek',
            self::Qualification => 'Kualifikasi',
            self::Proposal => 'Proposal',
            self::Negotiation => 'Negosiasi',
            self::Won => 'Menang',
            self::Lost => 'Kalah',
        };
    }

    /** Peluang menang (persen) untuk menghitung nilai pipeline tertimbang (weighted forecast). */
    public function probability(): int
    {
        return match ($this) {
            self::Prospecting => 10,
            self::Qualification => 25,
            self::Proposal => 50,
            self::Negotiation => 75,
            self::Won => 100,
            self::Lost => 0,
        };
    }

    public function isOpen(): bool
    {
        return ! $this->isClosed();
    }

    public function isClosed(): bool
    {
        return $this === self::Won || $this === self::Lost;
    }

    /** Urutan tahap (dipakai untuk cek "maju" saat penawaran dikirim). */
    public function order(): int
    {
        return array_search($this, self::cases(), true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Prospecting, self::Qualification, self::Proposal, self::Negotiation];
    }

    /**
     * Apakah pindah tahap manual (tanpa penawaran) diizinkan.
     * Tahap terbuka -> tahap terbuka lain atau Lost. Won tidak pernah lewat jalur ini.
     */
    public function canMoveTo(self $to): bool
    {
        return $this->isOpen() && $to !== $this && $to !== self::Won;
    }
}

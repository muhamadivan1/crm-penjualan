<?php

namespace App\Services;

use App\Enums\QuotationStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\CrmNotification;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Siklus hidup penawaran harga (lihat diagram di App\Enums\QuotationStatus).
 *
 * Aturan bisnis utama:
 *  - Total dihitung ulang di server dari baris barang (QuotationCalculator).
 *  - Diskon baris > batas (config crm.discount_approval_threshold) wajib disetujui manajer,
 *    dan manajer tidak boleh menyetujui penawaran buatannya sendiri (pemisahan tugas).
 *  - Penawaran yang diterima memenangkan deal; penawaran lain di deal itu otomatis dibatalkan.
 */
class QuotationService
{
    public function __construct(private DealService $deals) {}

    /**
     * @param  list<array{product_id:int, quantity:int, unit_price:int, discount_percent:float|int, description?:string|null}>  $lines
     * @param  array{valid_until?:string|null, notes?:string|null}  $data
     */
    public function create(Deal $deal, array $lines, array $data, User $by): Quotation
    {
        $this->ensureDealOpen($deal);

        return DB::transaction(function () use ($deal, $lines, $data, $by) {
            $quotation = $deal->quotations()->create([
                'number' => DocumentNumber::next(Quotation::class, 'QUO'),
                'created_by' => $by->id,
                'status' => QuotationStatus::Draft,
                'valid_until' => $data['valid_until'] ?? now()->addDays(config('crm.quotation_valid_days'))->toDateString(),
                'tax_rate' => config('crm.tax_rate'),
                'notes' => $data['notes'] ?? null,
            ]);
            $this->replaceItems($quotation, $lines);

            return $quotation;
        });
    }

    /** @param  list<array<string, mixed>>  $lines */
    public function update(Quotation $quotation, array $lines, array $data): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::Draft, 'Hanya penawaran draf yang bisa diubah.');

        return DB::transaction(function () use ($quotation, $lines, $data) {
            $quotation->update(['valid_until' => $data['valid_until'], 'notes' => $data['notes'] ?? null]);
            $this->replaceItems($quotation, $lines);

            return $quotation;
        });
    }

    /** Ajukan: diskon kecil langsung siap dikirim, diskon besar menunggu manajer. */
    public function submit(Quotation $quotation, User $by): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::Draft, 'Penawaran ini sudah diajukan.');
        $this->ensureDealOpen($quotation->deal);
        if ($quotation->valid_until->lt(today())) {
            throw ValidationException::withMessages(['valid_until' => 'Tanggal berlaku sudah lewat. Ubah dulu tanggal berlakunya.']);
        }

        if (! $quotation->needsApproval()) {
            $quotation->update(['status' => QuotationStatus::Approved, 'submitted_at' => now(), 'approved_at' => now(), 'review_note' => null]);

            return $quotation;
        }

        $quotation->update(['status' => QuotationStatus::PendingApproval, 'submitted_at' => now(), 'review_note' => null]);

        $managers = User::activeWithRole(Role::Manager)->where('id', '!=', $by->id)->get();
        Notification::send($managers, new CrmNotification(
            'quotation_pending',
            'Persetujuan diskon dibutuhkan',
            "{$by->name} mengajukan {$quotation->number} dengan diskon hingga {$this->percent($quotation->max_discount_percent)}.",
            'quotations.show',
            ['quotation' => $quotation->id],
        ));

        return $quotation;
    }

    public function approve(Quotation $quotation, User $manager): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::PendingApproval, 'Penawaran ini tidak sedang menunggu persetujuan.');
        if ($quotation->created_by === $manager->id) {
            throw ValidationException::withMessages(['status' => 'Anda tidak boleh menyetujui penawaran buatan sendiri. Minta manajer lain.']);
        }

        $quotation->update(['status' => QuotationStatus::Approved, 'approved_by' => $manager->id, 'approved_at' => now()]);
        $this->notifyCreator($quotation, 'quotation_approved', 'Diskon disetujui', "{$manager->name} menyetujui {$quotation->number}. Penawaran siap dikirim ke pelanggan.");

        return $quotation;
    }

    /** Manajer menolak diskon -> kembali ke draf dengan catatan perbaikan. */
    public function rejectDiscount(Quotation $quotation, User $manager, string $note): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::PendingApproval, 'Penawaran ini tidak sedang menunggu persetujuan.');

        $quotation->update(['status' => QuotationStatus::Draft, 'review_note' => $note, 'submitted_at' => null]);
        $this->notifyCreator($quotation, 'quotation_returned', 'Diskon perlu direvisi', "{$manager->name} mengembalikan {$quotation->number}: {$note}");

        return $quotation;
    }

    /** Tandai sudah dikirim ke pelanggan (email/WA di luar sistem). */
    public function markSent(Quotation $quotation, User $by): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::Approved, 'Penawaran harus berstatus "Siap Dikirim".');
        $this->ensureDealOpen($quotation->deal);
        $this->ensureNotExpired($quotation);

        return DB::transaction(function () use ($quotation, $by) {
            $quotation->update(['status' => QuotationStatus::Sent, 'sent_at' => now()]);
            $this->deals->syncWithSentQuotation($quotation->deal, $quotation, $by);

            return $quotation;
        });
    }

    /** Pelanggan menyetujui penawaran -> deal menang. */
    public function accept(Quotation $quotation, User $by): Quotation
    {
        return DB::transaction(function () use ($quotation, $by) {
            // Kunci baris deal: dua penawaran di deal yang sama tidak boleh sama-sama diterima
            $deal = Deal::query()->lockForUpdate()->findOrFail($quotation->deal_id);
            $quotation->refresh();

            $this->ensureStatus($quotation, QuotationStatus::Sent, 'Hanya penawaran yang sudah dikirim yang bisa ditandai diterima.');
            $this->ensureDealOpen($deal);
            $this->ensureNotExpired($quotation);

            $quotation->update(['status' => QuotationStatus::Accepted, 'decided_at' => now()]);
            $deal->quotations()
                ->whereKeyNot($quotation->id)
                ->whereIn('status', array_map(fn ($s) => $s->value, QuotationStatus::openStatuses()))
                ->update(['status' => QuotationStatus::Cancelled->value, 'decided_at' => now(), 'review_note' => "Digantikan {$quotation->number}"]);

            $this->deals->markWon($deal, $quotation, $by);

            return $quotation;
        });
    }

    /** Pelanggan menolak penawaran. Deal tetap terbuka (sales bisa membuat revisi). */
    public function markRejected(Quotation $quotation, string $note): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::Sent, 'Hanya penawaran yang sudah dikirim yang bisa ditandai ditolak.');
        $quotation->update(['status' => QuotationStatus::Rejected, 'decided_at' => now(), 'review_note' => $note]);

        return $quotation;
    }

    public function cancel(Quotation $quotation): Quotation
    {
        if (! $quotation->status->canCancel()) {
            throw ValidationException::withMessages(['status' => 'Penawaran ini sudah final dan tidak bisa dibatalkan.']);
        }
        $quotation->update(['status' => QuotationStatus::Cancelled, 'decided_at' => now()]);

        return $quotation;
    }

    /** Buat revisi: salin baris penawaran lama menjadi draf baru (nomor baru). */
    public function duplicate(Quotation $quotation, User $by): Quotation
    {
        $quotation->loadMissing('items', 'deal');
        $lines = $quotation->items->map(fn ($i) => $i->only('product_id', 'description', 'quantity', 'unit_price', 'discount_percent'))->all();

        return $this->create($quotation->deal, $lines, ['notes' => $quotation->notes], $by);
    }

    /**
     * Dijalankan scheduler tiap malam: penawaran terkirim/siap kirim yang lewat masa berlaku
     * menjadi kedaluwarsa, lalu pembuatnya diberi tahu.
     */
    public function expireOverdue(): int
    {
        $expired = Quotation::query()
            ->whereIn('status', [QuotationStatus::Approved->value, QuotationStatus::Sent->value])
            ->whereDate('valid_until', '<', today())
            ->get();

        foreach ($expired as $quotation) {
            $quotation->update(['status' => QuotationStatus::Expired, 'decided_at' => now()]);
            $this->notifyCreator($quotation, 'quotation_expired', 'Penawaran kedaluwarsa', "{$quotation->number} melewati masa berlaku. Buat revisi jika pelanggan masih berminat.");
        }

        return $expired->count();
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function replaceItems(Quotation $quotation, array $lines): void
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Penawaran minimal berisi satu produk.']);
        }

        $quotation->items()->delete();

        // Deskripsi kosong diisi nama produk agar dokumen cetak tetap jelas
        $names = Product::query()->whereIn('id', array_column($lines, 'product_id'))->pluck('name', 'id');
        $normalized = array_map(fn ($l) => [
            'product_id' => (int) $l['product_id'],
            'description' => ($l['description'] ?? null) ?: $names[$l['product_id']] ?? null,
            'quantity' => (int) $l['quantity'],
            'unit_price' => (int) $l['unit_price'],
            'discount_percent' => round((float) ($l['discount_percent'] ?? 0), 2),
        ], $lines);

        $totals = QuotationCalculator::totals($normalized, $quotation->tax_rate);
        foreach ($normalized as $i => $line) {
            $quotation->items()->create([...$line, 'line_total' => $totals['lines'][$i]]);
        }

        $quotation->update([
            'subtotal' => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'tax_amount' => $totals['tax_amount'],
            'total' => $totals['total'],
            'max_discount_percent' => $totals['max_discount_percent'],
        ]);
    }

    private function ensureStatus(Quotation $quotation, QuotationStatus $expected, string $message): void
    {
        if ($quotation->status !== $expected) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function ensureDealOpen(Deal $deal): void
    {
        if ($deal->stage->isClosed()) {
            throw ValidationException::withMessages(['status' => "Deal {$deal->number} sudah {$deal->stage->label()}, penawaran tidak bisa diproses."]);
        }
    }

    private function ensureNotExpired(Quotation $quotation): void
    {
        if ($quotation->valid_until->lt(today())) {
            throw ValidationException::withMessages(['status' => 'Penawaran sudah melewati masa berlaku. Buat revisi baru.']);
        }
    }

    private function notifyCreator(Quotation $quotation, string $kind, string $title, string $message): void
    {
        $quotation->loadMissing('creator');
        if ($quotation->creator->is_active) {
            $quotation->creator->notify(new CrmNotification($kind, $title, $message, 'quotations.show', ['quotation' => $quotation->id]));
        }
    }

    private function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',').'%';
    }
}

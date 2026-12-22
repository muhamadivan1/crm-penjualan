<?php

namespace App\Services;

use App\Enums\DealStage;
use App\Enums\QuotationStatus;
use App\Enums\Role;
use App\Exceptions\StaleDealException;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\CrmNotification;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan tahap deal lewat kelas ini, sehingga tiga hal selalu terjadi bersamaan:
 *  1. aturan transisi dicek (DealStage::canMoveTo),
 *  2. riwayat tahap ditulis (deal_stage_histories, append-only),
 *  3. optimistic locking: update hanya berhasil jika lock_version masih sama
 *     dengan yang dilihat pengguna saat membuka halaman.
 */
class DealService
{
    /** @param  array<string, mixed>  $data */
    public function create(array $data, User $by): Deal
    {
        $stage = DealStage::from($data['stage'] ?? DealStage::Prospecting->value);
        if ($stage->isClosed()) {
            throw ValidationException::withMessages(['stage' => 'Deal baru harus dimulai dari tahap yang masih terbuka.']);
        }

        $deal = DB::transaction(function () use ($data, $stage, $by) {
            $deal = Deal::create([
                ...$data,
                'number' => DocumentNumber::next(Deal::class, 'DL'),
                'stage' => $stage,
                'stage_changed_at' => now(),
            ]);
            $this->log($deal, null, $stage, $by, 'Deal dibuat');

            return $deal;
        });

        // Manajer membuat deal untuk sales lain -> beri tahu pemiliknya
        if ($deal->owner_id !== $by->id) {
            $this->notifyAssigned($deal, $by);
        }

        return $deal;
    }

    /**
     * Pindah tahap manual (papan kanban / tombol di detail deal).
     *
     * @param  int  $expectedVersion  lock_version yang dilihat pengguna saat halaman dimuat
     */
    public function moveStage(Deal $deal, DealStage $to, int $expectedVersion, User $by, ?string $lostReason = null, ?string $note = null): Deal
    {
        if ($deal->lock_version !== $expectedVersion) {
            throw new StaleDealException($deal->number);
        }
        if ($to === DealStage::Won) {
            throw ValidationException::withMessages(['stage' => 'Deal hanya bisa dimenangkan dengan menandai penawaran "Diterima" pelanggan.']);
        }
        if (! $deal->stage->canMoveTo($to)) {
            throw ValidationException::withMessages(['stage' => "Deal pada tahap {$deal->stage->label()} tidak bisa dipindah ke {$to->label()}."]);
        }
        if ($to === DealStage::Lost && ! in_array($lostReason, config('crm.lost_reasons'), true)) {
            throw ValidationException::withMessages(['lost_reason' => 'Pilih alasan deal kalah.']);
        }

        return DB::transaction(function () use ($deal, $to, $expectedVersion, $by, $lostReason, $note) {
            $from = $deal->stage;
            $changes = ['stage' => $to->value, 'stage_changed_at' => now()];
            if ($to === DealStage::Lost) {
                $changes += ['lost_reason' => $lostReason, 'lost_note' => $note, 'closed_at' => now()];
            }

            $this->guardedUpdate($deal, $expectedVersion, $changes);
            $this->log($deal, $from, $to, $by, $to === DealStage::Lost ? trim("{$lostReason}. {$note}", '. ') : $note);

            // Deal kalah -> semua penawaran yang masih berjalan ikut dibatalkan
            if ($to === DealStage::Lost) {
                $deal->quotations()
                    ->whereIn('status', array_map(fn ($s) => $s->value, QuotationStatus::openStatuses()))
                    ->update(['status' => QuotationStatus::Cancelled->value, 'decided_at' => now(), 'review_note' => 'Dibatalkan otomatis: deal kalah']);
            }

            return $deal->refresh();
        });
    }

    /** Buka kembali deal yang kalah (khusus manajer, dicek di DealPolicy). */
    public function reopen(Deal $deal, User $by): Deal
    {
        if ($deal->stage !== DealStage::Lost) {
            throw ValidationException::withMessages(['stage' => 'Hanya deal yang kalah yang bisa dibuka kembali.']);
        }

        return DB::transaction(function () use ($deal, $by) {
            $this->guardedUpdate($deal, $deal->lock_version, [
                'stage' => DealStage::Qualification->value, 'stage_changed_at' => now(),
                'lost_reason' => null, 'lost_note' => null, 'closed_at' => null,
            ]);
            $this->log($deal, DealStage::Lost, DealStage::Qualification, $by, 'Dibuka kembali oleh manajer');

            return $deal->refresh();
        });
    }

    /** Pindahkan deal (beserta aktivitas yang belum selesai) ke sales lain. */
    public function reassign(Deal $deal, User $newOwner, User $by): Deal
    {
        if ($newOwner->id === $deal->owner_id) {
            return $deal;
        }
        if (! $newOwner->is_active) {
            throw ValidationException::withMessages(['owner_id' => 'Pengguna tujuan tidak aktif.']);
        }

        DB::transaction(function () use ($deal, $newOwner) {
            $this->guardedUpdate($deal, $deal->lock_version, ['owner_id' => $newOwner->id]);
            Activity::query()->where('deal_id', $deal->id)->whereNull('done_at')->update(['owner_id' => $newOwner->id]);
        });
        $deal->refresh();
        $this->notifyAssigned($deal, $by);

        return $deal;
    }

    /**
     * Dipanggil QuotationService saat penawaran diterima pelanggan.
     * Nilai deal dikunci = total penawaran yang diterima.
     */
    public function markWon(Deal $deal, Quotation $quotation, User $by): void
    {
        $from = $deal->stage;
        $this->guardedUpdate($deal, $deal->lock_version, [
            'stage' => DealStage::Won->value, 'stage_changed_at' => now(), 'closed_at' => now(),
            'amount' => $quotation->total, 'won_quotation_id' => $quotation->id,
        ]);
        $deal->refresh()->loadMissing('customer', 'owner');
        $this->log($deal, $from, DealStage::Won, $by, "Penawaran {$quotation->number} diterima pelanggan");

        $managers = User::activeWithRole(Role::Manager)->where('id', '!=', $by->id)->get();
        Notification::send($managers, new CrmNotification(
            'deal_won',
            'Deal menang 🎉',
            "{$deal->title} ({$deal->customer->name}) senilai Rp ".number_format($deal->amount, 0, ',', '.')." dimenangkan {$deal->owner->name}.",
            'deals.show',
            ['deal' => $deal->id],
        ));
    }

    /**
     * Penawaran dikirim -> deal yang masih di Prospek/Kualifikasi otomatis maju ke Proposal,
     * dan estimasi nilai deal mengikuti total penawaran terbaru.
     */
    public function syncWithSentQuotation(Deal $deal, Quotation $quotation, User $by): void
    {
        $changes = ['amount' => $quotation->total];
        $advance = $deal->stage->order() < DealStage::Proposal->order();
        if ($advance) {
            $changes += ['stage' => DealStage::Proposal->value, 'stage_changed_at' => now()];
        }

        $from = $deal->stage;
        $this->guardedUpdate($deal, $deal->lock_version, $changes);
        $deal->refresh();
        if ($advance) {
            $this->log($deal, $from, DealStage::Proposal, $by, "Otomatis: penawaran {$quotation->number} dikirim");
        }
    }

    /**
     * UPDATE ... WHERE id = ? AND lock_version = ?  (optimistic locking).
     * Jika 0 baris berubah, berarti ada yang mengubah deal lebih dulu.
     *
     * @param  array<string, mixed>  $changes
     */
    private function guardedUpdate(Deal $deal, int $expectedVersion, array $changes): void
    {
        $affected = Deal::query()
            ->whereKey($deal->id)
            ->where('lock_version', $expectedVersion)
            ->update([...$changes, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);

        if ($affected === 0) {
            throw new StaleDealException($deal->number);
        }
    }

    private function log(Deal $deal, ?DealStage $from, DealStage $to, User $by, ?string $note): void
    {
        $deal->histories()->create([
            'from_stage' => $from, 'to_stage' => $to, 'amount' => $deal->amount, 'user_id' => $by->id, 'note' => $note ?: null,
        ]);
    }

    private function notifyAssigned(Deal $deal, User $by): void
    {
        $deal->loadMissing('owner');
        $deal->owner->notify(new CrmNotification(
            'deal_assigned',
            'Deal baru untuk Anda',
            "{$by->name} menyerahkan deal {$deal->number}: {$deal->title}.",
            'deals.show',
            ['deal' => $deal->id],
        ));
    }
}

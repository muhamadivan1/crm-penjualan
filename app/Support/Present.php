<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\Quotation;
use App\Models\User;

/**
 * Mengubah model menjadi array untuk props Inertia.
 * Satu bentuk data per jenis baris dipakai di semua halaman (dan ditiru persis oleh mode demo),
 * sehingga tipe TypeScript di resources/js/types cukup didefinisikan sekali.
 */
class Present
{
    /** Relasi yang perlu dimuat sebelum memanggil deal(). */
    public const DEAL_WITH = ['customer:id,name', 'owner:id,name'];

    public const ACTIVITY_WITH = ['customer:id,name', 'deal:id,number,title', 'owner:id,name'];

    public const QUOTATION_WITH = ['deal:id,number,title,customer_id,owner_id', 'deal.customer:id,name', 'creator:id,name'];

    public static function deal(Deal $d): array
    {
        return [
            'id' => $d->id,
            'number' => $d->number,
            'title' => $d->title,
            'stage' => $d->stage->value,
            'stage_label' => $d->stage->label(),
            'amount' => $d->amount,
            'weighted' => $d->weightedAmount(),
            'expected_close_date' => $d->expected_close_date?->toDateString(),
            // Perkiraan closing sudah lewat tapi deal belum ditutup -> perlu perhatian
            'is_stale' => $d->stage->isOpen() && $d->expected_close_date?->lt(today()) === true,
            'customer' => ['id' => $d->customer->id, 'name' => $d->customer->name],
            'owner' => ['id' => $d->owner->id, 'name' => $d->owner->name],
            'lock_version' => $d->lock_version,
            'closed_at' => $d->closed_at?->toIso8601String(),
            'updated_at' => $d->updated_at->toIso8601String(),
        ];
    }

    public static function activity(Activity $a, User $viewer): array
    {
        return [
            'id' => $a->id,
            'type' => $a->type->value,
            'type_label' => $a->type->label(),
            'subject' => $a->subject,
            'notes' => $a->notes,
            'due_at' => $a->due_at->toIso8601String(),
            'done_at' => $a->done_at?->toIso8601String(),
            'outcome' => $a->outcome,
            'is_overdue' => $a->isOverdue(),
            'customer' => ['id' => $a->customer->id, 'name' => $a->customer->name],
            'deal' => $a->deal ? ['id' => $a->deal->id, 'number' => $a->deal->number, 'title' => $a->deal->title] : null,
            'owner' => ['id' => $a->owner->id, 'name' => $a->owner->name],
            'can_update' => $viewer->isManager() || $a->owner_id === $viewer->id,
        ];
    }

    public static function quotation(Quotation $q): array
    {
        return [
            'id' => $q->id,
            'number' => $q->number,
            'status' => $q->status->value,
            'status_label' => $q->status->label(),
            'total' => $q->total,
            'max_discount_percent' => $q->max_discount_percent,
            'valid_until' => $q->valid_until->toDateString(),
            'created_at' => $q->created_at->toIso8601String(),
            'deal' => ['id' => $q->deal->id, 'number' => $q->deal->number, 'title' => $q->deal->title],
            'customer' => ['id' => $q->deal->customer->id, 'name' => $q->deal->customer->name],
            'creator' => $q->creator->name,
        ];
    }
}

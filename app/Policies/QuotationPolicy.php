<?php

namespace App\Policies;

use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\User;

/** Hak akses penawaran mengikuti hak akses deal-nya, ditambah aturan persetujuan diskon. */
class QuotationPolicy
{
    public function view(User $user, Quotation $quotation): bool
    {
        return $user->isManager() || $quotation->deal->owner_id === $user->id;
    }

    /** Ubah / ajukan / kirim / tandai hasil / batal: pemilik deal atau manajer. */
    public function update(User $user, Quotation $quotation): bool
    {
        return $this->view($user, $quotation) && $quotation->deal->stage->isOpen();
    }

    /** Setujui / tolak diskon: manajer selain pembuat penawaran. */
    public function approve(User $user, Quotation $quotation): bool
    {
        return $user->isManager()
            && $quotation->status === QuotationStatus::PendingApproval
            && $quotation->created_by !== $user->id;
    }
}

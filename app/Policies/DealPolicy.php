<?php

namespace App\Policies;

use App\Models\Deal;
use App\Models\User;

/**
 * Sales hanya boleh melihat & mengubah deal miliknya sendiri.
 * Manajer boleh semuanya, termasuk memindahkan deal ke sales lain dan membuka deal yang kalah.
 */
class DealPolicy
{
    public function view(User $user, Deal $deal): bool
    {
        return $user->isManager() || $deal->owner_id === $user->id;
    }

    /** Ubah data, pindah tahap, buat penawaran: hanya selama deal masih terbuka. */
    public function update(User $user, Deal $deal): bool
    {
        return $this->view($user, $deal) && $deal->stage->isOpen();
    }

    public function reassign(User $user, Deal $deal): bool
    {
        return $user->isManager() && $deal->stage->isOpen();
    }

    public function reopen(User $user, Deal $deal): bool
    {
        return $user->isManager() && $deal->stage->value === 'lost';
    }
}

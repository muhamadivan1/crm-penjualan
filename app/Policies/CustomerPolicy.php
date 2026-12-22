<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

/**
 * Data pelanggan bisa dilihat semua sales (agar tidak ada dua sales mendekati
 * perusahaan yang sama tanpa tahu), tetapi hanya pemilik akun atau manajer yang boleh mengubahnya.
 */
class CustomerPolicy
{
    public function update(User $user, Customer $customer): bool
    {
        return $user->isManager() || $customer->owner_id === $user->id;
    }
}

<?php

namespace App\Support;

use App\Enums\ActivityType;
use App\Enums\DealStage;
use App\Enums\QuotationStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;

/**
 * Daftar pilihan (dropdown) yang dipakai banyak halaman.
 * Dikumpulkan di satu tempat agar bentuk datanya konsisten.
 */
class Options
{
    /** @return list<array{value:string, label:string, probability:int}> */
    public static function stages(bool $openOnly = false): array
    {
        $cases = $openOnly ? DealStage::open() : DealStage::cases();

        return array_map(fn (DealStage $s) => ['value' => $s->value, 'label' => $s->label(), 'probability' => $s->probability()], $cases);
    }

    /** @return list<array{value:string, label:string}> */
    public static function quotationStatuses(): array
    {
        return array_map(fn (QuotationStatus $s) => ['value' => $s->value, 'label' => $s->label()], QuotationStatus::cases());
    }

    /** @return list<array{value:string, label:string}> */
    public static function activityTypes(): array
    {
        return array_map(fn (ActivityType $t) => ['value' => $t->value, 'label' => $t->label()], ActivityType::cases());
    }

    /** Pengguna aktif yang bisa memegang deal/pelanggan (sales dan manajer). */
    public static function owners(): array
    {
        return User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role->value])->all();
    }

    /** @return list<array{id:int, name:string}> */
    public static function salesUsers(): array
    {
        return User::query()->where('is_active', true)->where('role', Role::Sales->value)->orderBy('name')->get(['id', 'name'])->toArray();
    }

    /** Pelanggan aktif beserta kontaknya (untuk form deal). */
    public static function customers(): array
    {
        return Customer::query()->where('is_active', true)->with('contacts:id,customer_id,name,position,is_primary')->orderBy('name')
            ->get(['id', 'code', 'name', 'owner_id'])
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'owner_id' => $c->owner_id,
                'contacts' => $c->contacts->map(fn ($k) => $k->only('id', 'name', 'position'))->all(),
            ])->all();
    }

    /** Produk aktif untuk baris penawaran (harga standar sebagai saran). */
    public static function products(): array
    {
        return Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name', 'unit', 'price'])->toArray();
    }

    /** @return array{sources:list<string>, industries:list<string>, lost_reasons:list<string>, units:list<string>} */
    public static function lists(): array
    {
        return [
            'sources' => config('crm.sources'),
            'industries' => config('crm.industries'),
            'lost_reasons' => config('crm.lost_reasons'),
            'units' => config('crm.units'),
        ];
    }

    /** Aturan penawaran yang perlu diketahui form (pratinjau total & peringatan diskon). */
    public static function quotationRules(): array
    {
        return [
            'tax_rate' => (float) config('crm.tax_rate'),
            'approval_threshold' => (float) config('crm.discount_approval_threshold'),
            'max_discount' => (float) config('crm.max_discount_percent'),
            'max_lines' => (int) config('crm.max_quotation_lines'),
        ];
    }
}

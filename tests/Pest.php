<?php

use App\Enums\DealStage;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\DealService;
use App\Services\QuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/*
| Tes Feature memakai database MySQL "crm_test" (lihat phpunit.xml)
| dan di-reset setiap tes dengan RefreshDatabase (setiap tes dibungkus transaksi).
| Tes Unit tidak menyentuh database.
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/** Bekukan waktu, contoh: freezeAt('2026-12-14 09:00'). */
function freezeAt(string $datetime): void
{
    Carbon::setTestNow(Carbon::parse($datetime, 'Asia/Jakarta'));
}

function makeManager(array $attributes = []): User
{
    return User::factory()->manager()->create($attributes);
}

function makeSales(array $attributes = []): User
{
    return User::factory()->sales()->create($attributes);
}

function makeCustomer(User $owner, array $attributes = []): Customer
{
    return Customer::factory()->create(['owner_id' => $owner->id, ...$attributes]);
}

function makeProduct(int $price = 1_000_000, array $attributes = []): Product
{
    return Product::factory()->create(['price' => $price, ...$attributes]);
}

/** Deal lewat DealService (agar riwayat tahap ikut tercatat), lalu dipindah ke tahap yang diminta. */
function makeDeal(User $owner, DealStage $stage = DealStage::Prospecting, array $attributes = []): Deal
{
    $deal = app(DealService::class)->create([
        'title' => 'Implementasi ERP',
        'customer_id' => makeCustomer($owner)->id,
        'owner_id' => $owner->id,
        'amount' => 100_000_000,
        ...$attributes,
    ], $owner);

    if ($stage !== DealStage::Prospecting && $stage->isOpen()) {
        app(DealService::class)->moveStage($deal, $stage, $deal->lock_version, $owner);
    }

    return $deal->refresh();
}

/**
 * Penawaran draf dengan satu baris produk.
 *
 * @param  list<array{0:Product,1:int,2:float}>|null  $lines  [produk, qty, diskon%]
 */
function makeQuotation(Deal $deal, ?User $by = null, float $discount = 0, ?array $lines = null): Quotation
{
    $lines ??= [[makeProduct(10_000_000), 2, $discount]];

    return app(QuotationService::class)->create($deal, array_map(fn ($l) => [
        'product_id' => $l[0]->id, 'quantity' => $l[1], 'unit_price' => $l[0]->price, 'discount_percent' => $l[2],
    ], $lines), [], $by ?? $deal->owner)->refresh();
}

/** Penawaran yang sudah melewati persetujuan dan terkirim ke pelanggan. */
function makeSentQuotation(Deal $deal, float $discount = 0): Quotation
{
    $service = app(QuotationService::class);
    $quotation = makeQuotation($deal, discount: $discount);
    $service->submit($quotation, $deal->owner);
    if ($quotation->refresh()->needsApproval()) {
        $service->approve($quotation, makeManager());
    }
    $service->markSent($quotation->refresh(), $deal->owner);

    return $quotation->refresh();
}

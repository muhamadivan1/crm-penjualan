<?php

use App\Enums\DealStage;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Services\DealService;
use App\Services\QuotationService;

beforeEach(function () {
    freezeAt('2026-12-14 09:00');
    $this->sales = makeSales();
    $this->manager = makeManager();
    $this->deal = makeDeal($this->sales, DealStage::Qualification);
    $this->product = makeProduct(10_000_000);
});

function quotationPayload(int $productId, float $discount = 0, array $extra = []): array
{
    return [
        'valid_until' => '2026-12-28',
        'items' => [['product_id' => $productId, 'quantity' => 3, 'unit_price' => 10_000_000, 'discount_percent' => $discount]],
        ...$extra,
    ];
}

it('total dihitung server, angka dari browser diabaikan', function () {
    $this->actingAs($this->sales)->post("/deals/{$this->deal->id}/quotations", quotationPayload($this->product->id, 5, ['total' => 1]))
        ->assertSessionHasNoErrors();

    $q = Quotation::firstOrFail();
    expect($q->number)->toBe('QUO-202612-0001')
        ->and($q->subtotal)->toBe(30_000_000)
        ->and($q->discount_total)->toBe(1_500_000)
        ->and($q->tax_amount)->toBe(3_135_000)
        ->and($q->total)->toBe(31_635_000)
        ->and($q->status)->toBe(QuotationStatus::Draft);
});

it('diskon kecil langsung siap dikirim tanpa persetujuan', function () {
    $this->actingAs($this->sales)->post("/deals/{$this->deal->id}/quotations", quotationPayload($this->product->id, 10, ['and_submit' => true]));

    expect(Quotation::first()->status)->toBe(QuotationStatus::Approved)
        ->and($this->manager->notifications()->count())->toBe(0);
});

it('diskon di atas batas menunggu manajer dan manajer diberi tahu', function () {
    $this->actingAs($this->sales)->post("/deals/{$this->deal->id}/quotations", quotationPayload($this->product->id, 15, ['and_submit' => true]));

    expect(Quotation::first()->status)->toBe(QuotationStatus::PendingApproval)
        ->and($this->manager->notifications()->first()->data['kind'])->toBe('quotation_pending');
});

it('sales tidak bisa menyetujui diskon, manajer tidak bisa menyetujui penawarannya sendiri', function () {
    $q = makeQuotation($this->deal, discount: 20);
    app(QuotationService::class)->submit($q, $this->sales);
    $this->actingAs($this->sales)->post("/quotations/{$q->id}/approve")->assertForbidden();

    $managerDeal = makeDeal($this->manager, DealStage::Qualification);
    $own = makeQuotation($managerDeal, $this->manager, 20);
    app(QuotationService::class)->submit($own, $this->manager);
    $this->actingAs($this->manager)->post("/quotations/{$own->id}/approve")->assertForbidden();

    // Manajer lain boleh
    $this->actingAs(makeManager())->post("/quotations/{$own->id}/approve")->assertSessionHas('success');
    expect($own->refresh()->status)->toBe(QuotationStatus::Approved);
});

it('manajer mengembalikan penawaran ke draf dengan catatan, sales bisa merevisi', function () {
    $q = makeQuotation($this->deal, discount: 25);
    app(QuotationService::class)->submit($q, $this->sales);

    $this->actingAs($this->manager)->post("/quotations/{$q->id}/return", ['note' => 'Maksimal diskon 10% ya'])->assertSessionHas('success');
    expect($q->refresh()->status)->toBe(QuotationStatus::Draft)->and($q->review_note)->toBe('Maksimal diskon 10% ya');

    $this->actingAs($this->sales)->put("/quotations/{$q->id}", quotationPayload($this->product->id, 10, ['and_submit' => true]))
        ->assertSessionHasNoErrors();
    expect($q->refresh()->status)->toBe(QuotationStatus::Approved)->and($q->review_note)->toBeNull();
});

it('hanya draf yang bisa diubah', function () {
    $q = makeQuotation($this->deal);
    app(QuotationService::class)->submit($q, $this->sales);

    $this->actingAs($this->sales)->put("/quotations/{$q->id}", quotationPayload($this->product->id))->assertSessionHasErrors('status');
});

it('menolak produk dobel dan diskon di atas maksimum', function () {
    $payload = quotationPayload($this->product->id);
    $payload['items'][] = $payload['items'][0];
    $this->actingAs($this->sales)->post("/deals/{$this->deal->id}/quotations", $payload)->assertSessionHasErrors('items.1.product_id');

    $this->actingAs($this->sales)->post("/deals/{$this->deal->id}/quotations", quotationPayload($this->product->id, 60))
        ->assertSessionHasErrors('items.0.discount_percent');
});

it('mengirim penawaran memajukan deal ke Proposal dan menyamakan nilainya', function () {
    $q = makeQuotation($this->deal);
    app(QuotationService::class)->submit($q, $this->sales);

    $this->actingAs($this->sales)->post("/quotations/{$q->id}/send")->assertSessionHas('success');

    $this->deal->refresh();
    expect($this->deal->stage)->toBe(DealStage::Proposal)
        ->and($this->deal->amount)->toBe($q->refresh()->total)
        ->and($this->deal->histories->last()->note)->toContain('penawaran');
});

it('penawaran diterima memenangkan deal dan membatalkan penawaran lain', function () {
    $other = makeQuotation($this->deal);
    $q = makeSentQuotation($this->deal);

    $this->actingAs($this->sales)->post("/quotations/{$q->id}/accept")->assertSessionHas('success');

    $this->deal->refresh();
    expect($this->deal->stage)->toBe(DealStage::Won)
        ->and($this->deal->amount)->toBe($q->total)
        ->and($this->deal->won_quotation_id)->toBe($q->id)
        ->and($other->refresh()->status)->toBe(QuotationStatus::Cancelled)
        ->and($this->manager->notifications()->where('data->kind', 'deal_won')->count())->toBe(1);
});

it('penawaran kedaluwarsa tidak bisa diterima dan ditandai oleh scheduler', function () {
    $q = makeSentQuotation($this->deal);
    freezeAt('2026-12-30 08:00'); // lewat valid_until 28 Des

    $this->actingAs($this->sales)->post("/quotations/{$q->id}/accept")->assertSessionHasErrors('status');

    $this->artisan('quotations:expire')->expectsOutputToContain('1 penawaran')->assertSuccessful();
    expect($q->refresh()->status)->toBe(QuotationStatus::Expired)
        ->and($this->sales->notifications()->where('data->kind', 'quotation_expired')->count())->toBe(1);
});

it('penolakan pelanggan tidak menutup deal, revisi membuat draf baru', function () {
    $q = makeSentQuotation($this->deal);

    $this->actingAs($this->sales)->post("/quotations/{$q->id}/reject", ['note' => 'Harga terlalu tinggi'])->assertSessionHas('success');
    expect($q->refresh()->status)->toBe(QuotationStatus::Rejected)->and($this->deal->refresh()->stage->isOpen())->toBeTrue();

    $this->actingAs($this->sales)->post("/quotations/{$q->id}/duplicate")->assertRedirect();
    $copy = Quotation::query()->whereKeyNot($q->id)->firstOrFail();
    expect($copy->status)->toBe(QuotationStatus::Draft)->and($copy->total)->toBe($q->total)->and($copy->number)->not->toBe($q->number);
});

it('deal yang sudah ditutup tidak bisa dibuatkan penawaran', function () {
    app(DealService::class)->moveStage($this->deal, DealStage::Lost, $this->deal->lock_version, $this->sales, 'Lainnya');

    $this->actingAs($this->sales)->post("/deals/{$this->deal->id}/quotations", quotationPayload($this->product->id))->assertForbidden();
});

it('sales lain tidak bisa melihat penawaran', function () {
    $q = makeQuotation($this->deal);

    $this->actingAs(makeSales())->get("/quotations/{$q->id}")->assertForbidden();
    $this->actingAs(makeSales())->get("/quotations/{$q->id}/print")->assertForbidden();
    $this->actingAs($this->manager)->get("/quotations/{$q->id}/print")->assertOk();
});

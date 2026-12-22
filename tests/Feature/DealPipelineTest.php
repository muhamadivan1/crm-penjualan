<?php

use App\Enums\DealStage;
use App\Enums\QuotationStatus;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Services\DealService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->sales = makeSales();
});

it('sales membuat deal: nomor otomatis, dirinya pemilik, riwayat pertama tercatat', function () {
    freezeAt('2026-12-14 09:00');
    $customer = makeCustomer($this->sales);

    $this->actingAs($this->sales)->post('/deals', [
        'title' => 'Lisensi POS 10 outlet', 'customer_id' => $customer->id, 'amount' => 50_000_000,
        'expected_close_date' => '2027-01-31', 'source' => 'Website',
    ])->assertSessionHasNoErrors();

    $deal = Deal::firstOrFail();
    expect($deal->number)->toBe('DL-202612-0001')
        ->and($deal->owner_id)->toBe($this->sales->id)
        ->and($deal->stage)->toBe(DealStage::Prospecting)
        ->and($deal->histories()->count())->toBe(1);
});

it('sales tidak bisa menentukan pemilik deal (hanya manajer)', function () {
    $other = makeSales();
    $this->actingAs($this->sales)->post('/deals', [
        'title' => 'Deal titipan', 'customer_id' => makeCustomer($this->sales)->id, 'amount' => 1, 'owner_id' => $other->id,
    ])->assertSessionHasErrors('owner_id');
});

it('manajer membuat deal untuk sales lain dan sales itu mendapat notifikasi', function () {
    $manager = makeManager();
    $this->actingAs($manager)->post('/deals', [
        'title' => 'Prospek dari pameran', 'customer_id' => makeCustomer($this->sales)->id, 'amount' => 20_000_000, 'owner_id' => $this->sales->id,
    ])->assertSessionHasNoErrors();

    expect($this->sales->notifications()->first()->data['kind'])->toBe('deal_assigned');
});

it('kontak deal harus milik pelanggan yang sama', function () {
    $a = makeCustomer($this->sales);
    $b = makeCustomer($this->sales);
    $contactB = $b->contacts()->create(['name' => 'Orang Lain']);

    $this->actingAs($this->sales)->post('/deals', ['title' => 'Salah kontak', 'customer_id' => $a->id, 'contact_id' => $contactB->id, 'amount' => 1])
        ->assertSessionHasErrors('contact_id');
});

it('memindah tahap menaikkan lock_version dan mencatat riwayat', function () {
    $deal = makeDeal($this->sales);

    $this->actingAs($this->sales)->post("/deals/{$deal->id}/stage", ['stage' => 'proposal', 'lock_version' => $deal->lock_version])
        ->assertSessionHas('success');

    $deal->refresh();
    expect($deal->stage)->toBe(DealStage::Proposal)
        ->and($deal->lock_version)->toBe(1)
        ->and($deal->histories->last()->from_stage)->toBe(DealStage::Prospecting);
});

it('menolak perubahan dari halaman yang sudah basi (optimistic locking)', function () {
    $deal = makeDeal($this->sales);
    $staleVersion = $deal->lock_version;

    // Tab A memindah ke Kualifikasi
    $this->actingAs($this->sales)->post("/deals/{$deal->id}/stage", ['stage' => 'qualification', 'lock_version' => $staleVersion]);
    // Tab B (masih memakai versi lama) mencoba memindah ke Negosiasi
    $this->actingAs($this->sales)->from('/pipeline')->post("/deals/{$deal->id}/stage", ['stage' => 'negotiation', 'lock_version' => $staleVersion])
        ->assertRedirect('/pipeline')
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'baru saja diubah'));

    expect($deal->refresh()->stage)->toBe(DealStage::Qualification);
});

it('tidak bisa dimenangkan lewat geser tahap, harus lewat penawaran', function () {
    $deal = makeDeal($this->sales, DealStage::Negotiation);

    $this->actingAs($this->sales)->post("/deals/{$deal->id}/stage", ['stage' => 'won', 'lock_version' => $deal->lock_version])
        ->assertSessionHasErrors(['stage' => 'Deal hanya bisa dimenangkan dengan menandai penawaran "Diterima" pelanggan.']);
});

it('deal kalah wajib beralasan dan membatalkan penawaran yang masih berjalan', function () {
    $deal = makeDeal($this->sales, DealStage::Proposal);
    $quotation = makeSentQuotation($deal);
    $deal->refresh();

    $this->actingAs($this->sales)->post("/deals/{$deal->id}/stage", ['stage' => 'lost', 'lock_version' => $deal->lock_version])
        ->assertSessionHasErrors('lost_reason');

    $this->actingAs($this->sales)->post("/deals/{$deal->id}/stage", [
        'stage' => 'lost', 'lock_version' => $deal->lock_version, 'lost_reason' => 'Memilih kompetitor', 'note' => 'Vendor lain lebih murah',
    ])->assertSessionHasNoErrors();

    $deal->refresh();
    expect($deal->stage)->toBe(DealStage::Lost)
        ->and($deal->closed_at)->not->toBeNull()
        ->and($quotation->refresh()->status)->toBe(QuotationStatus::Cancelled)
        // Deal tertutup tidak bisa diubah lagi oleh sales
        ->and($this->sales->can('update', $deal))->toBeFalse();
});

it('hanya manajer yang bisa membuka kembali deal yang kalah', function () {
    $deal = makeDeal($this->sales, DealStage::Qualification);
    app(DealService::class)->moveStage($deal, DealStage::Lost, $deal->lock_version, $this->sales, 'Anggaran ditunda');

    $this->actingAs($this->sales)->post("/deals/{$deal->id}/reopen")->assertForbidden();
    $this->actingAs(makeManager())->post("/deals/{$deal->id}/reopen")->assertSessionHas('success');

    $deal->refresh();
    expect($deal->stage)->toBe(DealStage::Qualification)->and($deal->lost_reason)->toBeNull()->and($deal->closed_at)->toBeNull();
});

it('manajer memindah deal ke sales lain beserta aktivitas yang belum selesai', function () {
    $deal = makeDeal($this->sales);
    $pending = Activity::create(['customer_id' => $deal->customer_id, 'deal_id' => $deal->id, 'owner_id' => $this->sales->id, 'type' => 'call', 'subject' => 'Telepon', 'due_at' => now()->addDay()]);
    $done = Activity::create(['customer_id' => $deal->customer_id, 'deal_id' => $deal->id, 'owner_id' => $this->sales->id, 'type' => 'call', 'subject' => 'Lama', 'due_at' => now()->subDay(), 'done_at' => now()]);
    $newOwner = makeSales();

    $this->actingAs(makeManager())->post("/deals/{$deal->id}/reassign", ['owner_id' => $newOwner->id])->assertSessionHas('success');

    expect($deal->refresh()->owner_id)->toBe($newOwner->id)
        ->and($pending->refresh()->owner_id)->toBe($newOwner->id)
        ->and($done->refresh()->owner_id)->toBe($this->sales->id) // riwayat tetap atas nama yang mengerjakan
        ->and($newOwner->notifications()->count())->toBe(1);
});

it('sales tidak bisa melihat atau mengubah deal milik sales lain', function () {
    $deal = makeDeal(makeSales());

    $this->actingAs($this->sales)->get("/deals/{$deal->id}")->assertForbidden();
    $this->actingAs($this->sales)->post("/deals/{$deal->id}/stage", ['stage' => 'proposal', 'lock_version' => 0])->assertForbidden();
});

it('papan kanban hanya menampilkan deal terbuka milik sales', function () {
    makeDeal($this->sales, DealStage::Proposal, ['amount' => 30_000_000]);
    makeDeal($this->sales, DealStage::Proposal, ['amount' => 20_000_000]);
    makeDeal(makeSales(), DealStage::Proposal);

    $this->actingAs($this->sales)->get('/pipeline')->assertInertia(fn (Assert $page) => $page
        ->component('Deals/Board')
        ->has('columns', 4)
        ->where('columns.2.stage', 'proposal')
        ->has('columns.2.deals', 2)
        ->where('columns.2.amount', 50_000_000));
});

it('riwayat tahap tidak bisa diubah (append-only)', function () {
    $history = makeDeal($this->sales)->histories()->first();

    expect(fn () => $history->update(['note' => 'diubah']))->toThrow(LogicException::class)
        ->and(fn () => $history->delete())->toThrow(LogicException::class)
        ->and(DealStageHistory::count())->toBe(1);
});

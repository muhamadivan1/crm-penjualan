<?php

use App\Enums\DealStage;
use App\Models\Deal;
use App\Models\SalesTarget;
use App\Services\DealService;
use App\Services\QuotationService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeAt('2026-12-14 09:00');
    $this->sales = makeSales(['name' => 'Fajar']);
    $this->manager = makeManager();
});

/** Deal yang dimenangkan lewat alur penawaran yang sebenarnya. */
function wonDeal($owner): Deal
{
    $deal = makeDeal($owner, DealStage::Negotiation);
    app(QuotationService::class)->accept(makeSentQuotation($deal), $owner);

    return $deal->refresh();
}

it('dashboard sales menghitung pencapaian target dan pipeline tertimbang miliknya', function () {
    SalesTarget::create(['user_id' => $this->sales->id, 'period' => '2026-12', 'amount' => 100_000_000]);
    $won = wonDeal($this->sales);                                               // total 22.200.000
    makeDeal($this->sales, DealStage::Proposal, ['amount' => 40_000_000]);     // tertimbang 50% = 20 jt
    makeDeal(makeSales(), DealStage::Proposal, ['amount' => 999_000_000]);    // milik orang lain

    $this->actingAs($this->sales)->get('/')->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('summary.target', 100_000_000)
        ->where('summary.won', $won->amount)
        ->where('summary.achievement', 22.2)
        ->where('summary.open_amount', 40_000_000)
        ->where('summary.weighted', 20_000_000)
        ->where('leaderboard', null)
        ->where('approvals', null));
});

it('dashboard manajer menampilkan peringkat sales dan antrean persetujuan', function () {
    wonDeal($this->sales);
    $q = makeQuotation(makeDeal($this->sales, DealStage::Qualification), discount: 20);
    app(QuotationService::class)->submit($q, $this->sales);

    $this->actingAs($this->manager)->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('leaderboard.0.name', 'Fajar')
        ->where('leaderboard.0.won_count', 1)
        ->has('approvals', 1)
        ->where('approvals.0.can_approve', true));
});

it('laporan menghitung win rate dan alasan kalah pada rentang tanggal', function () {
    wonDeal($this->sales);
    wonDeal($this->sales);
    $lost = makeDeal($this->sales, DealStage::Proposal);
    app(DealService::class)->moveStage($lost, DealStage::Lost, $lost->lock_version, $this->sales, 'Harga terlalu tinggi');

    $this->actingAs($this->manager)->get('/reports?from=2026-12-01&to=2026-12-31')->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Index')
        ->where('summary.won', 2)
        ->where('summary.lost', 1)
        ->where('summary.rate', 66.7)
        ->where('lost_reasons.0.reason', 'Harga terlalu tinggi')
        ->where('reps.0.win_rate', 66.7));
});

it('ekspor CSV deal aman dari formula injection', function () {
    makeDeal($this->sales, attributes: ['title' => '=HYPERLINK("http://jahat")']);

    $csv = $this->actingAs($this->manager)->get('/reports/deals.csv?from=2026-12-01&to=2026-12-31')->assertOk()->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")->toContain('No. Deal');
});

it('manajer menyimpan target bulanan untuk sales saja', function () {
    $this->actingAs($this->manager)->put('/targets', [
        'period' => '2027-01', 'targets' => [['user_id' => $this->sales->id, 'amount' => 250_000_000]],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->put('/targets', [
        'period' => '2027-01', 'targets' => [['user_id' => $this->sales->id, 'amount' => 275_000_000]],
    ]);

    expect(SalesTarget::where('period', '2027-01')->sole()->amount)->toBe(275_000_000);

    $this->actingAs($this->manager)->put('/targets', ['period' => '2027-01', 'targets' => [['user_id' => $this->manager->id, 'amount' => 1]]])
        ->assertSessionHasErrors('targets.0.user_id');
});

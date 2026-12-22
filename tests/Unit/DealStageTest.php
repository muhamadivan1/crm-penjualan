<?php

use App\Enums\DealStage;
use App\Enums\QuotationStatus;

it('hanya tahap terbuka yang boleh dipindah, dan tidak pernah langsung ke Menang', function () {
    expect(DealStage::Prospecting->canMoveTo(DealStage::Negotiation))->toBeTrue()
        ->and(DealStage::Negotiation->canMoveTo(DealStage::Qualification))->toBeTrue() // boleh mundur
        ->and(DealStage::Proposal->canMoveTo(DealStage::Lost))->toBeTrue()
        ->and(DealStage::Proposal->canMoveTo(DealStage::Won))->toBeFalse()
        ->and(DealStage::Proposal->canMoveTo(DealStage::Proposal))->toBeFalse()
        ->and(DealStage::Won->canMoveTo(DealStage::Negotiation))->toBeFalse()
        ->and(DealStage::Lost->canMoveTo(DealStage::Qualification))->toBeFalse();
});

it('memberi peluang menang yang naik per tahap', function () {
    $probabilities = array_map(fn ($s) => $s->probability(), DealStage::open());

    expect($probabilities)->toBe([10, 25, 50, 75])
        ->and(DealStage::Won->probability())->toBe(100)
        ->and(DealStage::Lost->probability())->toBe(0);
});

it('membedakan status penawaran yang masih berjalan', function () {
    expect(array_map(fn ($s) => $s->value, QuotationStatus::openStatuses()))->toBe(['draft', 'pending_approval', 'approved', 'sent'])
        ->and(QuotationStatus::Draft->canEdit())->toBeTrue()
        ->and(QuotationStatus::Sent->canEdit())->toBeFalse()
        ->and(QuotationStatus::Accepted->canCancel())->toBeFalse();
});

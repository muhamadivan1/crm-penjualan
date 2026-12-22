<?php

use App\Models\Activity;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeAt('2026-12-14 09:00');
    $this->sales = makeSales();
    $this->customer = makeCustomer($this->sales);
});

function activityFor($owner, $customer, string $due, ?string $done = null): Activity
{
    return Activity::create(['customer_id' => $customer->id, 'owner_id' => $owner->id, 'type' => 'call', 'subject' => 'Follow-up', 'due_at' => $due, 'done_at' => $done]);
}

it('menjadwalkan aktivitas atas nama pengguna yang login', function () {
    $this->actingAs($this->sales)->post('/activities', [
        'type' => 'meeting', 'subject' => 'Demo produk', 'due_at' => '2026-12-15 10:00', 'customer_id' => $this->customer->id,
    ])->assertSessionHasNoErrors();

    expect(Activity::first()->owner_id)->toBe($this->sales->id);
});

it('menyelesaikan aktivitas sekaligus menjadwalkan follow-up berikutnya', function () {
    $deal = makeDeal($this->sales);
    $activity = Activity::create(['customer_id' => $deal->customer_id, 'deal_id' => $deal->id, 'owner_id' => $this->sales->id, 'type' => 'call', 'subject' => 'Telepon', 'due_at' => '2026-12-14 08:00']);

    $this->actingAs($this->sales)->post("/activities/{$activity->id}/complete", [
        'outcome' => 'Pelanggan minta penawaran', 'next_subject' => 'Kirim penawaran', 'next_due_at' => '2026-12-16 09:00',
    ])->assertSessionHas('success');

    expect($activity->refresh()->done_at)->not->toBeNull()
        ->and(Activity::query()->whereNull('done_at')->first())
        ->deal_id->toBe($deal->id)
        ->subject->toBe('Kirim penawaran');
});

it('hasil wajib diisi dan aktivitas orang lain tidak bisa diselesaikan', function () {
    $activity = activityFor($this->sales, $this->customer, '2026-12-14 08:00');

    $this->actingAs($this->sales)->post("/activities/{$activity->id}/complete", ['outcome' => ''])->assertSessionHasErrors('outcome');
    $this->actingAs(makeSales())->post("/activities/{$activity->id}/complete", ['outcome' => 'Selesai'])->assertForbidden();
});

it('mengelompokkan agenda per tab', function () {
    activityFor($this->sales, $this->customer, '2026-12-12 10:00');              // terlambat
    activityFor($this->sales, $this->customer, '2026-12-14 15:00');              // hari ini
    activityFor($this->sales, $this->customer, '2026-12-20 10:00');              // mendatang
    activityFor($this->sales, $this->customer, '2026-12-10 10:00', '2026-12-10 11:00'); // selesai

    $this->actingAs($this->sales)->get('/activities?tab=overdue')->assertInertia(fn (Assert $page) => $page
        ->component('Activities/Index')
        ->has('activities.data', 1)
        ->where('activities.data.0.is_overdue', true)
        ->where('counts', ['overdue' => 1, 'today' => 1, 'upcoming' => 1]));
});

it('mengirim satu pengingat ringkas per sales yang punya follow-up terlambat', function () {
    activityFor($this->sales, $this->customer, '2026-12-12 10:00');
    activityFor($this->sales, $this->customer, '2026-12-13 10:00');
    $tidyUser = makeSales();
    activityFor($tidyUser, $this->customer, '2026-12-20 10:00');

    $this->artisan('activities:remind-overdue')->assertSuccessful();

    expect($this->sales->notifications)->toHaveCount(1)
        ->and($this->sales->notifications->first()->data['message'])->toContain('2 aktivitas')
        ->and($tidyUser->notifications)->toHaveCount(0);
});

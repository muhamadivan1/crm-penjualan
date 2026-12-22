<?php

use App\Models\Customer;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->sales = makeSales();
});

it('sales menambah pelanggan dan otomatis menjadi pemilik akun', function () {
    $this->actingAs($this->sales)->post('/customers', ['name' => 'PT Maju Terus', 'industry' => 'Ritel', 'city' => 'Bandung'])
        ->assertSessionHasNoErrors();

    $customer = Customer::firstOrFail();
    expect($customer->code)->toBe('CUS-0001')->and($customer->owner_id)->toBe($this->sales->id);
});

it('mencegah pelanggan dobel dengan nama yang sama', function () {
    makeCustomer($this->sales, ['name' => 'PT Maju Terus']);

    $this->actingAs($this->sales)->post('/customers', ['name' => 'PT Maju Terus'])->assertSessionHasErrors('name');
});

it('sales tidak bisa mengubah pelanggan milik sales lain, tapi tetap bisa melihatnya', function () {
    $customer = makeCustomer(makeSales());

    $this->actingAs($this->sales)->get("/customers/{$customer->id}")->assertOk();
    $this->actingAs($this->sales)->put("/customers/{$customer->id}", ['name' => 'Ganti Nama'])->assertForbidden();
    $this->actingAs($this->sales)->post("/customers/{$customer->id}/contacts", ['name' => 'Kontak Baru'])->assertForbidden();
});

it('hanya ada satu kontak utama per pelanggan', function () {
    $customer = makeCustomer($this->sales);

    $this->actingAs($this->sales)->post("/customers/{$customer->id}/contacts", ['name' => 'Budi']);
    $this->actingAs($this->sales)->post("/customers/{$customer->id}/contacts", ['name' => 'Sari', 'is_primary' => true]);

    expect($customer->contacts()->where('is_primary', true)->pluck('name')->all())->toBe(['Sari']);
});

it('detail pelanggan menyembunyikan deal milik sales lain', function () {
    $customer = makeCustomer($this->sales);
    makeDeal($this->sales, attributes: ['customer_id' => $customer->id]);
    makeDeal(makeSales(), attributes: ['customer_id' => $customer->id]);

    $this->actingAs($this->sales)->get("/customers/{$customer->id}")->assertInertia(fn (Assert $page) => $page
        ->has('deals', 1)
        ->where('hidden_deals', 1)
        ->where('can.update', true));
});

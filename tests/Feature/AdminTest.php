<?php

use App\Enums\Role;
use App\Models\Product;

beforeEach(function () {
    $this->manager = makeManager();
});

it('manajer menambah pengguna yang langsung bisa login', function () {
    $this->actingAs($this->manager)->post('/admin/users', [
        'name' => 'Dewi Lestari', 'email' => 'dewi@contoh.test', 'role' => 'sales', 'department' => 'Tim Ritel',
        'password' => 'Rahasia123', 'is_active' => true,
    ])->assertSessionHasNoErrors();

    auth()->logout();
    $this->post('/login', ['email' => 'dewi@contoh.test', 'password' => 'Rahasia123'])->assertRedirect('/');
    expect(auth()->user()->role)->toBe(Role::Sales);
});

it('manajer tidak bisa menurunkan perannya sendiri', function () {
    $this->actingAs($this->manager)->put("/admin/users/{$this->manager->id}", [
        'name' => $this->manager->name, 'email' => $this->manager->email, 'role' => 'sales', 'is_active' => true,
    ])->assertSessionHasErrors('role');
});

it('manajer menambah produk dengan SKU yang dinormalkan', function () {
    $this->actingAs($this->manager)->post('/products', ['sku' => ' erp-lic ', 'name' => 'Lisensi ERP', 'unit' => 'lisensi', 'price' => 3_600_000])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post('/products', ['sku' => 'ERP LIC', 'name' => 'Salah', 'unit' => 'unit', 'price' => 1])
        ->assertSessionHasErrors(['sku' => 'SKU hanya boleh huruf besar, angka, dan tanda minus.']);

    expect(Product::sole()->sku)->toBe('ERP-LIC');
});

it('mengubah harga produk tidak mengubah penawaran yang sudah dibuat', function () {
    $product = makeProduct(1_000_000);
    $quotation = makeQuotation(makeDeal(makeSales()), lines: [[$product, 2, 0]]);

    $this->actingAs($this->manager)->put("/products/{$product->id}", ['sku' => $product->sku, 'name' => $product->name, 'unit' => 'unit', 'price' => 5_000_000])
        ->assertSessionHasNoErrors();

    expect($quotation->refresh()->subtotal)->toBe(2_000_000);
});

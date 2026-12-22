<?php

use App\Models\User;

/*
| Matriks hak akses per peran. Setiap baris: [peran, method, url, boleh?]
| "boleh" berarti tidak 403 (bisa 200, 302, atau 422 karena data kosong).
*/
it('menjaga hak akses tiap peran', function (string $role, string $method, string $url, bool $allowed) {
    $user = User::factory()->{$role}()->create();
    $response = $this->actingAs($user)->{$method}($url);

    $allowed ? expect($response->status())->not->toBe(403) : $response->assertForbidden();
})->with([
    'sales tidak bisa melihat laporan' => ['sales', 'get', '/reports', false],
    'sales tidak bisa mengunduh CSV' => ['sales', 'get', '/reports/deals.csv', false],
    'sales tidak bisa mengatur target' => ['sales', 'get', '/targets', false],
    'sales tidak bisa menambah produk' => ['sales', 'post', '/products', false],
    'sales tidak bisa kelola pengguna' => ['sales', 'get', '/admin/users', false],
    'sales bisa melihat katalog produk' => ['sales', 'get', '/products', true],
    'sales bisa membuka pipeline' => ['sales', 'get', '/pipeline', true],
    'sales bisa melihat daftar penawaran' => ['sales', 'get', '/quotations', true],
    'manajer bisa melihat laporan' => ['manager', 'get', '/reports', true],
    'manajer bisa mengatur target' => ['manager', 'get', '/targets', true],
    'manajer bisa kelola pengguna' => ['manager', 'get', '/admin/users', true],
]);

it('tamu diarahkan ke login', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/', '/pipeline', '/customers', '/quotations', '/reports']);

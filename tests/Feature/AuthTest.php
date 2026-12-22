<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('menampilkan halaman login untuk tamu dan mengarahkan halaman lain ke login', function () {
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    $this->get('/')->assertRedirect('/login');
});

it('login dengan kredensial benar', function () {
    $user = User::factory()->create(['password' => 'Password123']);

    $this->post('/login', ['email' => $user->email, 'password' => 'Password123'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
});

it('menolak password salah dengan pesan umum', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'salah'])
        ->assertSessionHasErrors(['email' => 'Email atau password salah.']);
    $this->assertGuest();
});

it('menolak akun nonaktif', function () {
    $user = User::factory()->inactive()->create(['password' => 'Password123']);

    $this->post('/login', ['email' => $user->email, 'password' => 'Password123'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('mengunci sementara setelah 5 kali gagal', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
    }

    // Password benar pun ditolak selama masih terkunci
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Terlalu banyak percobaan');
    $this->assertGuest();
});

it('logout mengakhiri sesi', function () {
    $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
});

it('mengganti password sendiri', function () {
    $user = User::factory()->create(['password' => 'Password123']);

    $this->actingAs($user)->put('/profile/password', [
        'current_password' => 'Password123',
        'password' => 'BaruSekali123',
        'password_confirmation' => 'BaruSekali123',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('BaruSekali123', $user->fresh()->password))->toBeTrue();
});

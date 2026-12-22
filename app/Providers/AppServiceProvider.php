<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Tangkap N+1 query & atribut yang tidak ada saat development dan tes
        Model::shouldBeStrict(! app()->isProduction());

        // Nama pendek di kolom notifiable_type tabel notifications (bukan nama class PHP lengkap)
        Relation::enforceMorphMap(['user' => User::class]);

        // Izin umum untuk menampilkan/menyembunyikan menu & tombol (Policy model ditemukan otomatis)
        Gate::define('manage-team', fn (User $user) => $user->hasRole(Role::Manager));
    }
}

<?php

use Illuminate\Support\Facades\Schedule;

// Jalankan scheduler di server: * * * * * php artisan schedule:run
// Lewat tengah malam: penawaran yang melewati masa berlaku menjadi kedaluwarsa
Schedule::command('quotations:expire')->dailyAt('00:10');
// Pagi hari kerja: ringkasan follow-up terlambat untuk tiap sales
Schedule::command('activities:remind-overdue')->weekdays()->dailyAt('07:30');

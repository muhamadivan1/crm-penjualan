<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Setiap pagi hari kerja: kirim SATU notifikasi ringkasan per sales yang punya
 * follow-up terlambat (bukan satu notifikasi per aktivitas, agar tidak membanjiri lonceng).
 */
class RemindOverdueActivities extends Command
{
    protected $signature = 'activities:remind-overdue';

    protected $description = 'Ingatkan sales tentang aktivitas follow-up yang terlambat';

    public function handle(): int
    {
        $counts = Activity::query()->overdue()
            ->groupBy('owner_id')
            ->pluck(DB::raw('COUNT(*) as total'), 'owner_id');

        $users = User::query()->whereIn('id', $counts->keys())->where('is_active', true)->get();
        foreach ($users as $user) {
            $user->notify(new CrmNotification(
                'activity_overdue',
                'Follow-up terlambat',
                "Anda punya {$counts[$user->id]} aktivitas yang sudah lewat jadwal. Selesaikan atau jadwalkan ulang.",
                'activities.index',
                ['tab' => 'overdue'],
            ));
        }

        $this->info("Pengingat dikirim ke {$users->count()} pengguna.");

        return self::SUCCESS;
    }
}

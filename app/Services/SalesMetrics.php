<?php

namespace App\Services;

use App\Enums\DealStage;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\SalesTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Kumpulan angka penjualan untuk dashboard dan laporan.
 * Semua metode menerima daftar id sales (null = seluruh tim) agar satu kode
 * dipakai untuk tampilan sales (miliknya saja) maupun manajer (semua).
 */
class SalesMetrics
{
    /** @param  list<int>|null  $userIds */
    public function wonAmount(CarbonImmutable $from, CarbonImmutable $to, ?array $userIds = null): int
    {
        return (int) $this->closed(DealStage::Won, $from, $to, $userIds)->sum('amount');
    }

    /** @param  list<int>|null  $userIds */
    public function target(string $period, ?array $userIds = null): int
    {
        return (int) SalesTarget::query()
            ->where('period', $period)
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds))
            ->sum('amount');
    }

    /**
     * Ringkasan pipeline terbuka per tahap.
     *
     * @param  list<int>|null  $userIds
     * @return list<array{stage:string, label:string, probability:int, count:int, amount:int, weighted:int}>
     */
    public function pipeline(?array $userIds = null): array
    {
        $rows = Deal::query()->open()
            ->when($userIds !== null, fn ($q) => $q->whereIn('owner_id', $userIds))
            ->groupBy('stage')
            ->get(['stage', DB::raw('COUNT(*) as total'), DB::raw('SUM(amount) as value')])
            ->keyBy(fn ($r) => $r->stage->value);

        return array_map(function (DealStage $stage) use ($rows) {
            $amount = (int) ($rows[$stage->value]->value ?? 0);

            return [
                'stage' => $stage->value,
                'label' => $stage->label(),
                'probability' => $stage->probability(),
                'count' => (int) ($rows[$stage->value]->total ?? 0),
                'amount' => $amount,
                'weighted' => intdiv($amount * $stage->probability(), 100),
            ];
        }, DealStage::open());
    }

    /**
     * Win rate = menang / (menang + kalah) untuk deal yang DITUTUP pada periode itu.
     *
     * @param  list<int>|null  $userIds
     * @return array{won:int, lost:int, rate:float|null, avg_cycle_days:float|null}
     */
    public function winRate(CarbonImmutable $from, CarbonImmutable $to, ?array $userIds = null): array
    {
        $won = $this->closed(DealStage::Won, $from, $to, $userIds)->count();
        $lost = $this->closed(DealStage::Lost, $from, $to, $userIds)->count();
        $cycle = $this->closed(DealStage::Won, $from, $to, $userIds)->avg(DB::raw('DATEDIFF(closed_at, created_at)'));

        return [
            'won' => $won,
            'lost' => $lost,
            'rate' => $won + $lost > 0 ? round($won * 100 / ($won + $lost), 1) : null,
            'avg_cycle_days' => $cycle !== null ? round((float) $cycle, 1) : null,
        ];
    }

    /**
     * @param  list<int>|null  $userIds
     * @return list<array{reason:string, count:int, amount:int}>
     */
    public function lostReasons(CarbonImmutable $from, CarbonImmutable $to, ?array $userIds = null): array
    {
        return $this->closed(DealStage::Lost, $from, $to, $userIds)
            ->groupBy('lost_reason')
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->get(['lost_reason', DB::raw('COUNT(*) as total'), DB::raw('SUM(amount) as value')])
            ->map(fn ($r) => ['reason' => (string) $r->lost_reason, 'count' => (int) $r->total, 'amount' => (int) $r->value])
            ->all();
    }

    /**
     * Penjualan menang vs target per bulan, $months bulan terakhir s.d. bulan $until.
     *
     * @param  list<int>|null  $userIds
     * @return list<array{period:string, won:int, target:int}>
     */
    public function monthly(CarbonImmutable $until, int $months = 6, ?array $userIds = null): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $month = $until->startOfMonth()->subMonthsNoOverflow($i);
            $out[] = [
                'period' => $month->format('Y-m'),
                'won' => $this->wonAmount($month, $month->endOfMonth(), $userIds),
                'target' => $this->target($month->format('Y-m'), $userIds),
            ];
        }

        return $out;
    }

    /**
     * Peringkat sales pada satu periode bulanan.
     *
     * @return list<array{id:int, name:string, target:int, won:int, won_count:int, achievement:float|null, open_amount:int}>
     */
    public function leaderboard(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $period = $month->format('Y-m');

        $won = $this->closed(DealStage::Won, $from, $to, null)
            ->groupBy('owner_id')->get(['owner_id', DB::raw('SUM(amount) as value'), DB::raw('COUNT(*) as total')])->keyBy('owner_id');
        $open = Deal::query()->open()->groupBy('owner_id')->get(['owner_id', DB::raw('SUM(amount) as value')])->keyBy('owner_id');
        $targets = SalesTarget::query()->where('period', $period)->pluck('amount', 'user_id');

        return User::query()->where('role', Role::Sales->value)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ->map(function (User $u) use ($won, $open, $targets) {
                $target = (int) ($targets[$u->id] ?? 0);
                $value = (int) ($won[$u->id]->value ?? 0);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'target' => $target,
                    'won' => $value,
                    'won_count' => (int) ($won[$u->id]->total ?? 0),
                    'achievement' => $target > 0 ? round($value * 100 / $target, 1) : null,
                    'open_amount' => (int) ($open[$u->id]->value ?? 0),
                ];
            })
            ->sortByDesc('won')->values()->all();
    }

    /** @param  list<int>|null  $userIds */
    private function closed(DealStage $stage, CarbonImmutable $from, CarbonImmutable $to, ?array $userIds): Builder
    {
        return Deal::query()
            ->where('stage', $stage->value)
            ->whereBetween('closed_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($userIds !== null, fn ($q) => $q->whereIn('owner_id', $userIds));
    }
}

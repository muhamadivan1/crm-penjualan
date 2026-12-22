<?php

namespace App\Http\Controllers;

use App\Enums\QuotationStatus;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Quotation;
use App\Services\SalesMetrics;
use App\Support\Options;
use App\Support\Present;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard menyesuaikan peran:
 *  - Sales   : target pribadi bulan ini, pipeline miliknya, agenda follow-up.
 *  - Manajer : angka seluruh tim, peringkat sales, dan penawaran yang menunggu persetujuan.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, SalesMetrics $metrics): Response
    {
        $user = $request->user();
        $scope = $user->isManager() ? null : [$user->id];
        $today = CarbonImmutable::today();
        $monthStart = $today->startOfMonth();

        $pipeline = $metrics->pipeline($scope);
        $target = $metrics->target($today->format('Y-m'), $scope);
        $won = $metrics->wonAmount($monthStart, $today->endOfMonth(), $scope);

        // Agenda: sales melihat miliknya; manajer melihat agenda seluruh tim (untuk memantau follow-up)
        $agenda = Activity::query()
            ->with(Present::ACTIVITY_WITH)
            ->when($scope !== null, fn ($q) => $q->where('owner_id', $user->id))
            ->whereNull('done_at')
            ->where('due_at', '<=', $today->endOfDay())
            ->orderBy('due_at')
            ->limit(8)
            ->get();

        $closing = Deal::query()->open()->visibleTo($user)
            ->with(Present::DEAL_WITH)
            ->whereNotNull('expected_close_date')
            ->where('expected_close_date', '<=', $today->endOfMonth())
            ->orderBy('expected_close_date')
            ->limit(6)
            ->get();

        return Inertia::render('Dashboard', [
            'summary' => [
                'period' => $today->format('Y-m'),
                'target' => $target,
                'won' => $won,
                'achievement' => $target > 0 ? round($won * 100 / $target, 1) : null,
                'open_count' => array_sum(array_column($pipeline, 'count')),
                'open_amount' => array_sum(array_column($pipeline, 'amount')),
                'weighted' => array_sum(array_column($pipeline, 'weighted')),
                'overdue_activities' => Activity::query()->overdue()->when($scope !== null, fn ($q) => $q->where('owner_id', $user->id))->count(),
            ],
            'pipeline' => $pipeline,
            'monthly' => $metrics->monthly($today, 6, $scope),
            'win_rate' => $metrics->winRate($today->subDays(89), $today, $scope),
            'agenda' => $agenda->map(fn ($a) => Present::activity($a, $user)),
            'closing' => $closing->map(fn ($d) => Present::deal($d)),
            'activity_types' => Options::activityTypes(),
            // Bagian khusus manajer
            'leaderboard' => $user->isManager() ? $metrics->leaderboard($today) : null,
            'approvals' => $user->isManager()
                ? Quotation::query()->with(Present::QUOTATION_WITH)
                    ->where('status', QuotationStatus::PendingApproval->value)
                    ->orderBy('submitted_at')->limit(5)->get()
                    ->map(fn ($q) => Present::quotation($q) + ['can_approve' => $q->created_by !== $user->id])
                : null,
        ]);
    }
}

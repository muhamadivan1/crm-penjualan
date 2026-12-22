<?php

namespace App\Http\Controllers;

use App\Models\SalesTarget;
use App\Services\SalesMetrics;
use App\Support\Options;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Manajer menetapkan target bulanan tiap sales. */
class TargetController extends Controller
{
    public function index(Request $request, SalesMetrics $metrics): Response
    {
        $period = $this->period($request->query('period'));
        $month = CarbonImmutable::createFromFormat('Y-m-d', "{$period}-01")->startOfDay();
        $board = collect($metrics->leaderboard($month))->keyBy('id');
        $previous = SalesTarget::query()->where('period', $month->subMonthNoOverflow()->format('Y-m'))->pluck('amount', 'user_id');

        return Inertia::render('Targets/Index', [
            'period' => $period,
            'rows' => collect(Options::salesUsers())->map(fn ($u) => [
                'user_id' => $u['id'],
                'name' => $u['name'],
                'target' => $board[$u['id']]['target'] ?? 0,
                'won' => $board[$u['id']]['won'] ?? 0,
                'previous_target' => (int) ($previous[$u['id']] ?? 0),
            ])->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'targets' => ['required', 'array'],
            'targets.*.user_id' => ['required', 'distinct', Rule::exists('users', 'id')->where('role', 'sales')],
            'targets.*.amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
        ], [], ['targets.*.amount' => 'target']);

        DB::transaction(function () use ($data) {
            foreach ($data['targets'] as $row) {
                SalesTarget::updateOrCreate(['user_id' => $row['user_id'], 'period' => $data['period']], ['amount' => $row['amount']]);
            }
        });

        return back()->with('success', "Target {$data['period']} disimpan.");
    }

    private function period(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : now()->format('Y-m');
    }
}

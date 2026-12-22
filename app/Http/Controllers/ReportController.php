<?php

namespace App\Http\Controllers;

use App\Enums\DealStage;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\User;
use App\Services\SalesMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Laporan kinerja penjualan untuk manajer. */
class ReportController extends Controller
{
    public function index(Request $request, SalesMetrics $metrics): Response
    {
        [$from, $to] = $this->range($request);

        // Kinerja per sales pada rentang tanggal: menang, kalah, win rate, siklus rata-rata
        $perRep = Deal::query()
            ->whereIn('stage', [DealStage::Won->value, DealStage::Lost->value])
            ->whereBetween('closed_at', [$from->startOfDay(), $to->endOfDay()])
            ->groupBy('owner_id')
            ->get([
                'owner_id',
                DB::raw("SUM(CASE WHEN stage = 'won' THEN 1 ELSE 0 END) as won_count"),
                DB::raw("SUM(CASE WHEN stage = 'lost' THEN 1 ELSE 0 END) as lost_count"),
                DB::raw("SUM(CASE WHEN stage = 'won' THEN amount ELSE 0 END) as won_amount"),
                DB::raw("AVG(CASE WHEN stage = 'won' THEN DATEDIFF(closed_at, created_at) END) as cycle"),
            ])->keyBy('owner_id');

        $reps = User::query()->where('role', Role::Sales->value)->orderBy('name')->get(['id', 'name', 'is_active'])
            ->map(function (User $u) use ($perRep) {
                $r = $perRep[$u->id] ?? null;
                $won = (int) ($r->won_count ?? 0);
                $lost = (int) ($r->lost_count ?? 0);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'is_active' => $u->is_active,
                    'won_count' => $won,
                    'lost_count' => $lost,
                    'won_amount' => (int) ($r->won_amount ?? 0),
                    'win_rate' => $won + $lost > 0 ? round($won * 100 / ($won + $lost), 1) : null,
                    'avg_cycle_days' => isset($r->cycle) ? round((float) $r->cycle, 1) : null,
                ];
            })
            ->filter(fn ($r) => $r['is_active'] || $r['won_count'] + $r['lost_count'] > 0)
            ->values();

        return Inertia::render('Reports/Index', [
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => $metrics->winRate($from, $to) + ['won_amount' => $metrics->wonAmount($from, $to)],
            'reps' => $reps,
            'lost_reasons' => $metrics->lostReasons($from, $to),
            'monthly' => $metrics->monthly($to, 6),
            'pipeline' => $metrics->pipeline(),
        ]);
    }

    /** Unduh CSV semua deal yang ditutup pada rentang tanggal + deal yang masih terbuka. */
    public function exportDeals(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $filename = "deal-{$from->toDateString()}-sd-{$to->toDateString()}.csv";

        return response()->streamDownload(function () use ($from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
            fputcsv($out, ['No. Deal', 'Judul', 'Pelanggan', 'Sales', 'Tahap', 'Nilai', 'Perkiraan Closing', 'Ditutup', 'Alasan Kalah', 'Sumber', 'Dibuat']);

            Deal::query()
                ->with('customer:id,name', 'owner:id,name')
                ->where(fn ($q) => $q->open()->orWhereBetween('closed_at', [$from->startOfDay(), $to->endOfDay()]))
                ->orderBy('id')
                ->chunk(500, function ($deals) use ($out) {
                    foreach ($deals as $d) {
                        fputcsv($out, array_map([self::class, 'safeCell'], [
                            $d->number, $d->title, $d->customer->name, $d->owner->name, $d->stage->label(), $d->amount,
                            $d->expected_close_date?->toDateString(), $d->closed_at?->format('Y-m-d H:i'), $d->lost_reason, $d->source,
                            $d->created_at->format('Y-m-d'),
                        ]));
                    }
                });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Cegah "CSV/formula injection": teks yang diawali = + - @ tab atau CR bisa
     * dijalankan sebagai rumus oleh Excel, jadi diberi awalan tanda petik.
     */
    public static function safeCell(mixed $value): mixed
    {
        if (is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'".$value;
        }

        return $value;
    }

    /** Default: awal bulan, 2 bulan lalu s.d. hari ini. Rentang maksimal 1 tahun. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(Request $request): array
    {
        $parse = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::parse($v) : null;
        $to = $parse($request->query('to')) ?? CarbonImmutable::today();
        $from = $parse($request->query('from')) ?? $to->subMonthsNoOverflow(2)->startOfMonth();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->lt($to->subYear())) {
            $from = $to->subYear();
        }

        return [$from, $to];
    }
}

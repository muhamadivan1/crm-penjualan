<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityRequest;
use App\Models\Activity;
use App\Models\Customer;
use App\Support\Options;
use App\Support\Present;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda follow-up. Tab: terlambat, hari ini, mendatang, selesai.
 * Sales melihat agendanya sendiri; manajer bisa melihat agenda anggota tim.
 */
class ActivityController extends Controller
{
    private const TABS = ['overdue', 'today', 'upcoming', 'done'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'today';
        $owner = $user->isManager() ? ($request->integer('owner') ?: $user->id) : $user->id;
        $today = CarbonImmutable::today();

        $base = Activity::query()->where('owner_id', $owner);
        $scopes = [
            'overdue' => fn ($q) => $q->whereNull('done_at')->where('due_at', '<', $today),
            'today' => fn ($q) => $q->whereNull('done_at')->whereBetween('due_at', [$today, $today->endOfDay()]),
            'upcoming' => fn ($q) => $q->whereNull('done_at')->where('due_at', '>', $today->endOfDay()),
            'done' => fn ($q) => $q->whereNotNull('done_at'),
        ];

        $activities = (clone $base)->tap($scopes[$tab])
            ->with(Present::ACTIVITY_WITH)
            ->when($tab === 'done', fn ($q) => $q->orderByDesc('done_at'), fn ($q) => $q->orderBy('due_at'))
            ->paginate(20)->withQueryString()
            ->through(fn (Activity $a) => Present::activity($a, $user));

        return Inertia::render('Activities/Index', [
            'activities' => $activities,
            'counts' => collect($scopes)->except('done')->map(fn ($scope) => (clone $base)->tap($scope)->count()),
            'filters' => ['tab' => $tab, 'owner' => $owner],
            'owners' => $user->isManager() ? Options::owners() : [],
            'activity_types' => Options::activityTypes(),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(ActivityRequest $request): RedirectResponse
    {
        Activity::create([...$request->validated(), 'owner_id' => $request->user()->id]);

        return back()->with('success', 'Aktivitas dijadwalkan.');
    }

    public function update(ActivityRequest $request, Activity $activity): RedirectResponse
    {
        $activity->update($request->validated());

        return back()->with('success', 'Aktivitas diperbarui.');
    }

    /**
     * Tandai selesai + catat hasilnya. Bisa sekaligus menjadwalkan follow-up berikutnya
     * agar tidak ada deal yang "menggantung" tanpa langkah lanjutan.
     */
    public function complete(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorize('update', $activity);
        if ($activity->done_at) {
            return back()->with('error', 'Aktivitas ini sudah selesai.');
        }

        $data = $request->validate([
            'outcome' => ['required', 'string', 'min:3', 'max:255'],
            'next_subject' => ['nullable', 'required_with:next_due_at', 'string', 'min:3', 'max:150'],
            'next_due_at' => ['nullable', 'required_with:next_subject', 'date', 'after:now'],
            'next_type' => ['nullable', Rule::in(array_column(Options::activityTypes(), 'value'))],
        ], [], ['outcome' => 'hasil', 'next_subject' => 'judul follow-up', 'next_due_at' => 'jadwal follow-up']);

        DB::transaction(function () use ($activity, $data, $request) {
            $activity->update(['done_at' => now(), 'outcome' => $data['outcome']]);
            if (! empty($data['next_subject'])) {
                Activity::create([
                    'customer_id' => $activity->customer_id,
                    'deal_id' => $activity->deal_id,
                    'owner_id' => $request->user()->isManager() ? $activity->owner_id : $request->user()->id,
                    'type' => $data['next_type'] ?? $activity->type->value,
                    'subject' => $data['next_subject'],
                    'due_at' => $data['next_due_at'],
                ]);
            }
        });

        return back()->with('success', empty($data['next_subject']) ? 'Aktivitas selesai.' : 'Aktivitas selesai, follow-up berikutnya dijadwalkan.');
    }
}

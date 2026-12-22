<?php

namespace App\Http\Controllers;

use App\Enums\DealStage;
use App\Http\Requests\DealRequest;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\User;
use App\Services\DealService;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DealController extends Controller
{
    public function __construct(private DealService $deals) {}

    /** Papan kanban: satu kolom per tahap terbuka. */
    public function board(Request $request): Response
    {
        $user = $request->user();
        $owner = $user->isManager() ? ($request->integer('owner') ?: null) : null;
        $q = $request->string('q')->trim()->toString();

        $deals = Deal::query()->open()->visibleTo($user)
            ->with(Present::DEAL_WITH)
            ->when($owner, fn ($query) => $query->where('owner_id', $owner))
            ->when($q, fn ($query) => $this->search($query, $q))
            ->orderByRaw('expected_close_date IS NULL')->orderBy('expected_close_date')->orderBy('id')
            ->get()
            ->groupBy(fn (Deal $d) => $d->stage->value);

        $columns = array_map(function (DealStage $stage) use ($deals) {
            $rows = $deals->get($stage->value, collect());

            return [
                'stage' => $stage->value,
                'label' => $stage->label(),
                'probability' => $stage->probability(),
                'amount' => (int) $rows->sum('amount'),
                'deals' => $rows->map(fn ($d) => Present::deal($d))->values(),
            ];
        }, DealStage::open());

        return Inertia::render('Deals/Board', [
            'columns' => $columns,
            'filters' => ['owner' => $owner, 'q' => $q],
            'owners' => $user->isManager() ? Options::owners() : [],
            'lost_reasons' => config('crm.lost_reasons'),
        ]);
    }

    /** Daftar deal (termasuk yang sudah menang/kalah) dengan filter. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $stage = $request->string('stage')->toString() ?: 'open';
        $owner = $user->isManager() ? ($request->integer('owner') ?: null) : null;
        $q = $request->string('q')->trim()->toString();

        $deals = Deal::query()->visibleTo($user)
            ->with(Present::DEAL_WITH)
            ->when($stage === 'open', fn ($query) => $query->open())
            ->when(DealStage::tryFrom($stage), fn ($query, $s) => $query->where('stage', $s->value))
            ->when($owner, fn ($query) => $query->where('owner_id', $owner))
            ->when($q, fn ($query) => $this->search($query, $q))
            ->orderByDesc('updated_at')
            ->paginate(20)->withQueryString()
            ->through(fn (Deal $d) => Present::deal($d));

        return Inertia::render('Deals/Index', [
            'deals' => $deals,
            'filters' => ['stage' => $stage, 'owner' => $owner, 'q' => $q],
            'stages' => Options::stages(),
            'owners' => $user->isManager() ? Options::owners() : [],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Deals/Form', [
            'deal' => null,
            'preset_customer' => $request->integer('customer') ?: null,
            ...$this->formOptions($request->user()),
        ]);
    }

    public function store(DealRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['owner_id'] ??= $request->user()->id;
        $deal = $this->deals->create($data, $request->user());

        return redirect()->route('deals.show', $deal)->with('success', "Deal {$deal->number} dibuat.");
    }

    public function show(Request $request, Deal $deal): Response
    {
        $this->authorize('view', $deal);
        $user = $request->user();
        $deal->load([...Present::DEAL_WITH, 'contact', 'histories.user:id,name', 'quotations.creator:id,name']);

        $activities = Activity::query()->where('deal_id', $deal->id)->with(Present::ACTIVITY_WITH)
            ->orderByRaw('done_at IS NULL DESC')->orderBy('due_at')->get();

        return Inertia::render('Deals/Show', [
            'deal' => Present::deal($deal) + [
                'source' => $deal->source,
                'lost_reason' => $deal->lost_reason,
                'lost_note' => $deal->lost_note,
                'probability' => $deal->stage->probability(),
                'contact' => $deal->contact?->only('id', 'name', 'position', 'phone', 'email'),
                'won_quotation_id' => $deal->won_quotation_id,
                'created_at' => $deal->created_at->toIso8601String(),
            ],
            'histories' => $deal->histories->map(fn ($h) => [
                'id' => $h->id,
                'from' => $h->from_stage?->label(),
                'to' => $h->to_stage->label(),
                'to_stage' => $h->to_stage->value,
                'amount' => $h->amount,
                'user' => $h->user->name,
                'note' => $h->note,
                'created_at' => $h->created_at->toIso8601String(),
            ]),
            'quotations' => $deal->quotations->map(fn ($q) => [
                'id' => $q->id,
                'number' => $q->number,
                'status' => $q->status->value,
                'status_label' => $q->status->label(),
                'total' => $q->total,
                'valid_until' => $q->valid_until->toDateString(),
                'creator' => $q->creator->name,
            ]),
            'activities' => $activities->map(fn ($a) => Present::activity($a, $user)),
            'can' => [
                'update' => $user->can('update', $deal),
                'reassign' => $user->can('reassign', $deal),
                'reopen' => $user->can('reopen', $deal),
            ],
            'stages' => Options::stages(),
            'lost_reasons' => config('crm.lost_reasons'),
            'owners' => $user->isManager() ? Options::owners() : [],
            'activity_types' => Options::activityTypes(),
        ]);
    }

    public function edit(Request $request, Deal $deal): Response
    {
        $this->authorize('update', $deal);

        return Inertia::render('Deals/Form', [
            'deal' => $deal->only('id', 'number', 'title', 'customer_id', 'contact_id', 'amount', 'source') + [
                'expected_close_date' => $deal->expected_close_date?->toDateString(),
            ],
            'preset_customer' => null,
            ...$this->formOptions($request->user()),
        ]);
    }

    public function update(DealRequest $request, Deal $deal): RedirectResponse
    {
        $deal->update($request->validated());

        return redirect()->route('deals.show', $deal)->with('success', 'Deal diperbarui.');
    }

    /** Pindah tahap (drag di kanban atau tombol di halaman detail). */
    public function moveStage(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorize('update', $deal);
        $data = $request->validate([
            'stage' => ['required', Rule::enum(DealStage::class)],
            'lock_version' => ['required', 'integer'],
            'lost_reason' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $to = DealStage::from($data['stage']);
        $this->deals->moveStage($deal, $to, (int) $data['lock_version'], $request->user(), $data['lost_reason'] ?? null, $data['note'] ?? null);

        return back()->with('success', $to === DealStage::Lost ? "Deal {$deal->number} ditandai kalah." : "Deal {$deal->number} dipindah ke {$to->label()}.");
    }

    public function reopen(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorize('reopen', $deal);
        $this->deals->reopen($deal, $request->user());

        return back()->with('success', 'Deal dibuka kembali di tahap Kualifikasi.');
    }

    public function reassign(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorize('reassign', $deal);
        $data = $request->validate(['owner_id' => ['required', Rule::exists('users', 'id')]]);
        $owner = User::query()->findOrFail($data['owner_id']);
        $this->deals->reassign($deal, $owner, $request->user());

        return back()->with('success', "Deal dipindahkan ke {$owner->name}.");
    }

    private function search($query, string $q)
    {
        return $query->where(fn ($w) => $w->where('title', 'like', "%{$q}%")
            ->orWhere('number', 'like', "%{$q}%")
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$q}%")));
    }

    private function formOptions(User $user): array
    {
        return [
            'customers' => Options::customers(),
            'owners' => $user->isManager() ? Options::owners() : [],
            'stages' => Options::stages(openOnly: true),
            'sources' => config('crm.sources'),
        ];
    }
}

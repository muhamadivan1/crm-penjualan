<?php

namespace App\Http\Controllers;

use App\Enums\QuotationStatus;
use App\Http\Requests\QuotationRequest;
use App\Models\Deal;
use App\Models\Quotation;
use App\Services\QuotationService;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class QuotationController extends Controller
{
    public function __construct(private QuotationService $service) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $status = $request->string('status')->toString();
        $q = $request->string('q')->trim()->toString();

        $quotations = Quotation::query()
            ->with(Present::QUOTATION_WITH)
            ->whereHas('deal', fn ($d) => $d->visibleTo($user))
            ->when(QuotationStatus::tryFrom($status), fn ($query, $s) => $query->where('status', $s->value))
            ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")
                ->orWhereHas('deal.customer', fn ($c) => $c->where('name', 'like', "%{$q}%"))))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (Quotation $x) => Present::quotation($x));

        return Inertia::render('Quotations/Index', [
            'quotations' => $quotations,
            'filters' => ['status' => $status ?: null, 'q' => $q],
            'statuses' => Options::quotationStatuses(),
        ]);
    }

    public function create(Deal $deal): Response
    {
        $this->authorize('update', $deal);

        return Inertia::render('Quotations/Form', [
            'quotation' => null,
            'deal' => $this->dealHeader($deal),
            'default_valid_until' => now()->addDays(config('crm.quotation_valid_days'))->toDateString(),
            'products' => Options::products(),
            'rules' => Options::quotationRules(),
        ]);
    }

    public function store(QuotationRequest $request, Deal $deal): RedirectResponse
    {
        $data = $request->validated();
        // Satu transaksi: jika pengajuan gagal (mis. tanggal lewat), draf juga tidak tersimpan dobel
        $quotation = DB::transaction(function () use ($deal, $data, $request) {
            $quotation = $this->service->create($deal, $data['items'], $data, $request->user());
            if ($request->boolean('and_submit')) {
                $this->service->submit($quotation, $request->user());
            }

            return $quotation;
        });

        return redirect()->route('quotations.show', $quotation)->with('success', $this->savedMessage($quotation->refresh()));
    }

    public function show(Request $request, Quotation $quotation): Response
    {
        $this->authorize('view', $quotation);
        $user = $request->user();
        $quotation->load('items.product:id,sku,name,unit', 'deal.customer', 'deal.contact', 'deal.owner:id,name', 'creator:id,name', 'approver:id,name');
        $status = $quotation->status;
        $canUpdate = $user->can('update', $quotation);

        return Inertia::render('Quotations/Show', [
            'quotation' => [
                ...$quotation->only('id', 'number', 'subtotal', 'discount_total', 'tax_rate', 'tax_amount', 'total', 'max_discount_percent', 'notes', 'review_note'),
                'status' => $status->value,
                'status_label' => $status->label(),
                'valid_until' => $quotation->valid_until->toDateString(),
                'is_expired' => $status->isOpen() && $quotation->valid_until->lt(today()),
                'needs_approval' => $quotation->needsApproval(),
                'creator' => $quotation->creator->name,
                'approver' => $quotation->approver?->name,
                'created_at' => $quotation->created_at->toIso8601String(),
                'submitted_at' => $quotation->submitted_at?->toIso8601String(),
                'approved_at' => $quotation->approved_at?->toIso8601String(),
                'sent_at' => $quotation->sent_at?->toIso8601String(),
                'decided_at' => $quotation->decided_at?->toIso8601String(),
                'items' => $quotation->items->map(fn ($i) => [
                    'id' => $i->id,
                    'sku' => $i->product->sku,
                    'description' => $i->description,
                    'unit' => $i->product->unit,
                    'quantity' => $i->quantity,
                    'unit_price' => $i->unit_price,
                    'discount_percent' => $i->discount_percent,
                    'line_total' => $i->line_total,
                ]),
            ],
            'deal' => $this->dealHeader($quotation->deal) + ['owner' => $quotation->deal->owner->name],
            'customer' => $quotation->deal->customer->only('id', 'name', 'address', 'city', 'phone', 'email'),
            'contact' => $quotation->deal->contact?->only('name', 'position', 'phone', 'email'),
            'can' => [
                'edit' => $canUpdate && $status->canEdit(),
                'submit' => $canUpdate && $status === QuotationStatus::Draft,
                'approve' => $user->can('approve', $quotation),
                'send' => $canUpdate && $status === QuotationStatus::Approved,
                'decide' => $canUpdate && $status === QuotationStatus::Sent,
                'cancel' => $canUpdate && $status->canCancel(),
                'duplicate' => $canUpdate && ! $status->isOpen(),
            ],
            'threshold' => (float) config('crm.discount_approval_threshold'),
        ]);
    }

    /** Versi cetak (tanpa sidebar) untuk disimpan sebagai PDF lewat dialog cetak browser. */
    public function print(Quotation $quotation): Response
    {
        $this->authorize('view', $quotation);
        $quotation->load('items.product:id,sku,unit', 'deal.customer', 'deal.contact', 'deal.owner:id,name,email,phone');

        return Inertia::render('Quotations/Print', [
            'quotation' => $quotation->only('id', 'number', 'subtotal', 'discount_total', 'tax_rate', 'tax_amount', 'total', 'notes') + [
                'status' => $quotation->status->value,
                'valid_until' => $quotation->valid_until->toDateString(),
                'created_at' => $quotation->created_at->toIso8601String(),
                'items' => $quotation->items->map(fn ($i) => $i->only('id', 'description', 'quantity', 'unit_price', 'discount_percent', 'line_total') + [
                    'sku' => $i->product->sku, 'unit' => $i->product->unit,
                ]),
            ],
            'deal' => ['number' => $quotation->deal->number, 'title' => $quotation->deal->title],
            'customer' => $quotation->deal->customer->only('name', 'address', 'city', 'phone', 'email'),
            'contact' => $quotation->deal->contact?->only('name', 'position'),
            'sales' => $quotation->deal->owner->only('name', 'email', 'phone'),
        ]);
    }

    public function edit(Quotation $quotation): Response
    {
        $this->authorize('update', $quotation);
        abort_unless($quotation->status->canEdit(), 403);
        $quotation->load('items', 'deal');

        return Inertia::render('Quotations/Form', [
            'quotation' => [
                'id' => $quotation->id,
                'number' => $quotation->number,
                'valid_until' => $quotation->valid_until->toDateString(),
                'notes' => $quotation->notes,
                'review_note' => $quotation->review_note,
                'items' => $quotation->items->map(fn ($i) => $i->only('product_id', 'description', 'quantity', 'unit_price', 'discount_percent')),
            ],
            'deal' => $this->dealHeader($quotation->deal),
            'default_valid_until' => $quotation->valid_until->toDateString(),
            'products' => Options::products(),
            'rules' => Options::quotationRules() + ['tax_rate' => $quotation->tax_rate],
        ]);
    }

    public function update(QuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($quotation, $data, $request) {
            $this->service->update($quotation, $data['items'], $data);
            if ($request->boolean('and_submit')) {
                $this->service->submit($quotation, $request->user());
            }
        });

        return redirect()->route('quotations.show', $quotation)->with('success', $this->savedMessage($quotation->refresh()));
    }

    public function submit(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('update', $quotation);
        $this->service->submit($quotation, $request->user());

        return back()->with('success', $this->savedMessage($quotation));
    }

    public function approve(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('approve', $quotation);
        $this->service->approve($quotation, $request->user());

        return back()->with('success', "{$quotation->number} disetujui.");
    }

    public function rejectDiscount(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('approve', $quotation);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:255']], [], ['note' => 'catatan']);
        $this->service->rejectDiscount($quotation, $request->user(), $data['note']);

        return back()->with('success', "{$quotation->number} dikembalikan ke sales untuk direvisi.");
    }

    public function send(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('update', $quotation);
        $this->service->markSent($quotation, $request->user());

        return back()->with('success', "{$quotation->number} ditandai terkirim ke pelanggan.");
    }

    public function accept(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('update', $quotation);
        $this->service->accept($quotation, $request->user());

        return back()->with('success', 'Selamat! Penawaran diterima dan deal ditandai menang.');
    }

    public function markRejected(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('update', $quotation);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:255']], [], ['note' => 'alasan']);
        $this->service->markRejected($quotation, $data['note']);

        return back()->with('success', "{$quotation->number} ditandai ditolak pelanggan. Deal tetap terbuka.");
    }

    public function cancel(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('update', $quotation);
        $this->service->cancel($quotation);

        return back()->with('success', "{$quotation->number} dibatalkan.");
    }

    public function duplicate(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('update', $quotation);
        $copy = $this->service->duplicate($quotation, $request->user());

        return redirect()->route('quotations.edit', $copy)->with('success', "Revisi {$copy->number} dibuat dari {$quotation->number}. Silakan ubah lalu ajukan.");
    }

    private function dealHeader(Deal $deal): array
    {
        $deal->loadMissing('customer:id,name');

        return ['id' => $deal->id, 'number' => $deal->number, 'title' => $deal->title, 'customer' => $deal->customer->name];
    }

    private function savedMessage(Quotation $quotation): string
    {
        return match ($quotation->status) {
            QuotationStatus::PendingApproval => "{$quotation->number} diajukan dan menunggu persetujuan manajer karena diskonnya melebihi batas.",
            QuotationStatus::Approved => "{$quotation->number} siap dikirim ke pelanggan.",
            default => "{$quotation->number} disimpan sebagai draf.",
        };
    }
}

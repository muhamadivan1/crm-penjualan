<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Support\Options;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $q = $request->string('q')->trim()->toString();
        $mine = $request->boolean('mine');
        $industry = $request->string('industry')->toString();

        $customers = Customer::query()
            ->with('owner:id,name')
            // Ringkasan deal terbuka per pelanggan dalam satu query (tanpa N+1)
            ->withCount(['deals as open_deals' => fn ($d) => $d->open()])
            ->withSum(['deals as open_amount' => fn ($d) => $d->open()], 'amount')
            ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%")))
            ->when($mine, fn ($query) => $query->where('owner_id', $user->id))
            ->when($industry, fn ($query) => $query->where('industry', $industry))
            ->orderBy('name')
            ->paginate(15)->withQueryString()
            ->through(fn (Customer $c) => $c->only('id', 'code', 'name', 'industry', 'city', 'phone', 'is_active') + [
                'owner' => $c->owner->name,
                'open_deals' => (int) $c->open_deals,
                'open_amount' => (int) $c->open_amount,
            ]);

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => ['q' => $q, 'mine' => $mine, 'industry' => $industry ?: null],
            'industries' => config('crm.industries'),
        ]);
    }

    public function show(Request $request, Customer $customer): Response
    {
        $user = $request->user();
        $customer->load('owner:id,name', 'contacts');

        // Sales hanya melihat deal miliknya; deal sales lain cukup dihitung jumlahnya
        $deals = Deal::query()->where('customer_id', $customer->id)->with(Present::DEAL_WITH)->orderByDesc('id')->get();
        $visible = $deals->filter(fn (Deal $d) => $user->can('view', $d));

        $activities = Activity::query()->where('customer_id', $customer->id)->with(Present::ACTIVITY_WITH)
            ->orderByRaw('done_at IS NULL DESC')->orderByDesc('due_at')->limit(15)->get();

        return Inertia::render('Customers/Show', [
            'customer' => $customer->only('id', 'code', 'name', 'industry', 'city', 'address', 'phone', 'email', 'website', 'is_active') + [
                'owner' => ['id' => $customer->owner->id, 'name' => $customer->owner->name],
                'created_at' => $customer->created_at->toIso8601String(),
            ],
            'contacts' => $customer->contacts->map(fn ($c) => $c->only('id', 'name', 'position', 'phone', 'email', 'is_primary')),
            'deals' => $visible->map(fn ($d) => Present::deal($d))->values(),
            'hidden_deals' => $deals->count() - $visible->count(),
            'activities' => $activities->map(fn ($a) => Present::activity($a, $user)),
            'can' => ['update' => $user->can('update', $customer)],
            'activity_types' => Options::activityTypes(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Customers/Form', ['customer' => null, 'owners' => Options::owners(), 'industries' => config('crm.industries')]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();
        if (! $request->user()->isManager()) {
            $data['owner_id'] = $request->user()->id;
        }

        $customer = DB::transaction(fn () => Customer::create([...$data, 'code' => Customer::nextCode()]));

        return redirect()->route('customers.show', $customer)->with('success', "Pelanggan {$customer->code} ditambahkan.");
    }

    public function edit(Request $request, Customer $customer): Response
    {
        $this->authorize('update', $customer);

        return Inertia::render('Customers/Form', [
            'customer' => $customer->only('id', 'code', 'name', 'industry', 'city', 'address', 'phone', 'email', 'website', 'owner_id', 'is_active'),
            'owners' => Options::owners(),
            'industries' => config('crm.industries'),
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $data = $request->validated();
        if (! $request->user()->isManager()) {
            unset($data['owner_id']); // sales tidak bisa memindahkan akun ke orang lain
        }
        $customer->update($data);

        return redirect()->route('customers.show', $customer)->with('success', 'Data pelanggan diperbarui.');
    }
}

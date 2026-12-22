<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactRequest;
use App\Models\Contact;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** Kontak (PIC) dikelola langsung dari halaman detail pelanggan lewat modal. */
class ContactController extends Controller
{
    public function store(ContactRequest $request, Customer $customer): RedirectResponse
    {
        DB::transaction(function () use ($request, $customer) {
            $data = $request->validated();
            // Kontak pertama otomatis menjadi kontak utama
            $data['is_primary'] = ($data['is_primary'] ?? false) || ! $customer->contacts()->exists();
            $contact = $customer->contacts()->create($data);
            $this->keepSinglePrimary($contact);
        });

        return back()->with('success', 'Kontak ditambahkan.');
    }

    public function update(ContactRequest $request, Contact $contact): RedirectResponse
    {
        DB::transaction(function () use ($request, $contact) {
            $contact->update($request->validated());
            $this->keepSinglePrimary($contact);
        });

        return back()->with('success', 'Kontak diperbarui.');
    }

    public function destroy(Contact $contact): RedirectResponse
    {
        $this->authorize('update', $contact->customer);
        $contact->delete(); // deal yang memakai kontak ini otomatis menjadi tanpa kontak (nullOnDelete)

        return back()->with('success', 'Kontak dihapus.');
    }

    /** Hanya boleh ada satu kontak utama per pelanggan. */
    private function keepSinglePrimary(Contact $contact): void
    {
        if ($contact->is_primary) {
            Contact::query()->where('customer_id', $contact->customer_id)->whereKeyNot($contact->id)->update(['is_primary' => false]);
        }
    }
}

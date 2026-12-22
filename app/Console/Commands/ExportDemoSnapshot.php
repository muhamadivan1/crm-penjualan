<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SalesTarget;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ekspor isi database (hasil seeder) menjadi JSON untuk mode demo di browser,
 * sehingga demo memakai data yang sama persis dengan aplikasi aslinya.
 * Waktu disimpan sebagai epoch milidetik, tanggal (tanpa jam) sebagai "YYYY-MM-DD".
 */
class ExportDemoSnapshot extends Command
{
    protected $signature = 'demo:export {path=resources/js/demo/snapshot.json}';

    protected $description = 'Ekspor data database ke JSON untuk mode demo (artefak / GitHub Pages)';

    public function handle(): int
    {
        $ms = fn ($dt) => $dt ? (int) Carbon::parse($dt)->getTimestampMs() : null;

        $snapshot = [
            'exported_at' => now()->getTimestampMs(),
            'config' => config('crm'),
            'users' => User::orderBy('id')->get()->map(fn (User $u) => $u->only('id', 'name', 'email', 'department', 'phone', 'is_active') + [
                'role' => $u->role->value,
                'password' => 'Password123', // semua akun demo memakai password ini
            ]),
            'customers' => Customer::orderBy('id')->get()->map(fn (Customer $c) => $c->only('id', 'code', 'name', 'industry', 'city', 'address', 'phone', 'email', 'website', 'owner_id', 'is_active') + [
                'created_at' => $ms($c->created_at),
            ]),
            'contacts' => Contact::orderBy('id')->get(['id', 'customer_id', 'name', 'position', 'phone', 'email', 'is_primary']),
            'products' => Product::orderBy('id')->get(['id', 'sku', 'name', 'unit', 'price', 'description', 'is_active']),
            'deals' => Deal::orderBy('id')->get()->map(fn (Deal $d) => $d->only('id', 'number', 'title', 'customer_id', 'contact_id', 'owner_id', 'amount', 'source', 'lost_reason', 'lost_note', 'won_quotation_id', 'lock_version') + [
                'stage' => $d->stage->value,
                'expected_close_date' => $d->expected_close_date?->toDateString(),
                'stage_changed_at' => $ms($d->stage_changed_at),
                'closed_at' => $ms($d->closed_at),
                'created_at' => $ms($d->created_at),
                'updated_at' => $ms($d->updated_at),
            ]),
            'histories' => DealStageHistory::orderBy('id')->get()->map(fn (DealStageHistory $h) => $h->only('id', 'deal_id', 'amount', 'user_id', 'note') + [
                'from_stage' => $h->from_stage?->value,
                'to_stage' => $h->to_stage->value,
                'created_at' => $ms($h->created_at),
            ]),
            'activities' => Activity::orderBy('id')->get()->map(fn (Activity $a) => $a->only('id', 'customer_id', 'deal_id', 'owner_id', 'subject', 'notes', 'outcome') + [
                'type' => $a->type->value,
                'due_at' => $ms($a->due_at),
                'done_at' => $ms($a->done_at),
                'created_at' => $ms($a->created_at),
            ]),
            'quotations' => Quotation::orderBy('id')->get()->map(fn (Quotation $q) => $q->only(
                'id', 'number', 'deal_id', 'created_by', 'subtotal', 'discount_total', 'tax_rate', 'tax_amount', 'total', 'max_discount_percent', 'notes', 'approved_by', 'review_note',
            ) + [
                'status' => $q->status->value,
                'valid_until' => $q->valid_until->toDateString(),
                'submitted_at' => $ms($q->submitted_at),
                'approved_at' => $ms($q->approved_at),
                'sent_at' => $ms($q->sent_at),
                'decided_at' => $ms($q->decided_at),
                'created_at' => $ms($q->created_at),
            ]),
            'quotation_items' => QuotationItem::orderBy('id')->get(['id', 'quotation_id', 'product_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'line_total']),
            'targets' => SalesTarget::orderBy('id')->get(['id', 'user_id', 'period', 'amount']),
            'notifications' => DB::table('notifications')->orderBy('created_at')->get()->map(fn ($n) => [
                'id' => $n->id, 'user_id' => (int) $n->notifiable_id, 'data' => json_decode($n->data, true),
                'read_at' => $ms($n->read_at), 'created_at' => $ms($n->created_at),
            ]),
        ];

        $path = base_path($this->argument('path'));
        file_put_contents($path, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->info("Snapshot demo ditulis ke {$this->argument('path')} (".count($snapshot['deals']).' deal, '.count($snapshot['quotations']).' penawaran).');

        return self::SUCCESS;
    }
}

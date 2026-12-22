<?php

namespace Database\Seeders;

use App\Enums\ActivityType;
use App\Enums\DealStage;
use App\Enums\QuotationStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesTarget;
use App\Models\User;
use App\Services\DealService;
use App\Services\QuotationService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh untuk perusahaan perangkat lunak fiktif "PT Solusi Digital Nusantara"
 * yang menjual lisensi ERP/POS/HRIS/CRM beserta jasa implementasinya.
 *
 * Seeder ini TIDAK menulis tahap deal atau status penawaran secara langsung.
 * Ia "memutar ulang" ±5 bulan kerja tim sales lewat service yang sama dengan aplikasi
 * (deal baru → kualifikasi → penawaran → persetujuan diskon → kirim → menang/kalah),
 * sehingga riwayat tahap, notifikasi, dan laporan konsisten seperti pemakaian sungguhan.
 *
 * Angka acak memakai seed tetap (mt_srand) sehingga hasilnya selalu sama.
 */
class DatabaseSeeder extends Seeder
{
    private DealService $deals;

    private QuotationService $quotes;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Product> */
    private array $products = [];

    /** Rencana simulasi per deal: nasib akhir, kecepatan, jadwal langkah berikutnya. @var array<int, array<string, mixed>> */
    private array $plan = [];

    public function run(): void
    {
        mt_srand(42);
        $this->deals = app(DealService::class);
        $this->quotes = app(QuotationService::class);

        $today = CarbonImmutable::now()->startOfDay();
        $start = $today->subDays(160);
        Carbon::setTestNow($start->setTime(8, 0));

        $this->seedUsers();
        $this->seedProducts();
        $customers = $this->seedCustomers();
        $this->seedTargets($start, $today);

        for ($day = $start; $day->lt($today); $day = $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }
            $this->simulateDay($day, $customers);
        }

        $this->finalTouches($today, $customers);
        Carbon::setTestNow();
    }

    // ------------------------------------------------------------------ master data

    private function seedUsers(): void
    {
        $people = [
            'rina' => ['Rina Kusumawati', 'manager@crm.test', Role::Manager, 'Manajemen Penjualan', '0812-2200-1001'],
            'hendra' => ['Hendra Wijaya', 'hendra@crm.test', Role::Manager, 'Supervisor Penjualan', '0812-2200-1002'],
            'fajar' => ['Fajar Nugraha', 'sales@crm.test', Role::Sales, 'Tim Korporat', '0813-2200-2001'],
            'maya' => ['Maya Lestari', 'maya@crm.test', Role::Sales, 'Tim Korporat', '0813-2200-2002'],
            'bayu' => ['Bayu Pratama', 'bayu@crm.test', Role::Sales, 'Tim UMKM & Ritel', '0813-2200-2003'],
            'dewi' => ['Dewi Anggraini', 'dewi@crm.test', Role::Sales, 'Tim UMKM & Ritel', '0813-2200-2004'],
        ];
        foreach ($people as $key => [$name, $email, $role, $dept, $phone]) {
            $this->users[$key] = User::create([
                'name' => $name, 'email' => $email, 'password' => 'Password123', 'role' => $role,
                'department' => $dept, 'phone' => $phone, 'email_verified_at' => now(),
            ]);
        }
    }

    private function seedProducts(): void
    {
        $rows = [
            ['ERP-LIC', 'Lisensi ERP Cloud (per pengguna/tahun)', 'lisensi', 3_600_000],
            ['ERP-IMPL', 'Jasa Implementasi ERP', 'paket', 45_000_000],
            ['POS-LIC', 'Lisensi POS (per outlet/tahun)', 'lisensi', 2_400_000],
            ['POS-HW', 'Paket Hardware Kasir (PC, laci, printer, scanner)', 'set', 8_750_000],
            ['HRIS-LIC', 'Lisensi HRIS (per karyawan/tahun)', 'lisensi', 120_000],
            ['HRIS-IMPL', 'Jasa Implementasi HRIS', 'paket', 15_000_000],
            ['CRM-LIC', 'Lisensi CRM (per pengguna/tahun)', 'lisensi', 1_800_000],
            ['TRN-DAY', 'Pelatihan Pengguna On-site', 'hari', 3_500_000],
            ['CLD-VPS', 'Cloud Server Terkelola', 'bulan', 1_250_000],
            ['SUP-PRIO', 'Dukungan Teknis Prioritas', 'tahun', 12_000_000],
            ['INT-API', 'Integrasi API Sistem Pihak Ketiga', 'paket', 18_000_000],
            ['DATA-MIG', 'Migrasi Data dari Sistem Lama', 'paket', 7_500_000],
            ['SCN-BC', 'Barcode Scanner Nirkabel', 'unit', 1_350_000],
            ['PRN-80', 'Printer Thermal 80mm', 'unit', 1_650_000],
        ];
        foreach ($rows as [$sku, $name, $unit, $price]) {
            $this->products[$sku] = Product::create(['sku' => $sku, 'name' => $name, 'unit' => $unit, 'price' => $price]);
        }
        Product::create(['sku' => 'POS-LIC-V1', 'name' => 'Lisensi POS Versi Lama (tidak dijual lagi)', 'unit' => 'lisensi', 'price' => 1_900_000, 'is_active' => false]);
    }

    /** @return array<string, list<Customer>> pelanggan per sales */
    private function seedCustomers(): array
    {
        $list = [
            ['PT Sinar Niaga Nusantara', 'Distribusi', 'Bandung', 'fajar', 'Andi Saputra', 'Manajer Operasional'],
            ['PT Andalas Farma Medika', 'Kesehatan', 'Jakarta', 'fajar', 'dr. Sari Wulandari', 'Direktur Operasional'],
            ['PT Garuda Plastik Indonesia', 'Manufaktur', 'Bekasi', 'fajar', 'Teguh Santoso', 'Kepala TI'],
            ['PT Nusa Logistik Ekspres', 'Distribusi', 'Surabaya', 'fajar', 'Rudi Hartono', 'GM Operasional'],
            ['PT Indo Tekstil Parahyangan', 'Manufaktur', 'Bandung', 'fajar', 'Lina Marlina', 'Manajer HRD'],
            ['PT Bumi Agro Lestari', 'Manufaktur', 'Subang', 'fajar', 'Agus Firmansyah', 'Direktur Keuangan'],
            ['Yayasan Pendidikan Cendekia Bangsa', 'Pendidikan', 'Bandung', 'maya', 'Ibu Ratna Dewi', 'Ketua Yayasan'],
            ['RS Ibu dan Anak Kasih Bunda', 'Kesehatan', 'Bandung', 'maya', 'Hana Pertiwi', 'Kepala Bagian Umum'],
            ['Koperasi Karyawan Sejahtera Abadi', 'Jasa Keuangan', 'Bandung', 'maya', 'Dedi Kurniawan', 'Ketua Koperasi'],
            ['PT Mega Kreasi Digital', 'Teknologi', 'Jakarta', 'maya', 'Kevin Halim', 'COO'],
            ['Politeknik Harapan Bangsa', 'Pendidikan', 'Cimahi', 'maya', 'Ir. Bambang Sutrisno', 'Wakil Direktur II'],
            ['BPR Dana Makmur', 'Jasa Keuangan', 'Cirebon', 'maya', 'Wawan Setiawan', 'Direktur'],
            ['PT Mitra Boga Lestari', 'Ritel', 'Bandung', 'bayu', 'Yuni Astuti', 'Pemilik'],
            ['PT Cahaya Retail Nusantara', 'Ritel', 'Jakarta', 'bayu', 'Ferry Gunawan', 'Manajer Toko'],
            ['PT Rasa Kopi Priangan', 'Ritel', 'Bandung', 'bayu', 'Raka Mahendra', 'Founder'],
            ['PT Sumber Rejeki Elektronik', 'Ritel', 'Semarang', 'bayu', 'Hendro Susilo', 'Pemilik'],
            ['CV Makmur Jaya Distribusi', 'Distribusi', 'Tasikmalaya', 'bayu', 'Ujang Supriatna', 'Direktur'],
            ['Hotel Puri Asri Lembang', 'Perhotelan', 'Bandung Barat', 'dewi', 'Melati Kusuma', 'Hotel Manager'],
            ['PT Arunika Hospitality Group', 'Perhotelan', 'Yogyakarta', 'dewi', 'Dimas Prasetyo', 'IT Manager'],
            ['Klinik Pratama Sehat Sentosa', 'Kesehatan', 'Garut', 'dewi', 'dr. Asep Ruhiyat', 'Penanggung Jawab'],
            ['CV Karya Mandiri Teknik', 'Manufaktur', 'Cimahi', 'dewi', 'Joko Purnomo', 'Pemilik'],
            ['PT Tirta Pangan Sentosa', 'Manufaktur', 'Sumedang', 'dewi', 'Siti Nurhaliza', 'Manajer Keuangan'],
            ['BUMDes Maju Bersama', 'Pemerintahan', 'Sumedang', 'dewi', 'Pak Ujang Hidayat', 'Direktur BUMDes'],
        ];

        $byOwner = [];
        foreach ($list as $i => [$name, $industry, $city, $owner, $contact, $position]) {
            $slug = str($name)->after(' ')->slug()->limit(18, '')->toString();
            $customer = DB::transaction(fn () => Customer::create([
                'code' => Customer::nextCode(), 'name' => $name, 'industry' => $industry, 'city' => $city,
                'address' => 'Jl. '.$this->pick(['Asia Afrika', 'Soekarno-Hatta', 'Gatot Subroto', 'Ahmad Yani', 'Diponegoro', 'Merdeka']).' No. '.mt_rand(3, 220),
                'phone' => '0'.mt_rand(21, 274).'-'.mt_rand(500, 899).'-'.mt_rand(1000, 9999),
                'email' => "info@{$slug}.co.id", 'owner_id' => $this->users[$owner]->id,
            ]));
            $customer->contacts()->create([
                'name' => $contact, 'position' => $position, 'is_primary' => true,
                'phone' => '0812-'.mt_rand(1000, 9999).'-'.mt_rand(1000, 9999), 'email' => str($contact)->before(' ')->lower()->ascii().'@'.$slug.'.co.id',
            ]);
            if ($i % 3 === 0) {
                $customer->contacts()->create(['name' => $this->pick(['Rizky Ramadhan', 'Nadia Putri', 'Fikri Hakim', 'Tania Oktaviani']), 'position' => 'Staf Pengadaan', 'phone' => '0857-'.mt_rand(1000, 9999).'-'.mt_rand(1000, 9999)]);
            }
            $byOwner[$owner][] = $customer;
        }
        // Pelanggan nonaktif (sudah tutup usaha) untuk contoh filter
        Customer::create(['code' => 'CUS-0099', 'name' => 'CV Lama Sentosa (tutup)', 'industry' => 'Ritel', 'city' => 'Bandung', 'owner_id' => $this->users['bayu']->id, 'is_active' => false]);

        return $byOwner;
    }

    private function seedTargets(CarbonImmutable $start, CarbonImmutable $today): void
    {
        $base = ['fajar' => 260_000_000, 'maya' => 220_000_000, 'bayu' => 140_000_000, 'dewi' => 160_000_000];
        for ($m = $start->startOfMonth(); $m->lte($today); $m = $m->addMonthNoOverflow()) {
            foreach ($base as $key => $amount) {
                SalesTarget::create(['user_id' => $this->users[$key]->id, 'period' => $m->format('Y-m'), 'amount' => $amount + mt_rand(0, 4) * 10_000_000]);
            }
        }
    }

    // ------------------------------------------------------------------ simulasi harian

    /** @param array<string, list<Customer>> $customers */
    private function simulateDay(CarbonImmutable $day, array $customers): void
    {
        // 00:10 scheduler: penawaran lewat masa berlaku -> kedaluwarsa
        Carbon::setTestNow($day->setTime(0, 10));
        $this->quotes->expireOverdue();

        // Manajer memeriksa penawaran yang menunggu persetujuan setiap pagi
        Carbon::setTestNow($day->setTime(8, mt_rand(15, 50)));
        $this->reviewPendingQuotations();

        // Deal baru dari tiap sales
        foreach (['fajar', 'maya', 'bayu', 'dewi'] as $key) {
            if (mt_rand(1, 100) <= 22) {
                Carbon::setTestNow($day->setTime(mt_rand(9, 11), mt_rand(0, 59)));
                $this->newDeal($this->users[$key], $this->pick($customers[$key]));
            }
        }

        // Deal yang sudah waktunya maju ke langkah berikutnya
        foreach (Deal::query()->open()->with('owner')->orderBy('id')->get() as $deal) {
            $plan = $this->plan[$deal->id] ?? null;
            if (! $plan || $plan['next']->gt($day)) {
                continue;
            }
            Carbon::setTestNow($day->setTime(mt_rand(13, 16), mt_rand(0, 59)));
            $this->step($deal);
            // Setelah penawaran terkirim pelanggan biasanya cepat merespons (sebelum masa berlaku habis)
            $hasSent = $deal->quotations()->where('status', QuotationStatus::Sent->value)->exists();
            $this->plan[$deal->id]['next'] = $day->addDays($hasSent ? mt_rand(2, 4) : $plan['speed'] + mt_rand(0, 3));
        }
    }

    private function newDeal(User $owner, Customer $customer, ?User $by = null): Deal
    {
        $template = $this->templateFor($customer->industry);
        $lines = $this->linesFor($template);
        $estimate = (int) round(array_sum(array_map(fn ($l) => $l['quantity'] * $l['unit_price'], $lines)) * mt_rand(85, 120) / 100, -5);
        $customer->loadMissing('contacts');

        $deal = $this->deals->create([
            'title' => $this->titleFor($template, $lines),
            'customer_id' => $customer->id,
            'contact_id' => $customer->contacts->first()?->id,
            'owner_id' => $owner->id,
            'amount' => $estimate,
            'expected_close_date' => now()->addDays(mt_rand(30, 70))->toDateString(),
            'source' => $this->pick(config('crm.sources')),
        ], $by ?? $owner);

        $this->doneActivity($deal, ActivityType::Call, 'Telepon perkenalan', 'Pelanggan tertarik, minta jadwal presentasi.');

        $roll = mt_rand(1, 100);
        $this->plan[$deal->id] = [
            'template' => $template,
            'lines' => $lines,
            'fate' => $roll <= 47 ? 'win' : ($roll <= 82 ? 'lose' : 'slow'),
            'speed' => mt_rand(4, 9),
            'next' => CarbonImmutable::now()->startOfDay()->addDays(mt_rand(2, 5)),
        ];

        return $deal;
    }

    /** Satu langkah maju sesuai tahap & nasib deal. */
    private function step(Deal $deal): void
    {
        $plan = $this->plan[$deal->id];
        $owner = $deal->owner;
        $quotation = $deal->quotations()->first(); // terbaru (relasi diurutkan desc)

        // Deal "lambat" kadang tidak ada kemajuan
        if ($plan['fate'] === 'slow' && mt_rand(1, 100) <= 60) {
            return;
        }

        switch ($deal->stage) {
            case DealStage::Prospecting:
                $this->move($deal, DealStage::Qualification, $owner);
                $this->doneActivity($deal, ActivityType::Meeting, 'Presentasi & demo produk', 'Kebutuhan dikonfirmasi, pelanggan minta penawaran.');
                break;

            case DealStage::Qualification:
                if ($plan['fate'] === 'lose' && mt_rand(1, 100) <= 35) {
                    $this->lose($deal, $owner);
                    break;
                }
                // Penawaran sebelumnya masih menunggu manajer -> tunggu; sudah disetujui -> kirim
                if ($quotation && $quotation->status->isOpen()) {
                    if ($quotation->status === QuotationStatus::Approved) {
                        $this->sendIfValid($quotation, $owner);
                    }
                    break;
                }
                $this->createAndSubmit($deal, $plan['lines'], $owner, $this->discount());
                break;

            case DealStage::Proposal:
                if (! $quotation || $quotation->status->isOpen() === false) {
                    $this->revise($deal, $plan, $owner);
                    break;
                }
                if ($quotation->status === QuotationStatus::Approved) {
                    $this->sendIfValid($quotation, $owner);
                    break;
                }
                if ($quotation->status === QuotationStatus::Sent) {
                    $this->move($deal, DealStage::Negotiation, $owner, 'Pelanggan meminta negosiasi harga');
                    $this->doneActivity($deal, ActivityType::Meeting, 'Negosiasi harga', 'Pelanggan meminta tambahan diskon dan termin pembayaran.');
                }
                break;

            case DealStage::Negotiation:
                $this->negotiate($deal, $quotation, $plan, $owner);
                break;

            default:
                break;
        }
    }

    private function negotiate(Deal $deal, ?Quotation $quotation, array $plan, User $owner): void
    {
        // Penawaran lama sudah tidak berlaku / ditolak -> buat revisi (atau menyerah)
        if (! $quotation || ! $quotation->status->isOpen()) {
            $this->revise($deal, $plan, $owner);

            return;
        }
        if ($quotation->status === QuotationStatus::Approved) {
            $this->sendIfValid($quotation, $owner);

            return;
        }
        if ($quotation->status !== QuotationStatus::Sent) {
            return; // masih draf / menunggu persetujuan manajer
        }

        if ($plan['fate'] === 'win') {
            $this->quotes->accept($quotation, $owner);
            $this->doneActivity($deal->refresh(), ActivityType::Task, 'Serah terima ke tim implementasi', 'PO pelanggan diterima, jadwal kick-off disepakati.');
        } elseif ($plan['fate'] === 'lose') {
            if (mt_rand(1, 100) <= 50) {
                $this->quotes->markRejected($quotation, $this->pick(['Anggaran tahun ini sudah habis', 'Harga kompetitor lebih murah', 'Manajemen menunda proyek']));
            } else {
                $this->lose($deal, $owner);
            }
        }
        // 'slow' -> tetap menunggu jawaban pelanggan
    }

    // ------------------------------------------------------------------ helper aksi

    /**
     * Penawaran terakhir kedaluwarsa/ditolak: buat revisi dengan diskon sedikit lebih besar.
     * Deal yang memang akan kalah, atau sudah pernah direvisi tapi tetap tidak ada kabar, ditutup kalah.
     */
    private function revise(Deal $deal, array $plan, User $owner): void
    {
        $revisions = $plan['revisions'] ?? 0;
        if ($plan['fate'] === 'lose' || ($plan['fate'] === 'slow' && $revisions >= 1) || $revisions >= 2) {
            $this->lose($deal, $owner, $plan['fate'] === 'slow' ? 'Tidak ada respons' : null);

            return;
        }
        $this->plan[$deal->id]['revisions'] = $revisions + 1;
        $this->createAndSubmit($deal, $plan['lines'], $owner, min(15, $this->discount() + 5));
    }

    private function createAndSubmit(Deal $deal, array $lines, User $owner, float $discount): Quotation
    {
        $withDiscount = array_map(fn ($l) => [...$l, 'discount_percent' => in_array($l['sku'], ['POS-HW', 'SCN-BC', 'PRN-80'], true) ? min($discount, 5) : $discount], $lines);
        $quotation = $this->quotes->create($deal, $withDiscount, ['notes' => 'Harga sudah termasuk instalasi standar. Pembayaran 50% di muka, 50% setelah go-live.'], $owner);
        $this->quotes->submit($quotation, $owner);
        $quotation->refresh();
        if ($quotation->status === QuotationStatus::Approved) {
            $this->quotes->markSent($quotation, $owner);
        }

        return $quotation;
    }

    private function sendIfValid(Quotation $quotation, User $owner): void
    {
        if ($quotation->valid_until->gte(today())) {
            $this->quotes->markSent($quotation, $owner);
        }
    }

    /** Manajer menyetujui sebagian besar diskon; sesekali mengembalikan ke sales, yang lalu merevisi. */
    private function reviewPendingQuotations(): void
    {
        $pending = Quotation::query()->with('deal.owner')->where('status', QuotationStatus::PendingApproval->value)->orderBy('id')->get();
        foreach ($pending as $quotation) {
            $manager = $quotation->created_by === $this->users['rina']->id ? $this->users['hendra'] : $this->pick([$this->users['rina'], $this->users['rina'], $this->users['hendra']]);
            if (mt_rand(1, 100) <= 82) {
                $this->quotes->approve($quotation, $manager);

                continue;
            }
            $this->quotes->rejectDiscount($quotation, $manager, 'Diskon terlalu besar untuk volume ini, maksimal 10%.');
            // Sales merevisi diskon ke batas aman lalu mengajukan ulang
            $quotation->load('items.product');
            $lines = $quotation->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price,
                'discount_percent' => min(10, $i->discount_percent), 'description' => $i->description,
            ])->all();
            $this->quotes->update($quotation, $lines, ['valid_until' => now()->addDays(14)->toDateString(), 'notes' => $quotation->notes]);
            $this->quotes->submit($quotation->refresh(), $quotation->deal->owner);
        }
    }

    private function move(Deal $deal, DealStage $to, User $by, ?string $note = null): void
    {
        $this->deals->moveStage($deal->refresh(), $to, $deal->lock_version, $by, null, $note);
    }

    private function lose(Deal $deal, User $by, ?string $reason = null): void
    {
        $reason ??= $this->pick(config('crm.lost_reasons'), [30, 25, 18, 14, 8, 5]);
        $notes = [
            'Harga terlalu tinggi' => 'Anggaran pelanggan jauh di bawah penawaran.',
            'Memilih kompetitor' => 'Pelanggan memilih vendor lokal yang sudah dikenal.',
            'Anggaran ditunda' => 'Proyek digeser ke tahun anggaran berikutnya.',
            'Tidak ada respons' => 'Tiga kali follow-up tidak dibalas.',
            'Kebutuhan berubah' => 'Pelanggan memutuskan mengembangkan sistem sendiri.',
            'Lainnya' => 'Terjadi pergantian manajemen di pihak pelanggan.',
        ];
        $deal->refresh();
        $this->deals->moveStage($deal, DealStage::Lost, $deal->lock_version, $by, $reason, $notes[$reason]);
    }

    private function doneActivity(Deal $deal, ActivityType $type, string $subject, string $outcome): void
    {
        Activity::create([
            'customer_id' => $deal->customer_id, 'deal_id' => $deal->id, 'owner_id' => $deal->owner_id, 'type' => $type,
            'subject' => $subject, 'due_at' => now()->subMinutes(mt_rand(20, 90)), 'done_at' => now(), 'outcome' => $outcome,
        ]);
    }

    private function pendingActivity(Deal $deal, ActivityType $type, string $subject, CarbonImmutable $due, ?string $notes = null): void
    {
        Activity::create([
            'customer_id' => $deal->customer_id, 'deal_id' => $deal->id, 'owner_id' => $deal->owner_id, 'type' => $type,
            'subject' => $subject, 'notes' => $notes, 'due_at' => $due,
        ]);
    }

    // ------------------------------------------------------------------ penutup: kondisi "hari ini"

    /** @param array<string, list<Customer>> $customers */
    private function finalTouches(CarbonImmutable $today, array $customers): void
    {
        Carbon::setTestNow($today->setTime(0, 10));
        $this->quotes->expireOverdue();

        // Pagi ini: Fajar membuat penawaran besar dengan diskon 15% -> menunggu persetujuan manajer
        Carbon::setTestNow($today->setTime(7, 40));
        $big = $this->newDeal($this->users['fajar'], $customers['fajar'][0]);
        $this->plan[$big->id]['fate'] = 'slow';
        $this->move($big, DealStage::Qualification, $this->users['fajar']);
        $this->createAndSubmit($big, $this->linesFor('erp', 35), $this->users['fajar'], 15);

        // Maya: diskon 12,5% juga menunggu persetujuan
        $maya = Deal::query()->open()->where('owner_id', $this->users['maya']->id)->where('stage', DealStage::Qualification->value)->whereDoesntHave('quotations')->first()
            ?? $this->newDeal($this->users['maya'], $customers['maya'][1]);
        $this->createAndSubmit($maya, $this->plan[$maya->id]['lines'] ?? $this->linesFor('hris'), $this->users['maya'], 12.5);

        // Bayu: penawaran dikembalikan manajer (draf dengan catatan revisi)
        Carbon::setTestNow($today->setTime(8, 20));
        $bayu = $this->newDeal($this->users['bayu'], $customers['bayu'][2]);
        $this->move($bayu, DealStage::Qualification, $this->users['bayu']);
        $returned = $this->createAndSubmit($bayu, $this->linesFor('pos', 8), $this->users['bayu'], 20);
        $this->quotes->rejectDiscount($returned, $this->users['rina'], 'Diskon 20% hanya untuk pembelian di atas 20 outlet. Turunkan ke 10%.');

        // Manajer membuat deal untuk Dewi (Dewi mendapat notifikasi)
        Carbon::setTestNow($today->setTime(8, 45));
        $assigned = $this->newDeal($this->users['dewi'], $customers['dewi'][1], $this->users['rina']);
        $this->plan[$assigned->id]['fate'] = 'slow';

        // Agenda follow-up untuk setiap deal terbuka yang belum punya jadwal
        Carbon::setTestNow($today->setTime(7, 0));
        $subjects = [
            DealStage::Prospecting->value => [ActivityType::Call, 'Telepon jadwalkan presentasi'],
            DealStage::Qualification->value => [ActivityType::Meeting, 'Presentasi & demo ke tim pengguna'],
            DealStage::Proposal->value => [ActivityType::Call, 'Follow-up penawaran yang dikirim'],
            DealStage::Negotiation->value => [ActivityType::Meeting, 'Negosiasi final & termin pembayaran'],
        ];
        $deals = Deal::query()->open()->with('customer')->orderBy('id')->get();
        foreach ($deals as $i => $deal) {
            [$type, $subject] = $subjects[$deal->stage->value];
            // Sebagian terlambat (kemarin/lusa lalu), sebagian hari ini, sisanya minggu depan
            $due = match ($i % 5) {
                0 => $today->subDays(mt_rand(1, 3))->setTime(10, 0),
                1, 2 => $today->setTime(mt_rand(9, 16), 0),
                default => $today->addDays(mt_rand(1, 8))->setTime(mt_rand(9, 15), 30),
            };
            $this->pendingActivity($deal, $type, $subject, $due);
        }
        $this->pendingActivity($big, ActivityType::Email, 'Kirim studi kasus implementasi ERP manufaktur', $today->setTime(15, 0), 'Lampirkan testimoni klien sejenis.');

        // Deal lama Bayu dipindah ke Maya oleh manajer (contoh reassign)
        Carbon::setTestNow($today->setTime(9, 5));
        $toMove = Deal::query()->open()->where('owner_id', $this->users['bayu']->id)->orderBy('id')->first();
        if ($toMove) {
            $this->deals->reassign($toMove, $this->users['maya'], $this->users['rina']);
        }

        // Notifikasi yang lebih lama dari 3 hari dianggap sudah dibaca
        DB::table('notifications')->where('created_at', '<', $today->subDays(3))->update(['read_at' => DB::raw('created_at')]);
    }

    // ------------------------------------------------------------------ template deal

    private function templateFor(?string $industry): string
    {
        $weights = match ($industry) {
            'Ritel' => ['pos' => 60, 'hardware' => 20, 'crm' => 10, 'cloud' => 10],
            'Manufaktur', 'Distribusi' => ['erp' => 45, 'hardware' => 20, 'hris' => 20, 'cloud' => 15],
            'Kesehatan', 'Pendidikan' => ['hris' => 45, 'erp' => 25, 'cloud' => 30],
            'Perhotelan' => ['pos' => 40, 'hris' => 30, 'crm' => 30],
            'Jasa Keuangan', 'Teknologi' => ['crm' => 45, 'cloud' => 30, 'hris' => 25],
            default => ['erp' => 25, 'pos' => 25, 'hris' => 25, 'cloud' => 25],
        };

        return $this->pick(array_keys($weights), array_values($weights));
    }

    /** @return list<array{sku:string, product_id:int, quantity:int, unit_price:int, discount_percent:float}> */
    private function linesFor(string $template, ?int $size = null): array
    {
        $line = fn (string $sku, int $qty) => [
            'sku' => $sku, 'product_id' => $this->products[$sku]->id, 'quantity' => $qty,
            'unit_price' => $this->products[$sku]->price, 'discount_percent' => 0.0,
        ];

        if ($template === 'pos') {
            $outlets = $size ?? mt_rand(2, 15);

            return [$line('POS-LIC', $outlets), $line('POS-HW', $outlets), $line('TRN-DAY', 1)];
        }

        return match ($template) {
            'erp' => array_values(array_filter([
                $line('ERP-LIC', $size ?? mt_rand(2, 8) * 5), $line('ERP-IMPL', 1), $line('TRN-DAY', mt_rand(2, 5)),
                mt_rand(0, 1) ? $line('DATA-MIG', 1) : null, mt_rand(0, 1) ? $line('SUP-PRIO', 1) : null,
            ])),
            'hris' => array_values(array_filter([
                $line('HRIS-LIC', $size ?? mt_rand(8, 60) * 10), $line('HRIS-IMPL', 1), $line('TRN-DAY', mt_rand(1, 2)),
                mt_rand(0, 2) === 0 ? $line('INT-API', 1) : null,
            ])),
            'crm' => array_values(array_filter([$line('CRM-LIC', $size ?? mt_rand(5, 25)), $line('TRN-DAY', 1), mt_rand(0, 1) ? $line('INT-API', 1) : null])),
            'cloud' => [$line('CLD-VPS', 12), $line('DATA-MIG', 1), $line('SUP-PRIO', 1)],
            default => [$line('SCN-BC', $size ?? mt_rand(5, 30)), $line('PRN-80', mt_rand(3, 12))],
        };
    }

    private function titleFor(string $template, array $lines): string
    {
        return match ($template) {
            'erp' => "Implementasi ERP {$lines[0]['quantity']} pengguna",
            'pos' => "Sistem kasir {$lines[0]['quantity']} outlet",
            'hris' => "HRIS untuk {$lines[0]['quantity']} karyawan",
            'crm' => "CRM tim sales {$lines[0]['quantity']} pengguna",
            'cloud' => 'Migrasi server ke cloud terkelola',
            default => 'Pengadaan perangkat gudang & kasir',
        };
    }

    /** Sebagian besar diskon kecil; sesekali di atas batas persetujuan (10%). */
    private function discount(): float
    {
        return (float) $this->pick([0, 2.5, 5, 7.5, 10, 12.5, 15, 20], [22, 14, 20, 12, 14, 8, 6, 4]);
    }

    /**
     * Pilih satu elemen secara acak (deterministik, memakai mt_rand).
     *
     * @template T
     *
     * @param  list<T>  $items
     * @param  list<int>|null  $weights
     * @return T
     */
    private function pick(array $items, ?array $weights = null): mixed
    {
        $items = array_values($items);
        if ($weights === null) {
            return $items[mt_rand(0, count($items) - 1)];
        }
        $roll = mt_rand(1, array_sum($weights));
        foreach ($items as $i => $item) {
            if (($roll -= $weights[$i]) <= 0) {
                return $item;
            }
        }

        return $items[0];
    }
}

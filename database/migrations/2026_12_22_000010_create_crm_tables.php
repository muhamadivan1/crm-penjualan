<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema CRM penjualan.
 *
 * Catatan desain:
 *  - Semua nilai uang disimpan sebagai BIGINT rupiah utuh (bukan float/decimal)
 *    agar penjumlahan selalu tepat dan sama persis antara PHP, MySQL, dan JavaScript.
 *  - deals.lock_version dipakai untuk optimistic locking: dua orang yang menggeser
 *    deal yang sama di papan kanban tidak saling menimpa tanpa sadar.
 *  - deal_stage_histories bersifat append-only (tidak pernah di-update) sehingga
 *    laporan lama waktu per tahap & konversi bisa dihitung ulang kapan saja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();           // CUS-0001
            $table->string('name', 150);
            $table->string('industry', 60)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('website', 150)->nullable();
            $table->foreignId('owner_id')->constrained('users'); // sales penanggung jawab akun
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('position', 80)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 30)->unique();
            $table->string('name', 150);
            $table->string('unit', 20)->default('unit');
            $table->unsignedBigInteger('price');              // harga jual standar (rupiah)
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();         // DL-202612-0001
            $table->string('title', 150);
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->constrained('users');
            $table->string('stage', 20)->default('prospecting');
            $table->unsignedBigInteger('amount')->default(0); // estimasi nilai; saat menang = total penawaran
            $table->date('expected_close_date')->nullable();
            $table->string('source', 40)->nullable();
            $table->string('lost_reason', 60)->nullable();
            $table->string('lost_note', 255)->nullable();
            $table->unsignedBigInteger('won_quotation_id')->nullable(); // FK ditambahkan setelah tabel quotations ada
            $table->timestamp('stage_changed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index(['owner_id', 'stage']);
            $table->index(['stage', 'closed_at']);
        });

        Schema::create('deal_stage_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->string('from_stage', 20)->nullable();   // null = deal baru dibuat
            $table->string('to_stage', 20);
            $table->unsignedBigInteger('amount');             // nilai deal saat itu (untuk laporan historis)
            $table->foreignId('user_id')->constrained();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['deal_id', 'created_at']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->constrained('users');
            $table->string('type', 20);
            $table->string('subject', 150);
            $table->text('notes')->nullable();
            $table->dateTime('due_at');
            $table->dateTime('done_at')->nullable();
            $table->string('outcome', 255)->nullable();     // hasil follow-up, diisi saat ditandai selesai
            $table->timestamps();
            $table->index(['owner_id', 'done_at', 'due_at']);
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();         // QUO-202612-0001
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('status', 20)->default('draft');
            $table->date('valid_until');
            $table->unsignedBigInteger('subtotal')->default(0);       // sebelum diskon
            $table->unsignedBigInteger('discount_total')->default(0);
            $table->decimal('tax_rate', 5, 2);                        // disalin saat dibuat agar dokumen lama tidak berubah
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->decimal('max_discount_percent', 5, 2)->default(0); // diskon baris tertinggi (dasar aturan persetujuan)
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();             // diterima / ditolak / kedaluwarsa / batal
            $table->string('review_note', 255)->nullable();          // catatan manajer saat menolak diskon / alasan pelanggan
            $table->timestamps();
            $table->index(['status', 'valid_until']);
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->unsignedBigInteger('line_total');
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->foreign('won_quotation_id')->references('id')->on('quotations')->nullOnDelete();
        });

        Schema::create('sales_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7);                      // "2026-12"
            $table->unsignedBigInteger('amount');
            $table->timestamps();
            $table->unique(['user_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::table('deals', fn (Blueprint $table) => $table->dropForeign(['won_quotation_id']));
        Schema::dropIfExists('sales_targets');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('deal_stage_histories');
        Schema::dropIfExists('deals');
        Schema::dropIfExists('products');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('customers');
    }
};

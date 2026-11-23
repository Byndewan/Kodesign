<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penawaran, invoice, pembayaran manual (transfer bank / e-wallet / QRIS) & rekening tujuan.
 * Semua nominal dalam Rupiah (bilangan bulat).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Penomoran dokumen tanpa celah (INV-2611-001, dst.), dikunci per transaksi.
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30);
            $table->string('period', 10);
            $table->unsignedInteger('last')->default(0);
            $table->unique(['key', 'period']);
        });

        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // bank | ewallet | qris
            $table->string('provider', 60); // BCA, Mandiri, GoPay, OVO, QRIS…
            $table->string('account_name', 120)->nullable();
            $table->string('account_number', 60)->nullable();
            $table->string('qris_path')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->string('recipient_name', 150);
            $table->string('recipient_email');
            $table->string('recipient_company', 150)->nullable();
            $table->string('locale', 5)->default('id');
            $table->date('issue_date');
            $table->date('valid_until')->nullable();
            $table->string('status', 20)->default('draft');
            $table->json('items');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->decimal('ppn_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('ppn_amount')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->string('token', 64)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->string('accepted_by_name', 150)->nullable();
            $table->text('decline_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'valid_until']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('status', 20)->default('draft');
            $table->json('items');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->decimal('ppn_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('ppn_amount')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('amount_paid')->default(0); // kas diterima + PPh 23 dipotong (terverifikasi)
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique(); // nomor kwitansi, diberikan saat diverifikasi
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount'); // uang yang benar-benar diterima
            $table->unsignedBigInteger('withholding_amount')->default(0); // PPh 23 dipotong klien
            $table->string('method', 20); // bank | ewallet | qris
            $table->foreignId('payment_account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('paid_at');
            $table->string('reference', 120)->nullable();
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            $table->string('status', 20)->default('pending'); // pending | verified | rejected
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->nullableMorphs('submitted_by');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('lead_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
        });
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('payment_accounts');
        Schema::dropIfExists('number_sequences');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pembukuan double-entry: bagan akun, jurnal, pengeluaran, dan PPh Final bulanan.
 * Bagan akun standar ikut dibuat di sini agar tersedia di production tanpa seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20); // asset | liability | equity | revenue | expense
            $table->string('system_key', 40)->nullable()->unique(); // akun yang dipakai jurnal otomatis
            $table->boolean('is_cash')->default(false); // kas / bank / e-wallet
            $table->boolean('taxable_turnover')->default(false); // dihitung sebagai omzet PPh Final
            $table->boolean('is_active')->default(true);
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->index(['type', 'code']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->date('date');
            $table->string('description', 255);
            $table->nullableMorphs('source'); // invoice, payment, expense, tax_period
            $table->string('source_key', 40)->nullable(); // issue | payment | expense | accrual | settlement
            $table->foreignId('reverses_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('date');
            $table->index(['source_type', 'source_id', 'source_key']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('memo', 255)->nullable();
            $table->foreignId('client_project_id')->nullable()->constrained()->nullOnDelete();

            $table->index('account_id');
            $table->index('client_project_id');
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->date('date');
            $table->foreignId('account_id')->constrained()->restrictOnDelete(); // akun beban
            $table->foreignId('paid_from_account_id')->constrained('accounts')->restrictOnDelete(); // kas/bank
            $table->unsignedBigInteger('amount');
            $table->string('vendor', 150)->nullable();
            $table->string('description', 255);
            $table->foreignId('client_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('date');
        });

        Schema::create('tax_periods', function (Blueprint $table) {
            $table->id();
            $table->string('tax', 20)->default('pph_final');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedBigInteger('turnover')->default(0);
            $table->unsignedBigInteger('taxable_turnover')->default(0);
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('withheld_amount')->default(0); // dipotong klien (Suket PP 55)
            $table->timestamp('accrued_at')->nullable();
            $table->date('paid_at')->nullable();
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('reference', 60)->nullable(); // NTPN / kode billing
            $table->timestamps();

            $table->unique(['tax', 'year', 'month']);
        });

        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->foreignId('ledger_account_id')->nullable()->after('id')->constrained('accounts')->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            // pph23 = PPh 23 (kredit pajak) | pph_final = PPh Final dipotong klien (Suket PP 55)
            $table->string('withholding_type', 20)->default('pph23')->after('withholding_amount');
        });

        $now = now();
        $accounts = [
            // [kode, nama, tipe, system_key, kas?, omzet?]
            ['1-1000', 'Kas', 'asset', 'cash', true, false],
            ['1-1100', 'Bank', 'asset', 'bank', true, false],
            ['1-1200', 'E-wallet', 'asset', 'ewallet', true, false],
            ['1-1300', 'Piutang Usaha', 'asset', 'receivable', false, false],
            ['1-1400', 'PPh 23 Dibayar Dimuka', 'asset', 'pph23_prepaid', false, false],
            ['1-1500', 'Biaya Dibayar Dimuka', 'asset', null, false, false],
            ['1-2000', 'Peralatan', 'asset', null, false, false],
            ['2-1000', 'Utang Usaha', 'liability', 'payable', false, false],
            ['2-1100', 'Utang PPN Keluaran', 'liability', 'ppn_out', false, false],
            ['2-1200', 'Utang PPh Final', 'liability', 'pph_final_payable', false, false],
            ['2-1300', 'Utang Bagi Hasil', 'liability', 'profit_share_payable', false, false],
            ['3-1000', 'Modal Pemilik', 'equity', 'owner_capital', false, false],
            ['3-2000', 'Prive / Penarikan Pemilik', 'equity', 'owner_drawing', false, false],
            ['3-3000', 'Laba Ditahan', 'equity', 'retained_earnings', false, false],
            ['4-1000', 'Pendapatan Jasa', 'revenue', 'revenue', false, true],
            ['4-2000', 'Pendapatan Lain-lain', 'revenue', null, false, true],
            ['4-9000', 'Pendapatan Bunga Bank', 'revenue', 'interest_income', false, false],
            ['5-1000', 'Beban Gaji & Honor', 'expense', null, false, false],
            ['5-1100', 'Beban Freelancer / Outsourcing', 'expense', null, false, false],
            ['5-2000', 'Beban Software & Langganan', 'expense', null, false, false],
            ['5-2100', 'Beban Hosting & Domain', 'expense', null, false, false],
            ['5-3000', 'Beban Iklan & Marketing', 'expense', null, false, false],
            ['5-4000', 'Beban Sewa & Utilitas', 'expense', null, false, false],
            ['5-5000', 'Beban Transportasi', 'expense', null, false, false],
            ['5-6000', 'Beban Perlengkapan Kantor', 'expense', null, false, false],
            ['5-7000', 'Beban Administrasi Bank', 'expense', 'bank_fee', false, false],
            ['5-8000', 'Beban PPh Final', 'expense', 'pph_final_expense', false, false],
            ['5-9000', 'Beban Lain-lain', 'expense', null, false, false],
        ];

        DB::table('accounts')->insert(array_map(fn ($a) => [
            'code' => $a[0], 'name' => $a[1], 'type' => $a[2], 'system_key' => $a[3],
            'is_cash' => $a[4], 'taxable_turnover' => $a[5], 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ], $accounts));
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('withholding_type'));
        Schema::table('payment_accounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('ledger_account_id'));
        Schema::dropIfExists('tax_periods');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};

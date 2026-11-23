<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Bagi hasil: skema (siapa dapat berapa %), pembagian per project / per bulan, dan pencairan per founder. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profit_share_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('basis', 20)->default('any'); // project | monthly | any
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('profit_share_scheme_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profit_share_scheme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = porsi ditahan di perusahaan
            $table->string('label', 120)->nullable();
            $table->decimal('percent', 5, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::create('profit_distributions', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('profit_share_scheme_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scheme_name', 120);
            $table->string('basis', 20); // project | monthly
            $table->foreignId('client_project_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedTinyInteger('month')->nullable();
            $table->json('calculation'); // rincian perhitungan saat dibuat (snapshot)
            $table->bigInteger('suggested_amount')->default(0);
            $table->unsignedBigInteger('amount'); // yang dibagikan (bisa disesuaikan)
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft'); // draft | approved | paid | cancelled
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['basis', 'status']);
            $table->index(['year', 'month']);
        });

        Schema::create('profit_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profit_distribution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label', 120);
            $table->decimal('percent', 5, 2);
            $table->unsignedBigInteger('amount');
            $table->boolean('retained')->default(false); // porsi perusahaan, tidak dicairkan
            $table->date('paid_at')->nullable();
            $table->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('reference', 120)->nullable();
            $table->timestamps();
        });

        DB::table('accounts')->insertOrIgnore([
            'code' => '3-4000', 'name' => 'Pembagian Laba (Bagi Hasil)', 'type' => 'equity', 'system_key' => 'profit_distribution',
            'is_cash' => false, 'taxable_turnover' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('accounts')->where('system_key', 'profit_distribution')->delete();
        Schema::dropIfExists('profit_shares');
        Schema::dropIfExists('profit_distributions');
        Schema::dropIfExists('profit_share_scheme_members');
        Schema::dropIfExists('profit_share_schemes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invoice berulang (maintenance) & ulasan klien setelah project selesai. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->json('items');
            $table->unsignedBigInteger('discount')->default(0);
            $table->boolean('ppn')->default(false);
            $table->unsignedTinyInteger('every_months')->default(1); // 1 bulanan, 3 triwulan, 6 semester, 12 tahunan
            $table->date('next_issue_date');
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('due_days')->default(14);
            $table->boolean('auto_send')->default(true); // terbitkan & kirim otomatis, atau buat draf untuk dicek tim
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamp('last_issued_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'next_issue_date']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('recurring_invoice_id')->nullable()->after('quote_id')->constrained()->nullOnDelete();
            $table->string('period_label', 60)->nullable()->after('recurring_invoice_id');
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('requested'); // requested | submitted | published | hidden
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('body')->nullable();
            $table->string('display_name', 150)->nullable();
            $table->string('display_role', 100)->nullable();
            $table->string('display_company', 150)->nullable();
            $table->boolean('allow_publish')->default(false);
            $table->string('locale', 5)->default('id');
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('testimonial_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique('client_project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_invoice_id');
            $table->dropColumn('period_label');
        });
        Schema::dropIfExists('recurring_invoices');
    }
};

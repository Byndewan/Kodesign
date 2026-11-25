<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Riwayat email (Mode Developer): antre → terkirim / gagal, dengan kirim ulang. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_logs', function (Blueprint $table) {
            $table->id();
            $table->string('mailable', 150);
            $table->string('type', 60)->nullable(); // jenis email klien (invoice, update, …)
            $table->string('subject', 300)->nullable();
            $table->string('recipients', 1000);
            $table->string('status', 20)->index(); // queued | sent | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            // Email yang bisa dikirim ulang (tanpa link rahasia seperti reset password / aktivasi).
            $table->longText('payload')->nullable();
            $table->foreignId('resent_from_id')->nullable()->constrained('mail_logs')->nullOnDelete();
            $table->foreignId('resent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_logs');
    }
};

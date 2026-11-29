<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Riwayat backup ke Google Drive: setiap percobaan, hasil, ukuran, dan hasil cek isi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 150)->nullable();
            $table->string('status', 20)->index(); // requested | running | success | failed
            $table->string('trigger', 20); // schedule | manual
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('checksum', 64)->nullable(); // sha256 file ZIP
            $table->json('manifest')->nullable(); // tabel & jumlah baris, jumlah file, metode dump
            $table->string('drive_file_id', 120)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->string('verify_status', 20)->nullable(); // ok | failed
            $table->text('verify_error')->nullable();
            $table->timestamp('pruned_at')->nullable(); // dihapus dari Drive oleh aturan simpanan
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }
};

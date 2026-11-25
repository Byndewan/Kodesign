<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pencatatan error untuk Mode Developer: setiap error teknis mendapat kode referensi
 * (mis. ERR-2611-7KQ3P) yang dilihat pengguna, sementara detailnya tersimpan di sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Dicek dulu: di MySQL perubahan struktur tidak ikut dibatalkan bila langkah berikutnya gagal.
        if (! Schema::hasColumn('users', 'is_developer')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_developer')->default(false)->after('is_active');
            });
        }

        // Satu baris per jenis error (kelas + lokasi kode yang sama).
        Schema::create('error_groups', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('area', 20)->index(); // portal | app | public | queue | console
            $table->string('exception', 255);
            $table->text('message');
            $table->string('file', 500)->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->unsignedInteger('occurrences')->default(0);
            // useCurrent: MySQL/MariaDB mode ketat menolak TIMESTAMP wajib tanpa nilai default.
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent()->index();
            $table->string('status', 20)->default('new')->index(); // new | investigating | resolved | ignored
            $table->text('note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // Satu baris per kejadian; "code" inilah yang dilihat & dikirim pengguna.
        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('error_group_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20)->unique();
            $table->string('area', 20);
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('route', 150)->nullable();
            $table->nullableMorphs('actor');
            $table->string('actor_name', 150)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->json('input')->nullable();
            $table->json('context')->nullable();
            $table->longText('trace')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_reports');
        Schema::dropIfExists('error_groups');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_developer'));
    }
};

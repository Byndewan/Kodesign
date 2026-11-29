<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit log keamanan: siapa mengubah apa (nilai sebelum → sesudah), dari IP mana, kapan.
 * Tidak bisa diubah/dihapus dari aplikasi; setiap baris terkunci "rantai hash" ke baris sebelumnya
 * sehingga perubahan langsung di database ketahuan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 20); // user | client | system
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name', 150)->nullable();
            $table->string('area', 30)->index(); // billing | accounting | profit | tax | team | security | data | settings | integration | backup
            $table->string('action', 80)->index(); // mis. payment_account.updated, auth.failed
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 200)->nullable();
            $table->longText('changes')->nullable(); // JSON {field: {old, new}} — teks biasa agar persis sama saat rantai hash dicek ulang
            $table->longText('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at', 6)->index();
            $table->char('prev_hash', 64);
            $table->char('hash', 64);

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};

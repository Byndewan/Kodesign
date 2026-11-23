<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            // Token rahasia pengunjung: hash untuk pencarian, versi terenkripsi untuk link di email.
            $table->string('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->uuid('visitor_id')->index();
            $table->string('name', 100);
            $table->string('email', 255)->index();
            $table->string('locale', 5)->default('id');
            $table->string('status', 10)->default('open')->index();
            $table->string('page_url', 2048)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->unsignedBigInteger('visitor_last_read_id')->default(0);
            $table->unsignedBigInteger('admin_last_read_id')->default(0);
            $table->unsignedBigInteger('last_visitor_message_id')->default(0);
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('visitor_notified_at')->nullable();
            $table->timestamp('admin_notified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $table->string('sender', 10); // visitor | admin
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name', 200)->nullable();
            $table->string('attachment_mime', 100)->nullable();
            $table->unsignedInteger('attachment_size')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
    }
};

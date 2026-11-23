<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('founder')->after('email');
            $table->string('phone', 30)->nullable()->after('role');
            $table->boolean('is_active')->default(true)->after('phone');
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('company', 150)->nullable();
            $table->string('email')->unique();
            $table->string('phone', 30)->nullable();
            $table->string('locale', 5)->default('id');
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('client_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('client_projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('service', 100)->nullable();
            $table->string('status', 20)->default('planning')->index();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('progress_mode', 10)->default('auto');
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('contract_value')->default(0);
            $table->string('trello_url', 500)->nullable();
            $table->string('spreadsheet_id', 120)->nullable();
            $table->string('spreadsheet_url', 500)->nullable();
            $table->timestamp('sheet_synced_at')->nullable();
            $table->text('sheet_sync_error')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('portfolio_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email')->nullable()->index();
            $table->string('phone', 30)->nullable();
            $table->string('company', 150)->nullable();
            $table->string('source', 20)->default('manual');
            $table->string('stage', 20)->default('new')->index();
            $table->string('service', 100)->nullable();
            $table->unsignedBigInteger('estimated_value')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('chat_conversation_id')->nullable()->constrained('chat_conversations')->nullOnDelete();
            $table->foreignId('contact_message_id')->nullable()->constrained('contact_messages')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('lost_reason', 300)->nullable();
            $table->date('next_follow_up_at')->nullable();
            $table->timestamp('won_at')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('project_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_project_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('weight')->default(1);
            $table->string('status', 20)->default('pending');
            $table->date('due_date')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained('project_milestones')->nullOnDelete();
            $table->string('title', 200);
            $table->string('status', 20)->default('todo');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->boolean('visible_to_client')->default(true);
            $table->timestamp('done_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('project_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('type', 20)->default('revision');
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open')->index();
            $table->nullableMorphs('author');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['client_project_id', 'number']);
        });

        Schema::create('project_request_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_request_id')->constrained()->cascadeOnDelete();
            $table->nullableMorphs('author');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('project_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->nullableMorphs('uploader');
            $table->string('name', 200);
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->string('category', 20)->default('document');
            $table->boolean('visible_to_client')->default(true);
            $table->timestamps();
        });

        Schema::create('project_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->boolean('visible_to_client')->default(true);
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->nullableMorphs('subject');
            $table->nullableMorphs('causer');
            $table->string('event', 60);
            $table->string('description', 500);
            $table->json('properties')->nullable();
            $table->boolean('visible_to_client')->default(false);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
        Schema::dropIfExists('project_updates');
        Schema::dropIfExists('project_files');
        Schema::dropIfExists('project_request_comments');
        Schema::dropIfExists('project_requests');
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('client_projects');
        Schema::dropIfExists('client_password_reset_tokens');
        Schema::dropIfExists('clients');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'phone', 'is_active']);
        });
    }
};

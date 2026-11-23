<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->json('title');
            $table->string('slug', 120)->unique();
            $table->json('summary')->nullable();
            $table->json('description')->nullable();
            $table->string('status', 20)->index();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('client', 150)->nullable();
            $table->json('category')->nullable();
            $table->json('tech_stack')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->date('started_at')->nullable();
            $table->date('finished_at')->nullable();
            $table->string('live_url', 2048)->nullable();
            $table->string('repo_url', 2048)->nullable();
            $table->string('cover')->nullable();
            $table->json('gallery')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_published')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->json('role')->nullable();
            $table->string('company', 150)->nullable();
            $table->json('quote');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('avatar')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_visible')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('founders', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->json('role')->nullable();
            $table->json('bio')->nullable();
            $table->json('quote')->nullable();
            $table->string('photo')->nullable();
            $table->json('socials')->nullable();
            $table->boolean('is_visible')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('founders');
        Schema::dropIfExists('testimonials');
        Schema::dropIfExists('projects');
    }
};

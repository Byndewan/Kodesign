<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tempat sampah: klien, project, dan lead yang dihapus bisa dipulihkan selama 30 hari. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['clients', 'client_projects', 'leads'] as $table) {
            if (! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->softDeletes()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['clients', 'client_projects', 'leads'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropSoftDeletes();
            });
        }
    }
};

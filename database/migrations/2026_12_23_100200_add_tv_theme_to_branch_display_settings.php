<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** TV themes (owner, 23 Dec 2026): a branch's waiting-room TV theme; "auto" follows the festival calendar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branch_display_settings', function (Blueprint $table): void {
            $table->string('tv_theme', 16)->default('auto');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE branch_display_settings ADD CONSTRAINT branch_display_settings_tv_theme_check CHECK (tv_theme IN ('auto', 'normal', 'raya', 'cny', 'deepavali', 'christmas', 'merdeka'))");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE branch_display_settings DROP CONSTRAINT IF EXISTS branch_display_settings_tv_theme_check');
        }

        Schema::table('branch_display_settings', function (Blueprint $table): void {
            $table->dropColumn('tv_theme');
        });
    }
};

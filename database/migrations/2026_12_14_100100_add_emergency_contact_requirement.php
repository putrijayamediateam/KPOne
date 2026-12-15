<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EC-1 (owner, 14 Dec 2026): a clinic setting decides whether Create patient requires the emergency contact.
 * Defaults to true, the behaviour since 4 Dec, so nothing changes until someone turns it off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_settings', function (Blueprint $table): void {
            $table->boolean('require_emergency_contact')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('registration_settings', fn (Blueprint $table) => $table->dropColumn('require_emergency_contact'));
    }
};

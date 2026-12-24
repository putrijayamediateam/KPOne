<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rebuild page 3 (owner, 22 Dec 2026, "buat semua"): the prototype's "Visit notes" box on the visit pop-up, a short
// front-desk note per visit (not clinical). Not added to any ai_read view.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->string('visit_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->dropColumn('visit_note');
        });
    }
};

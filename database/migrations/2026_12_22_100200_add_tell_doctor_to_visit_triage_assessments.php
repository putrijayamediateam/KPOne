<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Clinic operation build (owner, 22 Dec 2026): triage's "Tell the doctor now" box, as in the prototype. A ticked save
// puts the waiting patient on the doctors' alert even when the zone is not red.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_triage_assessments', function (Blueprint $table): void {
            $table->boolean('tell_doctor')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('visit_triage_assessments', function (Blueprint $table): void {
            $table->dropColumn('tell_doctor');
        });
    }
};

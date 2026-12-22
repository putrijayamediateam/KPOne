<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rebuild page 5 (owner, 22 Dec 2026): the CA's typed "what to fix" or reject reason, as in the prototype. Encrypted
// by the model and cleared with the payload when the intake is purged.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_patient_intakes', function (Blueprint $table): void {
            $table->text('review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('public_patient_intakes', function (Blueprint $table): void {
            $table->dropColumn('review_note');
        });
    }
};

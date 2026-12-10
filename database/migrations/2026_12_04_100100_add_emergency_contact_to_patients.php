<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Page review (owner, 4 Dec 2026): a patient's emergency contact, name, relation and phone. Required when staff create
 * a patient on the Create patient screen; older records stay empty until edited. The masked ai_read.patients view lists
 * its columns, so these never reach it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->string('emergency_contact_name', 255)->nullable();
            $table->string('emergency_contact_relationship', 32)->nullable();
            $table->string('emergency_contact_phone', 32)->nullable();
        });
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_emergency_contact_relationship_check CHECK (emergency_contact_relationship IS NULL OR emergency_contact_relationship IN ('spouse','parent','child','sibling','other_family_member','friend','other'))");
        // All three or none, so a half-filled contact can never be stored.
        DB::statement('ALTER TABLE patients ADD CONSTRAINT patients_emergency_contact_complete_check CHECK ((emergency_contact_name IS NULL) = (emergency_contact_relationship IS NULL) AND (emergency_contact_name IS NULL) = (emergency_contact_phone IS NULL))');
    }

    public function down(): void
    {
        // Rollback never deletes patient contact data.
    }
};

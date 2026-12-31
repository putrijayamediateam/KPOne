<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SUG-3 (owner, 31 Dec 2026): what a doctor types in "Others" on a medicine order joins the shared list at once, like a
 * Visit reason, so it covers Dosage and Route too and carries its own source. The clinic's own phrases keep the
 * second-doctor approval; none of those checks change.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->checks("'frequency', 'instruction', 'precaution', 'duration', 'dosage', 'route'", "'clinic', 'licensed_feed', 'doctor'");
    }

    public function down(): void
    {
        // Refuses by itself while a doctor's wording is stored: those rows break the older checks.
        $this->checks("'frequency', 'instruction', 'precaution', 'duration'", "'clinic', 'licensed_feed'");
    }

    private function checks(string $kinds, string $sources): void
    {
        DB::statement("ALTER TABLE prescribing_phrases DROP CONSTRAINT prescribing_phrases_kind_check, ADD CONSTRAINT prescribing_phrases_kind_check CHECK (kind IN ({$kinds}))");
        DB::statement("ALTER TABLE prescribing_phrases DROP CONSTRAINT prescribing_phrases_source_check, ADD CONSTRAINT prescribing_phrases_source_check CHECK (source IN ({$sources}))");
    }
};

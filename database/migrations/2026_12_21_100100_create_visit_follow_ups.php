<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clinic operation (owner, 21 Dec 2026, "buatkan idea follow up sekali"): the doctor asks a patient to come back in 3 days,
 * a week or a month; the front desk sees the patient on Follow-ups due that day and records Contacted or Didn't come.
 * One follow-up per visit. "Came" is not stored: it is a later visit of the same patient.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('visit_id')->unique()->constrained('visits')->restrictOnDelete();
            $table->unsignedSmallInteger('days');
            $table->date('due_on');
            $table->string('status', 16)->default('open');
            $table->foreignId('set_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('status_changed_at')->nullable();
            $table->foreignId('status_changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->index(['branch_id', 'due_on']);
            $table->index(['patient_id']);
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE visit_follow_ups ADD CONSTRAINT visit_follow_ups_status_check CHECK (status IN ('open', 'contacted', 'no_show'))");
            DB::statement('ALTER TABLE visit_follow_ups ADD CONSTRAINT visit_follow_ups_days_check CHECK (days IN (3, 7, 30))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_follow_ups');
    }
};

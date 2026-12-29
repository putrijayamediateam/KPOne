<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Training records (owner, 28 Dec 2026, HR prototype idea 18): a course, who joins it, who attended and their
 * certificate, which is an ordinary document of the staff file. Rows are never deleted: a course is cancelled and a
 * person is removed. Nobody records their own attendance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_trainings', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->unsignedBigInteger('organisation_id');
            $t->string('title', 160);
            $t->string('type', 8);
            $t->string('provider', 120);
            $t->date('held_on');
            $t->decimal('hours', 5, 2);
            $t->unsignedBigInteger('cost_sen')->default(0);
            $t->boolean('hrd_claimable')->default(false);
            $t->unsignedBigInteger('created_by_user_id');
            $t->unsignedBigInteger('cancelled_by_user_id')->nullable();
            $t->timestampTz('cancelled_at')->nullable();
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestampsTz();
            $t->foreign('organisation_id', 'hr_trainings_org_fk')->references('id')->on('organisations')->restrictOnDelete();
            foreach (['created_by_user_id', 'cancelled_by_user_id'] as $column) {
                $t->foreign([$column, 'organisation_id'], "hr_trainings_{$column}_fk")->references(['id', 'organisation_id'])->on('users')->restrictOnDelete();
            }
            $t->unique(['id', 'organisation_id'], 'hr_trainings_scope_unique');
            $t->index(['organisation_id', 'held_on'], 'hr_trainings_date');
        });
        DB::statement(<<<'SQL'
ALTER TABLE hr_trainings ADD CONSTRAINT hr_trainings_shape CHECK (
 type IN ('in_house', 'external', 'online') AND char_length(btrim(title)) >= 2 AND char_length(btrim(provider)) >= 2
 AND hours > 0 AND hours <= 200 AND (cancelled_by_user_id IS NULL) = (cancelled_at IS NULL)
)
SQL);
        Schema::create('hr_training_participants', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->unsignedBigInteger('organisation_id');
            $t->unsignedBigInteger('training_id');
            $t->unsignedBigInteger('worker_id');
            $t->string('status', 10)->default('registered');
            $t->unsignedBigInteger('document_id')->nullable();
            $t->unsignedBigInteger('marked_by_user_id')->nullable();
            $t->timestampTz('marked_at')->nullable();
            $t->timestampsTz();
            $t->foreign(['training_id', 'organisation_id'], 'hr_training_participants_training_fk')->references(['id', 'organisation_id'])->on('hr_trainings')->restrictOnDelete();
            $t->foreign(['worker_id', 'organisation_id'], 'hr_training_participants_worker_fk')->references(['id', 'organisation_id'])->on('hr_workers')->restrictOnDelete();
            $t->foreign(['document_id', 'organisation_id'], 'hr_training_participants_document_fk')->references(['id', 'organisation_id'])->on('hr_documents')->restrictOnDelete();
            $t->foreign(['marked_by_user_id', 'organisation_id'], 'hr_training_participants_marker_fk')->references(['id', 'organisation_id'])->on('users')->restrictOnDelete();
            $t->unique(['training_id', 'worker_id'], 'hr_training_participants_once');
            $t->index('worker_id', 'hr_training_participants_worker');
        });
        DB::statement(<<<'SQL'
ALTER TABLE hr_training_participants ADD CONSTRAINT hr_training_participants_shape CHECK (
 status IN ('registered', 'attended', 'absent', 'removed') AND (marked_by_user_id IS NULL) = (marked_at IS NULL)
 AND (status NOT IN ('attended', 'absent') OR marked_by_user_id IS NOT NULL) AND (document_id IS NULL OR status = 'attended')
)
SQL);
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_hr_training_participant() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP = 'UPDATE' AND (NEW.training_id <> OLD.training_id OR NEW.worker_id <> OLD.worker_id OR NEW.public_id <> OLD.public_id) THEN
  RAISE EXCEPTION 'A training record keeps its person and course' USING ERRCODE = 'P0001';
 END IF;
 IF NEW.marked_by_user_id IS NOT NULL AND EXISTS (SELECT 1 FROM hr_workers WHERE id = NEW.worker_id AND user_id = NEW.marked_by_user_id) THEN
  RAISE EXCEPTION 'Nobody records their own attendance' USING ERRCODE = '23514';
 END IF;
 IF NEW.document_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM hr_documents WHERE id = NEW.document_id AND worker_id = NEW.worker_id) THEN
  RAISE EXCEPTION 'A certificate belongs to the same person' USING ERRCODE = '23514';
 END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER hr_training_participants_guard BEFORE INSERT OR UPDATE ON hr_training_participants FOR EACH ROW EXECUTE FUNCTION guard_hr_training_participant();
CREATE TRIGGER hr_training_participants_no_delete BEFORE DELETE ON hr_training_participants FOR EACH ROW EXECUTE FUNCTION guard_hr_records_append_only();
CREATE TRIGGER hr_trainings_no_delete BEFORE DELETE ON hr_trainings FOR EACH ROW EXECUTE FUNCTION guard_hr_records_append_only();
SQL);
    }

    public function down(): void
    {
        // Staff records are retained, following the evidence convention.
    }
};

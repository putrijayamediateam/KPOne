<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing page 5 (owner, 24 Dec 2026, card A): a Panel share proposed when the CA confirms the bill after dispensing is
 * approved by the system at once; this marks those rows so the activity log and claim review can tell them apart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coverage_allocations', function (Blueprint $table): void {
            $table->boolean('approved_automatically')->default(false);
        });
        if (DB::getDriverName() === 'pgsql') {
            // The mark is set only together with the approval itself, like approved_by_user_id and approved_at.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION kpone_responsibility_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE allowed text[];
BEGIN
    allowed := ARRAY['status','current_invoice_guard','lock_version','updated_at'];
    IF OLD.status='superseded' OR (NEW.status<>OLD.status AND NOT (OLD.status='proposed' AND NEW.status IN ('approved','superseded') OR OLD.status='approved' AND NEW.status='superseded')) THEN
        RAISE EXCEPTION 'Responsibility cannot be reactivated' USING ERRCODE='23514';
    END IF;
    IF OLD.status='proposed' AND NEW.status='approved' THEN allowed := allowed || ARRAY['approved_by_user_id','approved_at','approved_automatically']; END IF;
    IF TG_TABLE_NAME='patient_receivables' AND OLD.status='approved' AND NEW.status='approved' THEN
        allowed := allowed || ARRAY['remaining_sen','last_payment_id','settled_at'];
        IF (to_jsonb(NEW)->>'remaining_sen')::bigint>(to_jsonb(OLD)->>'remaining_sen')::bigint THEN
            RAISE EXCEPTION 'Approved deferment cannot expand' USING ERRCODE='23514';
        END IF;
    END IF;
    IF (to_jsonb(NEW)-allowed) IS DISTINCT FROM (to_jsonb(OLD)-allowed) THEN RAISE EXCEPTION 'Responsibility facts are immutable' USING ERRCODE='23514'; END IF;
    RETURN NEW;
END $$;
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION kpone_responsibility_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE allowed text[];
BEGIN
    allowed := ARRAY['status','current_invoice_guard','lock_version','updated_at'];
    IF OLD.status='superseded' OR (NEW.status<>OLD.status AND NOT (OLD.status='proposed' AND NEW.status IN ('approved','superseded') OR OLD.status='approved' AND NEW.status='superseded')) THEN
        RAISE EXCEPTION 'Responsibility cannot be reactivated' USING ERRCODE='23514';
    END IF;
    IF OLD.status='proposed' AND NEW.status='approved' THEN allowed := allowed || ARRAY['approved_by_user_id','approved_at']; END IF;
    IF TG_TABLE_NAME='patient_receivables' AND OLD.status='approved' AND NEW.status='approved' THEN
        allowed := allowed || ARRAY['remaining_sen','last_payment_id','settled_at'];
        IF (to_jsonb(NEW)->>'remaining_sen')::bigint>(to_jsonb(OLD)->>'remaining_sen')::bigint THEN
            RAISE EXCEPTION 'Approved deferment cannot expand' USING ERRCODE='23514';
        END IF;
    END IF;
    IF (to_jsonb(NEW)-allowed) IS DISTINCT FROM (to_jsonb(OLD)-allowed) THEN RAISE EXCEPTION 'Responsibility facts are immutable' USING ERRCODE='23514'; END IF;
    RETURN NEW;
END $$;
SQL);
        }
        Schema::table('coverage_allocations', function (Blueprint $table): void {
            $table->dropColumn('approved_automatically');
        });
    }
};

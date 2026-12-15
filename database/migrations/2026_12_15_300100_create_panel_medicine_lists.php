<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PNL-MED-1 (owner, 15 Dec 2026; docs/teams/panel/PANEL-MEDICINE-RULES-DESIGN.md): each Panel's monthly medicine list.
 * A Panel Officer starts a draft, uploads one CSV per sheet, and sends it for approval; a Finance Officer or the Director
 * who did not prepare it approves it from an effective date, or rejects it. A list is never deleted; its sheets and rules
 * change only while it is a draft, so an approved list is a fixed record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_medicine_lists', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $t->foreignId('panel_id')->constrained()->restrictOnDelete();
            $t->date('list_month');
            $t->string('status', 16)->default('draft');
            $t->date('effective_from')->nullable();
            $t->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('submitted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->text('decision_note')->nullable();
            $t->uuid('idempotency_key');
            $t->char('payload_hash', 64);
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestamps();
            $t->unique(['organisation_id', 'created_by_user_id', 'idempotency_key'], 'panel_medicine_lists_idempotency_unique');
            $t->index(['panel_id', 'status', 'effective_from'], 'panel_medicine_lists_panel_index');
        });

        Schema::create('panel_medicine_list_sheets', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('panel_medicine_list_id')->constrained()->restrictOnDelete();
            $t->string('sheet', 40);
            $t->string('file_name', 200);
            $t->char('checksum', 64);
            $t->unsignedInteger('row_count');
            $t->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('uploaded_at');
            $t->unique(['panel_medicine_list_id', 'sheet'], 'panel_medicine_list_sheets_unique');
        });

        Schema::create('panel_medicine_rules', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('panel_medicine_list_id')->constrained()->restrictOnDelete();
            $t->string('sheet', 40);
            $t->string('row_key', 400);
            $t->unsignedInteger('line');
            $t->string('panel_code', 80)->nullable();
            $t->string('name', 300);
            $t->text('generic_name')->nullable();
            $t->string('strength', 120)->nullable();
            $t->string('unit', 80)->nullable();
            $t->string('diagnosis', 300)->nullable();
            $t->string('diagnosis_code', 40)->nullable();
            $t->unsignedBigInteger('price_limit_sen')->nullable();
            $t->decimal('max_quantity', 12, 3)->nullable();
            $t->decimal('qty_ordinary_chronic', 12, 3)->nullable();
            $t->decimal('qty_ordinary_non_chronic', 12, 3)->nullable();
            $t->decimal('qty_vip_chronic', 12, 3)->nullable();
            $t->decimal('qty_vip_non_chronic', 12, 3)->nullable();
            $t->unsignedBigInteger('claim_limit_sen')->nullable();
            $t->boolean('is_supplement')->default(false);
            $t->jsonb('details')->default('{}');
            $t->unique(['panel_medicine_list_id', 'sheet', 'row_key'], 'panel_medicine_rules_unique');
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE panel_medicine_lists ADD CONSTRAINT panel_medicine_lists_shape CHECK (
 lock_version >= 1
 AND list_month = date_trunc('month', list_month)::date
 AND status IN ('draft', 'waiting', 'approved', 'rejected', 'discarded')
 AND ((submitted_by_user_id IS NULL) = (submitted_at IS NULL))
 AND ((decided_by_user_id IS NULL) = (decided_at IS NULL))
 AND (status NOT IN ('draft', 'discarded') OR (decided_at IS NULL AND effective_from IS NULL))
 AND (status <> 'draft' OR submitted_at IS NULL)
 AND (status <> 'waiting' OR (submitted_at IS NOT NULL AND decided_at IS NULL AND effective_from IS NULL))
 AND (status <> 'approved' OR (submitted_at IS NOT NULL AND decided_at IS NOT NULL AND effective_from IS NOT NULL))
 AND (status <> 'rejected' OR (submitted_at IS NOT NULL AND decided_at IS NOT NULL AND effective_from IS NULL AND decision_note IS NOT NULL))
 AND (status NOT IN ('approved', 'rejected') OR (decided_by_user_id <> created_by_user_id AND decided_by_user_id <> submitted_by_user_id))
);
-- One open (draft or waiting) list per Panel, and one approved list per Panel and effective date.
CREATE UNIQUE INDEX panel_medicine_lists_one_open ON panel_medicine_lists (panel_id) WHERE status IN ('draft', 'waiting');
CREATE UNIQUE INDEX panel_medicine_lists_one_effective ON panel_medicine_lists (panel_id, effective_from) WHERE status = 'approved';

ALTER TABLE panel_medicine_list_sheets ADD CONSTRAINT panel_medicine_list_sheets_shape CHECK (row_count BETWEEN 1 AND 10000);
ALTER TABLE panel_medicine_rules ADD CONSTRAINT panel_medicine_rules_shape CHECK (
 COALESCE(max_quantity, 0) >= 0 AND COALESCE(qty_ordinary_chronic, 0) >= 0 AND COALESCE(qty_ordinary_non_chronic, 0) >= 0
 AND COALESCE(qty_vip_chronic, 0) >= 0 AND COALESCE(qty_vip_non_chronic, 0) >= 0
 AND jsonb_typeof(details) = 'object' AND btrim(name) <> '' AND btrim(row_key) <> ''
);

CREATE OR REPLACE FUNCTION kpone_panel_medicine_list_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP IN ('DELETE', 'TRUNCATE') THEN RAISE EXCEPTION 'Panel medicine lists are kept' USING ERRCODE='23514'; END IF;
 IF TG_OP = 'INSERT' THEN
  IF NEW.status <> 'draft' OR NEW.lock_version <> 1
   OR NOT EXISTS (SELECT 1 FROM panels p WHERE p.id = NEW.panel_id AND p.organisation_id = NEW.organisation_id)
   OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = NEW.created_by_user_id AND u.organisation_id = NEW.organisation_id) THEN
   RAISE EXCEPTION 'A Panel medicine list starts as a draft' USING ERRCODE='23514';
  END IF;
  RETURN NEW;
 END IF;
 IF OLD.status IN ('approved', 'rejected', 'discarded') THEN
  RAISE EXCEPTION 'A decided Panel medicine list is not changed' USING ERRCODE='23514';
 END IF;
 IF NEW.lock_version <> OLD.lock_version + 1
  OR (NEW.id, NEW.public_id, NEW.organisation_id, NEW.panel_id, NEW.list_month, NEW.created_by_user_id, NEW.idempotency_key, NEW.payload_hash, NEW.created_at)
   IS DISTINCT FROM (OLD.id, OLD.public_id, OLD.organisation_id, OLD.panel_id, OLD.list_month, OLD.created_by_user_id, OLD.idempotency_key, OLD.payload_hash, OLD.created_at)
  OR NOT ((OLD.status = 'draft' AND NEW.status IN ('draft', 'waiting', 'discarded'))
       OR (OLD.status = 'waiting' AND NEW.status IN ('draft', 'approved', 'rejected'))) THEN
  RAISE EXCEPTION 'This Panel medicine list change is not allowed' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END; $$;
CREATE TRIGGER panel_medicine_lists_guard BEFORE INSERT OR UPDATE OR DELETE ON panel_medicine_lists FOR EACH ROW EXECUTE FUNCTION kpone_panel_medicine_list_guard();
CREATE TRIGGER panel_medicine_lists_no_truncate BEFORE TRUNCATE ON panel_medicine_lists FOR EACH STATEMENT EXECUTE FUNCTION kpone_panel_medicine_list_guard();

-- Sheets and rules change only while their list is a draft.
CREATE OR REPLACE FUNCTION kpone_panel_medicine_draft_only() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE list_id bigint;
BEGIN
 IF TG_OP = 'TRUNCATE' THEN RAISE EXCEPTION 'Panel medicine rules are kept' USING ERRCODE='23514'; END IF;
 IF TG_OP = 'DELETE' THEN
  list_id := OLD.panel_medicine_list_id;
 ELSE
  list_id := NEW.panel_medicine_list_id;
 END IF;
 IF TG_OP = 'UPDATE' THEN
  IF NEW.panel_medicine_list_id <> OLD.panel_medicine_list_id THEN
   RAISE EXCEPTION 'Panel medicine rules stay on their list' USING ERRCODE='23514';
  END IF;
 END IF;
 IF NOT EXISTS (SELECT 1 FROM panel_medicine_lists l WHERE l.id = list_id AND l.status = 'draft') THEN
  RAISE EXCEPTION 'Only a draft Panel medicine list is changed' USING ERRCODE='23514';
 END IF;
 IF TG_OP = 'DELETE' THEN
  RETURN OLD;
 END IF;
 RETURN NEW;
END; $$;
CREATE TRIGGER panel_medicine_list_sheets_draft_only BEFORE INSERT OR UPDATE OR DELETE ON panel_medicine_list_sheets FOR EACH ROW EXECUTE FUNCTION kpone_panel_medicine_draft_only();
CREATE TRIGGER panel_medicine_list_sheets_no_truncate BEFORE TRUNCATE ON panel_medicine_list_sheets FOR EACH STATEMENT EXECUTE FUNCTION kpone_panel_medicine_draft_only();
CREATE TRIGGER panel_medicine_rules_draft_only BEFORE INSERT OR UPDATE OR DELETE ON panel_medicine_rules FOR EACH ROW EXECUTE FUNCTION kpone_panel_medicine_draft_only();
CREATE TRIGGER panel_medicine_rules_no_truncate BEFORE TRUNCATE ON panel_medicine_rules FOR EACH STATEMENT EXECUTE FUNCTION kpone_panel_medicine_draft_only();
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS panel_medicine_rules_no_truncate ON panel_medicine_rules;
DROP TRIGGER IF EXISTS panel_medicine_rules_draft_only ON panel_medicine_rules;
DROP TRIGGER IF EXISTS panel_medicine_list_sheets_no_truncate ON panel_medicine_list_sheets;
DROP TRIGGER IF EXISTS panel_medicine_list_sheets_draft_only ON panel_medicine_list_sheets;
DROP TRIGGER IF EXISTS panel_medicine_lists_no_truncate ON panel_medicine_lists;
DROP TRIGGER IF EXISTS panel_medicine_lists_guard ON panel_medicine_lists;
DROP FUNCTION IF EXISTS kpone_panel_medicine_draft_only();
DROP FUNCTION IF EXISTS kpone_panel_medicine_list_guard();
SQL);
        }
        Schema::dropIfExists('panel_medicine_rules');
        Schema::dropIfExists('panel_medicine_list_sheets');
        Schema::dropIfExists('panel_medicine_lists');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PNL-MED-2 (owner, 15 Dec 2026; docs/teams/panel/PANEL-MEDICINE-RULES-DESIGN.md): each Panel line matched once to one of
 * our catalogue medicines, or marked as not a medicine, and remembered for later months. The key is the Panel's own code,
 * or the line's name and strength when the sheet has no code. A match can be changed (audited, lock_version) but never
 * deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_medicine_matches', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('organisation_id');
            $t->unsignedBigInteger('panel_id');
            $t->string('match_key', 400);
            $t->string('panel_name', 300);
            $t->string('kind', 16);
            $t->unsignedBigInteger('medicine_catalogue_item_id')->nullable();
            $t->unsignedBigInteger('matched_by_user_id');
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestamps();
            $t->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
            $t->foreign(['panel_id', 'organisation_id'], 'panel_medicine_matches_panel_fk')->references(['id', 'organisation_id'])->on('panels')->restrictOnDelete();
            $t->foreign(['medicine_catalogue_item_id', 'organisation_id'], 'panel_medicine_matches_medicine_fk')->references(['id', 'organisation_id'])->on('medicine_catalogue_items')->restrictOnDelete();
            $t->foreign(['matched_by_user_id', 'organisation_id'], 'panel_medicine_matches_user_fk')->references(['id', 'organisation_id'])->on('users')->restrictOnDelete();
            $t->unique(['panel_id', 'match_key'], 'panel_medicine_matches_unique');
            $t->index(['organisation_id', 'medicine_catalogue_item_id'], 'panel_medicine_matches_medicine_index');
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE panel_medicine_matches ADD CONSTRAINT panel_medicine_matches_shape CHECK (
 lock_version >= 1 AND char_length(btrim(match_key)) > 0 AND char_length(btrim(panel_name)) > 0
 AND kind IN ('medicine', 'not_medicine') AND ((kind = 'medicine') = (medicine_catalogue_item_id IS NOT NULL))
);
CREATE OR REPLACE FUNCTION kpone_panel_medicine_match_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP IN ('DELETE', 'TRUNCATE') THEN
  RAISE EXCEPTION 'Panel medicine matches are kept' USING ERRCODE='23514';
 END IF;
 IF TG_OP = 'INSERT' THEN
  IF NEW.lock_version <> 1 THEN
   RAISE EXCEPTION 'A new Panel medicine match starts at version 1' USING ERRCODE='23514';
  END IF;
  RETURN NEW;
 END IF;
 IF NEW.organisation_id <> OLD.organisation_id OR NEW.panel_id <> OLD.panel_id OR NEW.match_key <> OLD.match_key THEN
  RAISE EXCEPTION 'A Panel medicine match keeps its Panel and line' USING ERRCODE='23514';
 END IF;
 IF NEW.lock_version <> OLD.lock_version + 1 THEN
  RAISE EXCEPTION 'A Panel medicine match changes one version at a time' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END;
$$;
CREATE TRIGGER panel_medicine_matches_guard BEFORE INSERT OR UPDATE OR DELETE ON panel_medicine_matches FOR EACH ROW EXECUTE FUNCTION kpone_panel_medicine_match_guard();
CREATE TRIGGER panel_medicine_matches_no_truncate BEFORE TRUNCATE ON panel_medicine_matches FOR EACH STATEMENT EXECUTE FUNCTION kpone_panel_medicine_match_guard();
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS panel_medicine_matches_no_truncate ON panel_medicine_matches;
DROP TRIGGER IF EXISTS panel_medicine_matches_guard ON panel_medicine_matches;
DROP FUNCTION IF EXISTS kpone_panel_medicine_match_guard();
SQL);
        }
        Schema::dropIfExists('panel_medicine_matches');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Iris (docs/agents/AI-CHATBOX-DESIGN.md section 0.5): threads from the app-wide Iris panel use the surface `iris`, and an answer
 * that refused a question for lack of access is marked `refused` with the topic it would have needed (no text), so the history can
 * be filtered. Additive. The append-only guard is rewritten so the two new columns are as immutable as the rest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_chat_messages', function (Blueprint $table): void {
            $table->boolean('refused')->default(false);
            $table->string('refused_topic', 80)->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE ai_chat_threads DROP CONSTRAINT IF EXISTS ai_chat_threads_surface_check;
ALTER TABLE ai_chat_threads ADD CONSTRAINT ai_chat_threads_surface_check CHECK (surface IN ('director_overview', 'iris'));
CREATE INDEX IF NOT EXISTS ai_chat_messages_refused_idx ON ai_chat_messages (thread_id) WHERE refused;
CREATE OR REPLACE FUNCTION kpone_ai_chat_message_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'AI chat messages are append-only.' USING ERRCODE = 'P0001';
    END IF;
    IF OLD.purged_at IS NOT NULL OR NEW.purged_at IS NULL OR NEW.body IS NOT NULL OR NEW.figures IS NOT NULL
        OR (NEW.id, NEW.thread_id, NEW.organisation_id, NEW.user_id, NEW.role, NEW.tools, NEW.tokens_in, NEW.tokens_out, NEW.cost_sen, NEW.created_at, NEW.request_key, NEW.refused, NEW.refused_topic)
           IS DISTINCT FROM (OLD.id, OLD.thread_id, OLD.organisation_id, OLD.user_id, OLD.role, OLD.tools, OLD.tokens_in, OLD.tokens_out, OLD.cost_sen, OLD.created_at, OLD.request_key, OLD.refused, OLD.refused_topic) THEN
        RAISE EXCEPTION 'AI chat messages are append-only; only the retention purge may empty the text once.' USING ERRCODE = 'P0001';
    END IF;
    RETURN NEW;
END $$;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('AI chat history is evidence and is not rolled back.');
    }
};

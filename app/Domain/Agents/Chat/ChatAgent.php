<?php

namespace App\Domain\Agents\Chat;

use App\Domain\Agents\Connector\ConnectorTools;
use App\Domain\Agents\Models\AiAgent;
use App\Domain\Agents\Models\AiAgentTool;
use App\Domain\Organisation\Models\Department;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The registered "Iris" agent (docs/agents/AI-CHATBOX-DESIGN.md sections 0 and 5): every message, and every fixed question it asks,
 * is a short run of this agent, so the /agents activity log shows it and the Director can disable it there to refuse every message
 * at once. Its allowlist is exactly the connector's read-only data sources; the gateway still checks the asker's own permission and
 * branch on every read. Created on first use, labelled "(AI agent)".
 */
final class ChatAgent
{
    public const CODE = 'ai_chatbox';

    public static function ensure(int $organisationId): AiAgent
    {
        $agent = AiAgent::query()->where('organisation_id', $organisationId)->where('code', self::CODE)->first();
        if (! $agent) {
            try {
                $agent = DB::transaction(fn (): AiAgent => AiAgent::query()->create([
                    'organisation_id' => $organisationId,
                    'code' => self::CODE,
                    'display_name' => 'Iris',
                    'job_title' => 'Iris, the staff question helper (AI agent)',
                    'department_id' => Department::query()->where('organisation_id', $organisationId)->where('code', 'TECHNOLOGY')->value('id'),
                    'kind' => 'runtime',
                    'is_enabled' => true,
                    'lock_version' => 0,
                ]));
            } catch (UniqueConstraintViolationException) {
                $agent = AiAgent::query()->where('organisation_id', $organisationId)->where('code', self::CODE)->firstOrFail();
            }
        }
        $have = AiAgentTool::query()->where('ai_agent_id', $agent->id)->pluck('tool_code')->all();
        foreach (array_diff(ConnectorTools::codes(), $have) as $code) {
            try {
                AiAgentTool::query()->firstOrCreate(['ai_agent_id' => $agent->id, 'tool_code' => $code]);
            } catch (UniqueConstraintViolationException) {
                // Created by a concurrent first call.
            }
        }

        return $agent;
    }
}

<?php

namespace App\Domain\Agents\Chat;

use App\Domain\Agents\AgentPermissions;
use App\Models\User;

/**
 * CHAT-IRIS-2 (docs/agents/AI-CHATBOX-DESIGN.md section 0.8): the example questions a space shows in its "Ask Iris" block,
 * in place of the removed Quick questions panel. A chip only opens Iris with the text typed; it never sends anything. Each
 * example is shown only when Iris is on for the person and they may ask the Iris question behind it, so a chip never leads
 * to a refusal. The spaces with no matching Iris question (HR, Management and Me) show none. Space code reaches it only through
 * AgentChatController::spaceExamples, so no Space file names the chat classes (NoAiServiceGuardTest).
 */
final class SpaceExamples
{
    /** Shown at most per space. */
    public const MAX = 3;

    /** @var array<string, list<array{0: string, 1: string}>> space => [Iris question name, example text] */
    public const EXAMPLES = [
        'pharmacy' => [
            ['stock_alerts', 'Which medicines are low, expiring soon or expired?'],
            ['queue_now', 'How many patients are waiting now?'],
        ],
        'front_desk' => [
            ['queue_now', 'How many patients are waiting, and how many are not ready to call?'],
            ['clinic_day_summary', 'What is the average wait today?'],
            ['visits_by_state', 'How many of today’s visits are not finished yet?'],
        ],
        'billing' => [
            ['money_day_summary', 'What were today’s receipts, cash and non-cash?'],
            ['money_day_summary', 'How much was left to pay later today?'],
            ['sales_summary', 'What were this week’s sales against last week?'],
        ],
        'consultation' => [
            ['queue_now', 'How many patients are waiting for consultation now?'],
            ['queue_now', 'How many waiting patients are not ready to call?'],
            ['clinic_day_summary', 'What is the average consultation time today?'],
        ],
        'panel' => [
            ['panel_claims_outstanding', 'Which Panels have the most unclaimed invoices?'],
            ['panel_claims_outstanding', 'How much is overdue for claiming, per Panel?'],
            ['panel_claims_made', 'How many Panel claims were made today?'],
        ],
        'stock' => [
            ['stock_balances_and_counts', 'Which items are below their reorder level?'],
            ['stock_alerts', 'Which batches are expired but still on hand?'],
            ['stock_balances_and_counts', 'Which stock counts are due?'],
        ],
    ];

    public function __construct(private ChatTools $tools) {}

    /** @return list<string> */
    public function for(User $user, string $space): array
    {
        $examples = self::EXAMPLES[$space] ?? [];
        if ($examples === [] || ! ChatSwitch::enabled() || ! $user->can(AgentPermissions::CHAT_USE_OWN)) {
            return [];
        }
        $askable = $this->tools->askable($user);
        $out = [];
        foreach ($examples as [$tool, $text]) {
            if (in_array($tool, $askable, true)) {
                $out[] = $text;
            }
        }

        return array_slice($out, 0, self::MAX);
    }
}

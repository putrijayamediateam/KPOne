<?php

namespace App\Http\Controllers;

use App\Domain\Agents\AgentPermissions;
use App\Domain\Agents\Chat\AiChatMessage;
use App\Domain\Agents\Chat\AiChatThread;
use App\Domain\Agents\Chat\ChatRefused;
use App\Domain\Agents\Chat\ChatService;
use App\Domain\Agents\Chat\ChatSpend;
use App\Domain\Agents\Chat\ChatTools;
use App\Domain\Agents\Chat\SpaceExamples;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Identity\Models\StaffBranchAssignment;
use App\Domain\Identity\Models\StaffProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Iris (docs/agents/AI-CHATBOX-DESIGN.md sections 0.5 and 0.8): JSON endpoints used by the Iris panel. Each person sees their own
 * history. Other people's history: full text organisation-wide (ai_chat.history.view.organisation), full text for staff of the
 * viewer's own branches (ai_chat.history.view.branch), or metadata only, never text (ai_chat.history.metadata.organisation). Every
 * list and every open of someone else's conversation is audited.
 */
class AgentChatController extends Controller
{
    /**
     * Example questions, each shown only when the person may ask the question behind it. CHAT-IRIS-2: the wording follows the
     * removed Ask KPJaya preset questions.
     */
    public const EXAMPLES = [
        'queue_now' => 'How many patients are waiting now?',
        'clinic_day_summary' => 'How many patients were seen today, per branch?',
        'sales_summary' => 'What were this week’s sales against last week?',
        'money_day_summary' => 'What were yesterday’s receipts, cash and non-cash?',
        'panel_claims_outstanding' => 'Which Panel invoices are overdue for claiming?',
        'stock_alerts' => 'Which items are low in stock, expiring soon or expired?',
        'query_database' => 'Sales in February 2026 excluding Panel',
    ];

    public function state(Request $request, ChatTools $tools): JsonResponse
    {
        $user = $request->user();
        $names = array_column($tools->definitions($user), 'name');
        $examples = [];
        foreach (self::EXAMPLES as $tool => $text) {
            if (in_array($tool, $names, true)) {
                $examples[] = $text;
            }
        }

        return response()->json([
            'canViewOthers' => self::historyMode($user) !== null,
            'historyMode' => self::historyMode($user),
            'limitReached' => ChatSpend::reached($user->organisation_id),
            'resetsOn' => ChatSpend::resetsOn(),
            'maxChars' => (int) config('ai_chat.max_prompt_chars'),
            'examples' => array_slice($examples, 0, 3),
            'threads' => $this->threads($user, $user->id),
        ]);
    }

    public function ask(Request $request, ChatService $chat): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:5000'], 'thread_id' => ['sometimes', 'nullable', 'integer'], 'key' => ['sometimes', 'nullable', 'string', 'max:64']]);

        try {
            return response()->json($chat->ask($request->user(), $data['thread_id'] ?? null, $data['text'], $data['key'] ?? null));
        } catch (ChatRefused $refused) {
            return response()->json(['code' => $refused->reason, 'message' => $refused->getMessage(), 'resetsOn' => ChatSpend::resetsOn()], $refused->status);
        }
    }

    public function thread(Request $request, int $thread): JsonResponse
    {
        $found = AiChatThread::query()->where('organisation_id', $request->user()->organisation_id)->where('user_id', $request->user()->id)->findOrFail($thread);

        return response()->json($this->conversation($found, false));
    }

    public function archive(Request $request, int $thread): JsonResponse
    {
        $found = AiChatThread::query()->where('organisation_id', $request->user()->organisation_id)->where('user_id', $request->user()->id)->findOrFail($thread);
        $found->forceFill(['is_archived' => true])->save();

        return response()->json(['ok' => true]);
    }

    /** Other people's conversations: the list shows names, dates and the refused mark, never text. `?refused=1` keeps only refused ones. */
    public function others(Request $request): JsonResponse
    {
        $user = $request->user();
        $mode = self::historyMode($user);
        abort_if($mode === null, 403);
        $refusedOnly = $request->boolean('refused');
        $query = AiChatThread::query()->where('organisation_id', $user->organisation_id)->where('user_id', '!=', $user->id);
        if ($mode === 'branch') {
            $query->whereIn('user_id', $this->branchColleagues($user));
        }
        if ($refusedOnly) {
            $query->whereIn('id', AiChatMessage::query()->select('thread_id')->where('refused', true));
        }
        $threads = $query->orderByDesc('last_used_at')->limit(100)->get();
        $refused = AiChatMessage::query()->whereIn('thread_id', $threads->pluck('id'))->where('refused', true)->distinct()->pluck('thread_id')->all();
        $showNames = $user->can('staff.view.organisation') || $user->can('staff.view.branch');
        $names = User::query()->whereIn('id', $threads->pluck('user_id')->unique())->pluck('name', 'id');
        app(AuditRecorder::class)->record('ai_chat.history_list_opened', null, ['threads' => $threads->count(), 'mode' => $mode, 'refused_only' => $refusedOnly], $user, null, $user->organisation_id);

        return response()->json(['mode' => $mode, 'threads' => $threads->map(fn (AiChatThread $thread): array => [
            'id' => $thread->id,
            'person' => $showNames ? (string) ($names[$thread->user_id] ?? 'Staff member') : 'Staff member',
            'date' => $thread->last_used_at->toIso8601String(),
            'archived' => $thread->is_archived,
            'refused' => in_array($thread->id, $refused, true),
        ])->values()->all()]);
    }

    public function otherThread(Request $request, int $thread): JsonResponse
    {
        $user = $request->user();
        $mode = self::historyMode($user);
        abort_if($mode === null, 403);
        $found = AiChatThread::query()->where('organisation_id', $user->organisation_id)->where('user_id', '!=', $user->id)->findOrFail($thread);
        abort_if($mode === 'branch' && ! in_array($found->user_id, $this->branchColleagues($user), true), 404);
        // Every open is recorded first: if the audit row cannot be written, nothing is shown.
        abort_if(app(AuditRecorder::class)->record('ai_chat.history_opened', null, ['thread_id' => $found->id, 'owner_user_id' => $found->user_id, 'mode' => $mode], $user, null, $user->organisation_id) === null, 503, 'Unable to record this view. Try again later.');

        return response()->json($this->conversation($found, $mode === 'metadata'));
    }

    /**
     * CHAT-IRIS-2: a department Space's "Ask Iris" example chips for this person (empty while Iris is off). The one door from Space
     * code to the chat classes, so the Spaces stay outside the Iris allowlist.
     *
     * @return list<string>
     */
    public static function spaceExamples(User $user, string $space): array
    {
        return app(SpaceExamples::class)->for($user, $space);
    }

    /** 'organisation' (full text), 'branch' (full text, own branches' staff), 'metadata' (never text) or null. */
    public static function historyMode(User $user): ?string
    {
        return match (true) {
            $user->can(AgentPermissions::CHAT_HISTORY) => 'organisation',
            $user->can(AgentPermissions::CHAT_HISTORY_BRANCH) => 'branch',
            $user->can(AgentPermissions::CHAT_HISTORY_METADATA) => 'metadata',
            default => null,
        };
    }

    /** @return list<int> users with an assignment effective today at a branch where the viewer also works today */
    private function branchColleagues(User $user): array
    {
        $profile = StaffProfile::query()->where('user_id', $user->id)->first();
        if (! $profile) {
            return [];
        }
        $branches = StaffBranchAssignment::query()->effectiveAt(now('Asia/Kuala_Lumpur')->toDateString())->where('staff_profile_id', $profile->id)->pluck('branch_id');
        $profiles = StaffBranchAssignment::query()->effectiveAt(now('Asia/Kuala_Lumpur')->toDateString())->whereIn('branch_id', $branches)->pluck('staff_profile_id');

        return array_values(array_map('intval', StaffProfile::query()->whereIn('id', $profiles)->pluck('user_id')->unique()->all()));
    }

    /** @return list<array{id: int, title: string, date: string}> */
    private function threads(User $user, int $ownerId): array
    {
        $threads = AiChatThread::query()->where('organisation_id', $user->organisation_id)->where('user_id', $ownerId)->where('is_archived', false)
            ->orderByDesc('last_used_at')->limit(50)->get();

        return array_values($threads->map(fn (AiChatThread $thread): array => ['id' => $thread->id, 'title' => $thread->title, 'date' => $thread->last_used_at->toIso8601String()])->all());
    }

    /** @return array<string, mixed> */
    private function conversation(AiChatThread $thread, bool $metadataOnly): array
    {
        return [
            'thread' => ['id' => $thread->id, 'title' => $metadataOnly ? null : $thread->title, 'date' => $thread->created_at->toIso8601String()],
            'metadataOnly' => $metadataOnly,
            'messages' => AiChatMessage::query()->where('thread_id', $thread->id)->orderBy('id')->get()->map(function (AiChatMessage $message) use ($metadataOnly): array {
                $shown = ChatService::present($message);
                if ($metadataOnly) {
                    $shown['text'] = null;
                    $shown['figures'] = [];
                    $shown['report'] = null;
                    $shown['tools'] = $message->tools ?? [];
                    $shown['refusedTopic'] = $message->refused_topic;
                }

                return $shown;
            })->values()->all(),
        ];
    }
}

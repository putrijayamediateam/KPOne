<?php

namespace App\Domain\Agents\Chat\Providers;

use App\Domain\Agents\Chat\ChatModel;
use App\Domain\Agents\Chat\ChatProviderFailed;
use App\Domain\Agents\Chat\ChatReply;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Iris's local model (owner, 2026-12-03): Ollama's chat API on clinic-owned hardware, reached over a private link at the endpoint in
 * config/ai_chat.php. Laravel's HTTP client only, no SDK package. Converts the provider-neutral turns used by ChatService (text,
 * tool_use and tool_result blocks) to Ollama messages and back. Nothing here logs the prompt or the answer. No key is needed; the
 * endpoint is never exposed to the internet.
 */
final class OllamaChatModel implements ChatModel
{
    public function complete(string $system, array $turns, array $tools): ChatReply
    {
        try {
            $response = Http::acceptJson()->asJson()
                ->connectTimeout((int) config('ai_chat.connect_timeout_seconds', 3))
                ->timeout((int) config('ai_chat.timeout_seconds', 45))
                ->post((string) config('ai_chat.endpoint'), array_filter([
                    'model' => (string) config('ai_chat.model'),
                    'think' => (string) config('ai_chat.think', '') === '' ? null : (string) config('ai_chat.think'),
                    'messages' => [['role' => 'system', 'content' => $system], ...self::messages($turns)],
                    'tools' => array_map(fn (array $tool): array => [
                        'type' => 'function',
                        'function' => ['name' => $tool['name'], 'description' => $tool['description'], 'parameters' => $tool['input_schema']],
                    ], $tools),
                    'stream' => false,
                    'keep_alive' => '30m',
                    'options' => ['temperature' => 0, 'num_ctx' => 16384, 'num_predict' => 4096],
                ], fn (mixed $value): bool => $value !== null));
        } catch (ConnectionException $failure) {
            // Refused, unresolved or a connect timeout means the computer running the model is off or away; a read timeout
            // means it is on but the answer took too long.
            $unreachable = (bool) preg_match('/cURL error (6|7)\b|Failed to connect|Could not resolve|Connection timed out|Connection refused/i', $failure->getMessage());

            throw new ChatProviderFailed($unreachable ? 'The AI model is not reachable.' : 'The AI model did not answer in time.', $unreachable);
        }
        if (! $response->successful()) {
            throw new ChatProviderFailed('The AI model refused the request (status '.$response->status().').');
        }

        $message = $response->json('message');
        if (! is_array($message)) {
            throw new ChatProviderFailed('The AI model answer could not be read.');
        }
        $text = is_string($message['content'] ?? null) ? $message['content'] : '';
        $content = $text === '' ? [] : [['type' => 'text', 'text' => $text]];
        $calls = [];
        foreach (is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [] as $index => $call) {
            $function = is_array($call) && is_array($call['function'] ?? null) ? $call['function'] : null;
            if (! $function || ! is_string($function['name'] ?? null)) {
                continue;
            }
            $arguments = $function['arguments'] ?? [];
            if (is_string($arguments)) {
                $arguments = json_decode($arguments, true);
            }
            $input = is_array($arguments) ? $arguments : [];
            $id = 'call_'.($index + 1).'_'.substr(md5($function['name'].json_encode($input)), 0, 8);
            $calls[] = ['id' => $id, 'name' => $function['name'], 'input' => $input];
            $content[] = ['type' => 'tool_use', 'id' => $id, 'name' => $function['name'], 'input' => (object) $input];
        }

        return new ChatReply($text, $content, $calls, max(0, (int) $response->json('prompt_eval_count', 0)), max(0, (int) $response->json('eval_count', 0)));
    }

    /**
     * @param  list<array<string, mixed>>  $turns
     * @return list<array<string, mixed>>
     */
    private static function messages(array $turns): array
    {
        $names = [];
        $messages = [];
        foreach ($turns as $turn) {
            $role = (string) ($turn['role'] ?? 'user');
            $content = $turn['content'] ?? '';
            if (is_string($content)) {
                $messages[] = ['role' => $role === 'assistant' ? 'assistant' : 'user', 'content' => $content];

                continue;
            }
            $text = '';
            $calls = [];
            foreach (is_array($content) ? $content : [] as $block) {
                $type = is_array($block) ? ($block['type'] ?? null) : null;
                if ($type === 'text') {
                    $text .= (string) $block['text'];
                } elseif ($type === 'tool_use') {
                    $names[(string) $block['id']] = (string) $block['name'];
                    $calls[] = ['function' => ['name' => (string) $block['name'], 'arguments' => (object) (array) $block['input']]];
                } elseif ($type === 'tool_result') {
                    $messages[] = ['role' => 'tool', 'tool_name' => $names[(string) $block['tool_use_id']] ?? 'tool', 'content' => (string) $block['content']];
                }
            }
            if ($role === 'assistant') {
                $messages[] = array_filter(['role' => 'assistant', 'content' => $text, 'tool_calls' => $calls === [] ? null : $calls], fn (mixed $value): bool => $value !== null);
            } elseif ($text !== '') {
                $messages[] = ['role' => 'user', 'content' => $text];
            }
        }

        return $messages;
    }
}

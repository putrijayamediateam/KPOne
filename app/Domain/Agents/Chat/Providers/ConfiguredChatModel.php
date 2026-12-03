<?php

namespace App\Domain\Agents\Chat\Providers;

use App\Domain\Agents\Chat\ChatModel;

/** Picks the one model adapter named by config('ai_chat.provider'), so no file outside this folder names a provider. */
final class ConfiguredChatModel
{
    public static function make(): ChatModel
    {
        return match (config('ai_chat.provider')) {
            'anthropic' => new HttpChatModel,
            default => new OllamaChatModel,
        };
    }
}

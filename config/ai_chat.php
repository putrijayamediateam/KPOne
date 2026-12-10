<?php

/*
 | Iris, the AI chatbox (docs/agents/AI-CHATBOX-DESIGN.md sections 0 and 5). This file and app/Domain/Agents/Chat/Providers are the
 | only places allowed to name the model provider (NoAiServiceGuardTest).
 |
 | provider "ollama" (owner, 2026-12-03): a free model run locally on clinic-owned hardware with Ollama, reached over a private link
 | (Tailscale) at AI_CHAT_ENDPOINT. Nothing is paid per message, so the prices default to 0 and the monthly cap is never reached.
 | provider "anthropic": the paid API kept as the owner's later option F; its key is read from the server's environment secrets
 | (AI_CHAT_API_KEY) and is never written in code, a committed file or chat.
 */
$provider = env('AI_CHAT_PROVIDER', 'ollama');
$local = $provider === 'ollama';

return [
    'provider' => $provider,
    'api_key' => env('AI_CHAT_API_KEY'),
    'endpoint' => env('AI_CHAT_ENDPOINT', $local ? 'http://127.0.0.1:11434/api/chat' : 'https://api.anthropic.com/v1/messages'),
    'api_version' => '2023-06-01',
    'model' => env('AI_CHAT_MODEL', $local ? 'gpt-oss:20b' : 'claude-haiku-5-5'),
    'max_output_tokens' => 1024,
    // How hard a reasoning model thinks before answering (gpt-oss: low, medium or high). Low keeps an answer to seconds on the
    // MacBook; empty sends no setting.
    'think' => env('AI_CHAT_THINK', $local ? 'low' : ''),
    // A local model behind a laptop: fail fast when it is off, and give one answer time to think.
    'connect_timeout_seconds' => (int) env('AI_CHAT_CONNECT_TIMEOUT', 3),
    'timeout_seconds' => (int) env('AI_CHAT_TIMEOUT', $local ? 45 : 25),
    // The consultation helper (docs/agents/AI-CONSULTATION-DESIGN.md section 4) gives up sooner: the doctor is waiting.
    'consultation_timeout_seconds' => 20,
    // One message may run several model rounds; the whole message stops after this many seconds. Kept under the web
    // server's 60-second gateway timeout.
    'deadline_seconds' => (int) env('AI_CHAT_DEADLINE', 55),

    // The monthly cap in sen. Spend is estimated from the reported token use and the prices below (0 for a local model).
    'monthly_cap_sen' => (int) env('AI_CHAT_MONTHLY_CAP_SEN', 5000),
    'price_in_per_million_usd' => (float) env('AI_CHAT_PRICE_IN_USD', $local ? 0.0 : 1.0),
    'price_out_per_million_usd' => (float) env('AI_CHAT_PRICE_OUT_USD', $local ? 0.0 : 5.0),
    'usd_to_myr' => (float) env('AI_CHAT_USD_TO_MYR', 4.8),

    // Owner, 2026-12-03: 30 messages a day and 10 a minute per person.
    'messages_per_minute' => 10,
    'messages_per_day' => 30,
    'max_prompt_chars' => 1000,
    'max_tool_calls' => 6,
    'max_total_tool_calls' => 8,
    // Amount reserved against the monthly cap before each model call, in sen (settled to the real cost afterwards).
    'reserve_sen' => $local ? 0 : 100,
    'max_answer_chars' => 4000,
    'history_days' => 90,
    'history_context_messages' => 8,
    // Free SQL over the masked ai_read views (Director and Finance Officer): rows handed to the model per query.
    'sql_rows_to_model' => 50,
];

<?php
require_once __DIR__ . '/../ai_core.php';

if (!function_exists('aichat_settings_handle')) {
    function aichat_settings_handle(PDO $pdo, int $userId, array $post): array {
        ai_ensure_schema($pdo);

        $aiCfg = saasAiConfig();
        if (is_array($aiCfg) && !empty($aiCfg['managed'])) {
            return ['flash' => 'AI settings are managed by KWELIE and cannot be changed here.'];
        }

        $provider = (string)($post['provider'] ?? 'ollama');
        if (!in_array($provider, ['ollama', 'mock', 'anthropic', 'openai', 'tabbyapi'], true)) $provider = 'ollama';
        $endpoint = trim((string)($post['endpoint'] ?? ''));
        $model = trim((string)($post['model'] ?? ''));
        $apiKey = trim((string)($post['api_key'] ?? ''));
        $timeout = max(5, min(180, (int)($post['timeout'] ?? 30)));
        $maxTurns = max(1, min(30, (int)($post['max_turns'] ?? 8)));
        $rateLimit = max(0, min(200, (int)($post['rate_limit_per_min'] ?? 20)));
        $maxConcurrentTurns = max(0, min(10, (int)($post['max_concurrent_turns'] ?? 1)));
        $tokenBudget = max(1000, min(200000, (int)($post['token_budget'] ?? 24000)));
        $compactionThreshold = max(50, min(95, (int)($post['compaction_threshold'] ?? 75)));
        $numCtx = max(4096, min(262144, (int)($post['num_ctx'] ?? 32768)));
        $maxOutputTokens = max(0, min(131072, (int)($post['max_output_tokens'] ?? 0)));
        $writesEnabled = (($post['ai_writes_enabled'] ?? '0') === '1') ? '1' : '0';
        $planGate = (($post['plan_completion_gate'] ?? '0') === '1') ? '1' : '0';
        $planBatch = (($post['ai_plan_batch_confirm'] ?? '0') === '1') ? '1' : '0';
        $refusalsEnabled = (($post['ai_refusals_enabled'] ?? '0') === '1') ? '1' : '0';
        $showTokenUsage = (($post['show_token_usage'] ?? '0') === '1') ? '1' : '0';
        $showToolSteps = (($post['show_tool_steps'] ?? '0') === '1') ? '1' : '0';
        $visionEnabled = (($post['ai_vision_enabled'] ?? '0') === '1') ? '1' : '0';
        $fileInputEnabled = (($post['ai_file_input_enabled'] ?? '1') === '1') ? '1' : '0';
        $noThinking = (($post['ai_no_thinking'] ?? '0') === '1') ? '1' : '0';
        $wsProvider = (string)($post['ai_web_search_provider'] ?? 'off');
        if (!in_array($wsProvider, ['off', 'duckduckgo', 'searxng', 'brave'], true)) $wsProvider = 'off';
        $wsEndpoint = trim((string)($post['ai_web_search_endpoint'] ?? ''));
        $wsApiKey = trim((string)($post['ai_web_search_api_key'] ?? ''));
        $systemPrompt = trim((string)($post['system_prompt'] ?? ''));

        ai_set_setting($pdo, 'provider', $provider);
        ai_set_setting($pdo, 'endpoint', $endpoint);
        ai_set_setting($pdo, 'model', $model);
        ai_set_setting($pdo, 'api_key', $apiKey);
        ai_set_setting($pdo, 'timeout', (string)$timeout);
        ai_set_setting($pdo, 'num_ctx', (string)$numCtx);
        ai_set_setting($pdo, 'max_turns', (string)$maxTurns);
        ai_set_setting($pdo, 'rate_limit_per_min', (string)$rateLimit);
        ai_set_setting($pdo, 'max_concurrent_turns', (string)$maxConcurrentTurns);
        ai_set_setting($pdo, 'token_budget', (string)$tokenBudget);
        ai_set_setting($pdo, 'compaction_threshold', (string)$compactionThreshold);
        ai_set_setting($pdo, 'max_output_tokens', (string)$maxOutputTokens);
        ai_set_setting($pdo, 'ai_writes_enabled', $writesEnabled);
        ai_set_setting($pdo, 'ai_vision_enabled', $visionEnabled);
        ai_set_setting($pdo, 'ai_file_input_enabled', $fileInputEnabled);
        ai_set_setting($pdo, 'ai_no_thinking', $noThinking);
        ai_set_setting($pdo, 'plan_completion_gate', $planGate);
        ai_set_setting($pdo, 'ai_plan_batch_confirm', $planBatch);
        ai_set_setting($pdo, 'ai_refusals_enabled', $refusalsEnabled);
        ai_set_setting($pdo, 'show_token_usage', $showTokenUsage);
        ai_set_setting($pdo, 'show_tool_steps', $showToolSteps);
        ai_set_setting($pdo, 'ai_web_search_provider', $wsProvider);
        ai_set_setting($pdo, 'ai_web_search_endpoint', $wsEndpoint);
        ai_set_setting($pdo, 'ai_web_search_api_key', $wsApiKey);
        ai_set_setting($pdo, 'system_prompt', $systemPrompt);

        return ['flash' => 'AI Chat settings saved.'];
    }
}
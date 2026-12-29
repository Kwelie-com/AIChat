<?php

require_once __DIR__ . '/../ai_core.php';

class MockResponse {
    public static function toolCall(string $toolName, array $arguments, string $callId = 'call_1', ?string $content = null, ?string $thinking = '(mock reasoning)'): AIClientResponse {
        return new AIClientResponseImpl(
            $content,
            [['id' => $callId, 'name' => $toolName, 'arguments' => $arguments]],
            'tool_use',
            ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
            null,
            $thinking
        );
    }

    public static function text(string $text, ?string $thinking = '(mock reasoning)'): AIClientResponse {
        return new AIClientResponseImpl(
            $text, [], 'stop',
            ['prompt_tokens' => 10, 'completion_tokens' => 20, 'total_tokens' => 30], null, $thinking
        );
    }

    public static function error(string $message): AIClientResponse {
        return new AIClientResponseImpl(null, [], 'error', [], $message);
    }
}

class MockAIClient implements AIClient {
    private static $script = [];
    public static $lastMessages = [];
    public static $lastTools = [];
    public static $lastOptions = [];
    public static $callCount = 0;

    public static function pushScript(array $responses): void {
        foreach ($responses as $r) self::$script[] = $r;
    }
    public static function clearScript(): void {
        self::$script = []; self::$lastMessages = []; self::$lastTools = []; self::$lastOptions = []; self::$callCount = 0;
    }

    public function chat(array $messages, array $tools, array $options = []): AIClientResponse {
        self::$lastMessages = $messages;
        self::$lastTools = $tools;
        self::$lastOptions = $options;
        self::$callCount++;
        if (empty(self::$script)) {
            return MockResponse::text('(mock queue exhausted)');
        }
        return array_shift(self::$script);
    }

    public function chatStreamEmit(array $messages, array $tools, array $options, callable $onChunk): AIClientResponse {
        $resp = $this->chat($messages, $tools, $options);
        $thinking = $resp->getThinking();
        if ($thinking !== null && $thinking !== '') {
            $onChunk(['type' => 'thinking', 'text' => $thinking]);
        }
        $calls = $resp->getToolCalls();
        if (!empty($calls)) {
            $onChunk(['type' => 'tool_call', 'tool_calls' => $calls]);
        } else {
            $content = (string)($resp->getContent() ?? '');
            if ($content !== '') {
                $onChunk(['type' => 'token', 'text' => $content]);
            }
        }
        return $resp;
    }

    public static function hadTool(string $name): bool {
        foreach (self::$lastTools as $t) {
            if (($t['name'] ?? null) === $name) return true;
        }
        return false;
    }
}
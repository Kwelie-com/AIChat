<?php

if (!function_exists('ai_resolve_api_key')) {
    function ai_resolve_api_key(string $key): string {
        if ($key === '') return '';
        if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
            $env = getenv($key);
            if (is_string($env) && $env !== '') return $env;
        }
        return $key;
    }
}

class OpenAIClient implements AIClient {
 private $endpoint;
 private $model;
 private $apiKey;
    private $timeout;
    private $numCtx;
   private $noThinking;
    private $maxTokens;
   private $sendStreamOptions;

    public function __construct(string $endpoint, string $model, string $apiKey = '', int $timeout = 60, int $numCtx = 32768, bool $noThinking = false, int $maxTokens = 0, bool $sendStreamOptions = true) {
        $this->endpoint = $endpoint !== '' ? $endpoint : 'https://api.moonshot.cn/v1';
        $this->model = $model;
        $this->apiKey = $apiKey;
        $this->timeout = max(10, (int)$timeout);
        $this->numCtx = max(2048, (int)$numCtx);
        $this->noThinking = $noThinking;
        $this->maxTokens = max(0, (int)$maxTokens);
        $this->sendStreamOptions = $sendStreamOptions;
    }


    public function chat(array $messages, array $tools, array $options = []): AIClientResponse {
        $body = [
            'model' => $this->model,
            'messages' => $this->mapMessages($messages),
            'stream' => false,
        ];
        if ($this->sendStreamOptions) {
            $body['stream_options'] = ['include_usage' => true];
        }
        $mappedTools = $this->mapTools($tools);
        if (!empty($mappedTools)) $body['tools'] = $mappedTools;
        if (!empty($options['response_format'])) $body['response_format'] = $options['response_format'];
        if ($this->noThinking) $body['enable_thinking'] = false;
        if ($this->maxTokens > 0) $body['max_tokens'] = $this->maxTokens;
        $payload = json_encode($body);
        $url = rtrim($this->endpoint, '/') . '/chat/completions';
        $r = $this->httpPost($url, $payload, false, null, isset($options['timeout']) ? (int)$options['timeout'] : null);
        if ($r['error'] !== '' || (int)$r['http'] >= 400 || $r['body'] === false) {
            $error = $r['error'] !== '' ? 'OpenAI curl error: ' . $r['error'] : 'OpenAI HTTP ' . $r['http'];
            $detail = $this->extractError($r['body']);
            if ($detail !== '') $error .= ' — ' . $detail;
            return new AIClientResponseImpl(null, [], 'error', [], $error);
        }
        $obj = json_decode((string)$r['body'], true);
        if (!is_array($obj)) {
            return new AIClientResponseImpl(null, [], 'error', [], 'OpenAI returned non-JSON');
        }
        $choice = $obj['choices'][0] ?? [];
        $msg = $choice['message'] ?? [];
        $content = isset($msg['content']) ? (string)$msg['content'] : '';
        $thinking = (isset($msg['reasoning_content']) && $msg['reasoning_content'] !== '') ? (string)$msg['reasoning_content'] : null;
        $toolCalls = $this->mapToolCalls($msg['tool_calls'] ?? []);
        $usage = [
            'prompt_tokens' => (int)($obj['usage']['prompt_tokens'] ?? 0),
            'completion_tokens' => (int)($obj['usage']['completion_tokens'] ?? 0),
            'cached_tokens' => (int)($obj['usage']['prompt_tokens_details']['cached_tokens'] ?? 0),
        ];
        $usage['total_tokens'] = (int)($obj['usage']['total_tokens'] ?? ($usage['prompt_tokens'] + $usage['completion_tokens']));
        $stop = !empty($toolCalls) ? 'tool_use' : (((string)($choice['finish_reason'] ?? '')) === 'length' ? 'length' : 'stop');
        return new AIClientResponseImpl($content, $toolCalls, $stop, $usage, null, $thinking);
    }


    public function chatStreamEmit(array $messages, array $tools, array $options, callable $onChunk): AIClientResponse {
        $body = [
            'model' => $this->model,
            'messages' => $this->mapMessages($messages),
            'stream' => true,
            'stream_options' => ['include_usage' => true],
        ];
        $mappedTools = $this->mapTools($tools);
        if (!empty($mappedTools)) $body['tools'] = $mappedTools;
        if (!empty($options['response_format'])) $body['response_format'] = $options['response_format'];
        if ($this->noThinking) $body['enable_thinking'] = false;
        if ($this->maxTokens > 0) $body['max_tokens'] = $this->maxTokens;
        $payload = json_encode($body);
        $url = rtrim($this->endpoint, '/') . '/chat/completions';

        $accumContent = ''; $accumThinking = ''; $accumToolCalls = [];
        $buffer = '';
        $usage = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'cached_tokens' => 0, 'total_tokens' => 0];
        $finishReason = '';
        $self = $this;

        $writeFn = function ($ch, $data) use (&$buffer, $onChunk, &$accumContent, &$accumThinking, &$accumToolCalls, &$usage, &$finishReason, $self) {
            $buffer .= $data;
            while (($nl = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $nl);
                $buffer = substr($buffer, $nl + 1);
                $self->applyStreamLine($line, $onChunk, $accumContent, $accumThinking, $accumToolCalls, $usage, $finishReason);
            }
            return strlen($data);
        };

        $r = $this->httpPost($url, $payload, true, $writeFn, isset($options['timeout']) ? (int)$options['timeout'] : null);
        if (trim($buffer) !== '') {
            $self->applyStreamLine($buffer, $onChunk, $accumContent, $accumThinking, $accumToolCalls, $usage, $finishReason);
            $buffer = '';
        }
        if ($r['error'] !== '' || (int)$r['http'] >= 400) {
            $error = $r['error'] !== '' ? 'OpenAI curl error: ' . $r['error'] : 'OpenAI HTTP ' . $r['http'];
            $detail = $this->extractError($r['body'] !== false ? $r['body'] : '');
            if ($detail !== '') $error .= ' — ' . $detail;
            return new AIClientResponseImpl(null, [], 'error', $usage, $error, $accumThinking ?: null);
        }
        $mapped = $this->finalizeToolCalls($accumToolCalls);
        if (!empty($mapped)) $onChunk(['type' => 'tool_call', 'tool_calls' => $mapped]);
        $stop = !empty($mapped) ? 'tool_use' : ($finishReason === 'length' ? 'length' : 'stop');
        return new AIClientResponseImpl($accumContent, $mapped, $stop, $usage, null, $accumThinking ?: null);
    }

    private function applyStreamLine(string $line, callable $onChunk, string &$accumContent, string &$accumThinking, array &$accumToolCalls, array &$usage, string &$finishReason): void {
        $line = trim($line);
        if ($line === '' || strncmp($line, 'data:', 5) !== 0) return;
        $payload = trim(substr($line, 5));
        if ($payload === '' || $payload === '[DONE]') return;
        $obj = json_decode($payload, true);
        if (!is_array($obj)) return;
        $choice = $obj['choices'][0] ?? null;
        if (is_array($choice)) {
            $delta = $choice['delta'] ?? [];
            if (isset($delta['reasoning_content']) && $delta['reasoning_content'] !== '') {
                $accumThinking .= $delta['reasoning_content'];
                $onChunk(['type' => 'thinking', 'text' => (string)$delta['reasoning_content']]);
            }
            if (isset($delta['content']) && $delta['content'] !== '') {
                $accumContent .= $delta['content'];
                $onChunk(['type' => 'token', 'text' => (string)$delta['content']]);
            }
            if (!empty($delta['tool_calls'])) {
                foreach ($delta['tool_calls'] as $tc) {
                    $idx = (int)($tc['index'] ?? 0);
                    if (!isset($accumToolCalls[$idx])) $accumToolCalls[$idx] = ['id' => '', 'name' => '', 'args' => ''];
                    if (!empty($tc['id'])) $accumToolCalls[$idx]['id'] = (string)$tc['id'];
                    $fn = $tc['function'] ?? [];
                    if (!empty($fn['name'])) $accumToolCalls[$idx]['name'] = (string)$fn['name'];
                    if (isset($fn['arguments']) && is_string($fn['arguments'])) $accumToolCalls[$idx]['args'] .= $fn['arguments'];
                }
            }
            if (!empty($choice['finish_reason'])) $finishReason = (string)$choice['finish_reason'];
        }
        if (isset($obj['usage']) && is_array($obj['usage'])) {
            $usage['prompt_tokens'] = (int)($obj['usage']['prompt_tokens'] ?? 0);
            $usage['completion_tokens'] = (int)($obj['usage']['completion_tokens'] ?? 0);
            $usage['cached_tokens'] = (int)($obj['usage']['prompt_tokens_details']['cached_tokens'] ?? 0);
            $usage['total_tokens'] = (int)($obj['usage']['total_tokens'] ?? ($usage['prompt_tokens'] + $usage['completion_tokens']));
        }
    }

    private function finalizeToolCalls(array $accumToolCalls): array {
        ksort($accumToolCalls);
        $out = [];
        foreach ($accumToolCalls as $tc) {
            if ($tc['name'] === '') continue;
            $args = $tc['args'] !== '' ? (json_decode($tc['args'], true) ?? []) : [];
            $out[] = ['id' => $tc['id'], 'name' => $tc['name'], 'arguments' => $args];
        }
        return $out;
    }


    public function isAlive(): bool {
        $r = $this->httpGet(rtrim($this->endpoint, '/') . '/models');
        return $r['error'] === '' && (int)$r['http'] < 400 && $r['body'] !== false;
    }

    public function listModels(): array {
        $r = $this->httpGet(rtrim($this->endpoint, '/') . '/models');
        if ($r['error'] !== '' || (int)$r['http'] >= 400 || $r['body'] === false) return [];
        $obj = json_decode((string)$r['body'], true);
        $names = [];
        foreach (($obj['data'] ?? []) as $mo) {
            if (isset($mo['id'])) $names[] = (string)$mo['id'];
        }
        return $names;
    }


    protected function mapTools(array $tools): array {
        $out = [];
        foreach ($tools as $t) {
            $params = $t['input_schema'] ?? ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
            if (is_array($params) && isset($params['properties']) && is_array($params['properties']) && empty($params['properties'])) {
                $params['properties'] = new stdClass();
            }
            $out[] = [
                'type' => 'function',
                'function' => [
                    'name' => (string)($t['name'] ?? ''),
                    'description' => (string)($t['description'] ?? ''),
                    'parameters' => $params,
                ],
            ];
        }
        return $out;
    }

    protected function mapMessages(array $messages): array {
        $out = [];
        foreach ($messages as $m) {
            $role = (string)($m['role'] ?? 'user');
            $content = isset($m['content']) ? (string)$m['content'] : '';
            if ($role === 'assistant' && !empty($m['tool_calls'])) {
                $tcs = [];
                foreach ($m['tool_calls'] as $tc) {
                    $args = $tc['arguments'] ?? [];
                    if (!is_array($args)) { $args = json_decode((string)$args, true) ?: []; }
                    $tcs[] = [
                        'id' => (string)($tc['id'] ?? ''),
                        'type' => 'function',
                        'function' => [
                            'name' => (string)($tc['name'] ?? ''),
                            'arguments' => $args === [] ? '{}' : json_encode($args, JSON_UNESCAPED_SLASHES),
                        ],
                    ];
                }
                $out[] = ['role' => 'assistant', 'content' => $content !== '' ? $content : null, 'tool_calls' => $tcs];
            } elseif ($role === 'tool') {
                $out[] = ['role' => 'tool', 'tool_call_id' => (string)($m['tool_call_id'] ?? ''), 'content' => $content];
            } else {
                if (!empty($m['images']) && is_array($m['images'])) {
                    $parts = [];
                    if ($content !== '') $parts[] = ['type' => 'text', 'text' => $content];
                    foreach ($m['images'] as $im) {
                        if (!is_array($im) || empty($im['b64']) || empty($im['mime'])) continue;
                        $parts[] = [
                            'type' => 'image_url',
                            'image_url' => ['url' => 'data:' . $im['mime'] . ';base64,' . $im['b64']],
                        ];
                    }
                    $out[] = ['role' => $role, 'content' => $parts];
                } else {
                    $out[] = ['role' => $role, 'content' => $content];
                }
            }
        }
        return $out;
    }

    protected function mapToolCalls(array $openaiToolCalls): array {
        $out = [];
        foreach ($openaiToolCalls as $tc) {
            $fn = $tc['function'] ?? [];
            $rawArgs = $fn['arguments'] ?? '';
            $args = is_string($rawArgs) ? (json_decode($rawArgs, true) ?? []) : (is_array($rawArgs) ? $rawArgs : []);
            $out[] = [
                'id' => (string)($tc['id'] ?? ''),
                'name' => (string)($fn['name'] ?? ''),
                'arguments' => $args,
            ];
        }
        return $out;
    }

    private function extractError($body): string {
        if (!is_string($body) || $body === '') return '';
        $obj = json_decode($body, true);
        if (is_array($obj) && isset($obj['error']['message'])) return (string)$obj['error']['message'];
        return '';
    }


    protected function httpPost(string $url, string $payload, bool $stream, ?callable $writeFn, ?int $timeout = null): array {
        $attempts = 2;
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            $headers = ['Content-Type: application/json', 'Accept: application/json'];
            $key = ai_resolve_api_key($this->apiKey);
            if ($key !== '') $headers[] = 'Authorization: Bearer ' . $key;
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            if ($stream && $writeFn !== null) {
                curl_setopt($ch, CURLOPT_WRITEFUNCTION, $writeFn);
            } else {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            }
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout !== null ? max(5, $timeout) : $this->timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $result = curl_exec($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = (string)curl_error($ch);
            $errno = (int)curl_errno($ch);
            if ($result === false && in_array($errno, [CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST], true) && $attempt < $attempts) {
                usleep(200000);
                continue;
            }
            if ($stream && $writeFn !== null) {
                return ['body' => '', 'http' => $http, 'error' => ($result === false ? $err : '')];
            }
            return ['body' => $result, 'http' => $http, 'error' => $err];
        }
        return ['body' => false, 'http' => 0, 'error' => 'httpPost: unreachable'];
    }

    protected function httpGet(string $url): array {
        $attempts = 2;
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $headers = ['Accept: application/json'];
            $key = ai_resolve_api_key($this->apiKey);
            if ($key !== '') $headers[] = 'Authorization: Bearer ' . $key;
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, max(5, (int)$this->timeout));
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $body = curl_exec($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = (string)curl_error($ch);
            $errno = (int)curl_errno($ch);
            if ($body === false && in_array($errno, [CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST], true) && $attempt < $attempts) {
                usleep(200000);
                continue;
            }
            return ['body' => $body, 'http' => $http, 'error' => $err];
        }
        return ['body' => false, 'http' => 0, 'error' => 'httpGet: unreachable'];
    }
}
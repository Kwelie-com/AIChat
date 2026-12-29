<?php

class OllamaAIClient implements AIClient {
 private $endpoint;
 private $model;
 private $apiKey;
    private $timeout;
    private $numCtx;

    public function __construct(string $endpoint, string $model, string $apiKey = '', int $timeout = 30, int $numCtx = 32768) {
        $this->endpoint = $endpoint !== '' ? $endpoint : 'http://localhost:11434';
        $this->model = $model;
        $this->apiKey = $apiKey;
        $this->timeout = max(5, (int)$timeout);
        $this->numCtx = max(2048, (int)$numCtx);
    }


    public function chat(array $messages, array $tools, array $options = []): AIClientResponse {
        $body = [
            'model' => $this->model,
            'messages' => $this->mapMessages($messages),
            'stream' => false,
            'options' => ['num_ctx' => $this->numCtx],
        ];
        $mappedTools = $this->mapTools($tools);
        if (!empty($mappedTools)) $body['tools'] = $mappedTools;
        if (!empty($options['response_format'])) {
            $body['format'] = 'json';
        }
        $payload = json_encode($body);
        $url = rtrim($this->endpoint, '/') . '/api/chat';
        $r = $this->httpPost($url, $payload, false, null, isset($options['timeout']) ? (int)$options['timeout'] : null);
        if ($r['error'] !== '' || (int)$r['http'] >= 400 || $r['body'] === false) {
            $error = $r['error'] !== '' ? 'Ollama curl error: ' . $r['error'] : 'Ollama HTTP ' . $r['http'];
            $detail = $this->extractError($r['body']);
            if ($detail !== '') $error .= ' — ' . $detail;
            return new AIClientResponseImpl(null, [], 'error', [], $error);
        }
        $obj = json_decode((string)$r['body'], true);
        if (!is_array($obj)) {
            return new AIClientResponseImpl(null, [], 'error', [], 'Ollama returned non-JSON');
        }
        $msg = $obj['message'] ?? [];
        $content = isset($msg['content']) ? (string)$msg['content'] : '';
        $thinking = (isset($msg['thinking']) && $msg['thinking'] !== '') ? (string)$msg['thinking'] : null;
        $toolCalls = $this->mapToolCalls($msg['tool_calls'] ?? []);
        $usage = [
            'prompt_tokens' => (int)($obj['prompt_eval_count'] ?? 0),
            'completion_tokens' => (int)($obj['eval_count'] ?? 0),
        ];
        $usage['total_tokens'] = $usage['prompt_tokens'] + $usage['completion_tokens'];
        $stop = !empty($toolCalls) ? 'tool_use' : 'stop';
        return new AIClientResponseImpl($content, $toolCalls, $stop, $usage, null, $thinking);
    }


    public function chatStreamEmit(array $messages, array $tools, array $options, callable $onChunk): AIClientResponse {
        $body = [
            'model' => $this->model,
            'messages' => $this->mapMessages($messages),
            'stream' => true,
            'options' => ['num_ctx' => $this->numCtx],
        ];
        $mappedTools = $this->mapTools($tools);
        if (!empty($mappedTools)) $body['tools'] = $mappedTools;
        $payload = json_encode($body);
        $url = rtrim($this->endpoint, '/') . '/api/chat';

        $accumContent = ''; $accumThinking = ''; $accumToolCalls = [];
        $buffer = '';
        $usage = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0];
        $self = $this;

        $writeFn = function ($ch, $data) use (&$buffer, $onChunk, &$accumContent, &$accumThinking, &$accumToolCalls, &$usage, $self) {
            $buffer .= $data;
            while (($nl = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $nl);
                $buffer = substr($buffer, $nl + 1);
                $self->applyStreamLine($line, $onChunk, $accumContent, $accumThinking, $accumToolCalls, $usage);
            }
            return strlen($data);
        };

        $r = $this->httpPost($url, $payload, true, $writeFn, isset($options['timeout']) ? (int)$options['timeout'] : null);
        if (trim($buffer) !== '') {
            $self->applyStreamLine($buffer, $onChunk, $accumContent, $accumThinking, $accumToolCalls, $usage);
            $buffer = '';
        }
        if ($r['error'] !== '' || (int)$r['http'] >= 400) {
            $error = $r['error'] !== '' ? 'Ollama curl error: ' . $r['error'] : 'Ollama HTTP ' . $r['http'];
            $detail = $this->extractError($r['body']);
            if ($detail !== '') $error .= ' — ' . $detail;
            return new AIClientResponseImpl(null, [], 'error', $usage, $error, $accumThinking ?: null);
        }
        $stop = !empty($accumToolCalls) ? 'tool_use' : 'stop';
        return new AIClientResponseImpl($accumContent, $accumToolCalls, $stop, $usage, null, $accumThinking ?: null);
    }

    private function applyStreamLine(string $line, callable $onChunk, string &$accumContent, string &$accumThinking, array &$accumToolCalls, array &$usage): void {
        $line = trim($line);
        if ($line === '') return;
        $obj = json_decode($line, true);
        if (!is_array($obj)) return;
        $msg = $obj['message'] ?? [];
        if (isset($msg['thinking']) && $msg['thinking'] !== '') {
            $accumThinking .= $msg['thinking'];
            $onChunk(['type' => 'thinking', 'text' => (string)$msg['thinking']]);
        }
        if (isset($msg['content']) && $msg['content'] !== '') {
            $accumContent .= $msg['content'];
            $onChunk(['type' => 'token', 'text' => (string)$msg['content']]);
        }
        if (!empty($msg['tool_calls'])) {
            foreach ($msg['tool_calls'] as $tc) {
                $accumToolCalls[] = $this->mapToolCall($tc);
            }
            $onChunk(['type' => 'tool_call', 'tool_calls' => array_map([$this, 'mapToolCall'], $msg['tool_calls'])]);
        }
        if (!empty($obj['done'])) {
            if (isset($obj['prompt_eval_count'])) $usage['prompt_tokens'] = (int)$obj['prompt_eval_count'];
            if (isset($obj['eval_count'])) $usage['completion_tokens'] = (int)$obj['eval_count'];
            $usage['total_tokens'] = $usage['prompt_tokens'] + $usage['completion_tokens'];
        }
    }


    public function isAlive(): bool {
        $r = $this->httpGet(rtrim($this->endpoint, '/') . '/api/tags');
        return $r['error'] === '' && (int)$r['http'] < 400 && $r['body'] !== false;
    }

    public function listModels(): array {
        $r = $this->httpGet(rtrim($this->endpoint, '/') . '/api/tags');
        if ($r['error'] !== '' || (int)$r['http'] >= 400 || $r['body'] === false) return [];
        $obj = json_decode((string)$r['body'], true);
        $names = [];
        foreach (($obj['models'] ?? []) as $mo) {
            if (isset($mo['name'])) $names[] = (string)$mo['name'];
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
            $content = (string)($m['content'] ?? '');
            if ($role === 'assistant' && !empty($m['tool_calls'])) {
                $tcs = [];
                foreach ($m['tool_calls'] as $tc) {
                    $args = $tc['arguments'] ?? [];
                    if (!is_array($args)) { $args = json_decode((string)$args, true) ?: []; }
                    $tcs[] = [
                        'id' => (string)($tc['id'] ?? ''),
                        'function' => [
                            'name' => (string)($tc['name'] ?? ''),
                            'arguments' => (object)$args,
                        ],
                    ];
                }
                $out[] = ['role' => 'assistant', 'content' => $content, 'tool_calls' => $tcs];
            } elseif ($role === 'tool') {
                $out[] = ['role' => 'tool', 'content' => $content];
            } else {
                $msg = ['role' => $role, 'content' => $content];
                if (!empty($m['images']) && is_array($m['images'])) {
                    $msg['images'] = array_column($m['images'], 'b64');
                }
                $out[] = $msg;
            }
        }
        return $out;
    }

    protected function mapToolCalls(array $ollamaToolCalls): array {
        $out = [];
        foreach ($ollamaToolCalls as $tc) {
            $out[] = $this->mapToolCall($tc);
        }
        return $out;
    }

    protected function mapToolCall(array $tc): array {
        $fn = $tc['function'] ?? [];
        $rawArgs = $fn['arguments'] ?? [];
        $args = is_array($rawArgs) ? $rawArgs : (json_decode((string)$rawArgs, true) ?: []);
        return [
            'id' => (string)($tc['id'] ?? ''),
            'name' => (string)($fn['name'] ?? ''),
            'arguments' => $args,
        ];
    }


    protected function httpPost(string $url, string $payload, bool $stream, ?callable $writeFn, ?int $timeout = null): array {
        $attempts = 2;
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/x-ndjson']);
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
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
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

    protected function extractError($body): string {
        if (!is_string($body) || $body === '') return '';
        $obj = json_decode($body, true);
        if (is_array($obj)) {
            if (isset($obj['error']) && is_string($obj['error'])) return (string)$obj['error'];
            if (isset($obj['error']['message']) && is_string($obj['error']['message'])) return (string)$obj['error']['message'];
        }
        return '';
    }
}
<?php

if (!class_exists('FallbackAIClient')) {
    class FallbackAIClient implements AIClient {
 private $primary;
 private $fallback;
 private $onFallback;

        public function __construct(AIClient $primary, AIClient $fallback, ?callable $onFallback = null) {
            $this->primary = $primary;
            $this->fallback = $fallback;
            $this->onFallback = $onFallback;
        }

        public function chat(array $messages, array $tools, array $options = []): AIClientResponse {
            $resp = $this->primary->chat($messages, $tools, $options);
            if ($this->isFailure($resp)) {
                if ($this->onFallback) ($this->onFallback)('chat', (string)$resp->getError());
                return $this->fallback->chat($messages, $tools, $options);
            }
            return $resp;
        }

        public function chatStreamEmit(array $messages, array $tools, array $options, callable $onChunk): AIClientResponse {
            $emitted = false;
            $tracking = function (array $chunk) use ($onChunk, &$emitted) {
                $emitted = true;
                $onChunk($chunk);
            };
            $resp = $this->primary->chatStreamEmit($messages, $tools, $options, $tracking);
            if ($this->isFailure($resp)) {
                if (!$emitted) {
                    if ($this->onFallback) ($this->onFallback)('stream', (string)$resp->getError());
                    return $this->fallback->chatStreamEmit($messages, $tools, $options, $onChunk);
                }
                return $resp;
            }
            return $resp;
        }

        private function isFailure(AIClientResponse $r): bool {
            return $r->getStopReason() === 'error' || $r->getError() !== null;
        }
    }
}


if (!class_exists('ProviderChainAIClient')) {
    class ProviderChainAIClient implements AIClient {
 private $clients;
 private $onFallback;
 private $prices;
 private $lastProviderIndex = -1;

        public function __construct(array $clients, ?callable $onFallback = null, array $prices = []) {
            $this->clients = array_values($clients);
            $this->onFallback = $onFallback;
            $this->prices = array_values($prices);
        }

        public function chat(array $messages, array $tools, array $options = []): AIClientResponse {
            $last = null;
            $n = count($this->clients);
            foreach ($this->clients as $i => $client) {
                $resp = $client->chat($messages, $tools, $options);
                if (!$this->isFailure($resp)) {
                    $this->lastProviderIndex = $i;
                    return $resp;
                }
                $last = $resp;
                if ($i < $n - 1 && $this->onFallback) {
                    ($this->onFallback)($i, 'chat', (string)$resp->getError());
                }
            }
            return $last;
        }

        public function chatStreamEmit(array $messages, array $tools, array $options, callable $onChunk): AIClientResponse {
            $last = null;
            $n = count($this->clients);
            foreach ($this->clients as $i => $client) {
                $emitted = false;
                $tracking = function (array $chunk) use ($onChunk, &$emitted) {
                    $emitted = true;
                    $onChunk($chunk);
                };
                $resp = $client->chatStreamEmit($messages, $tools, $options, $tracking);
                if (!$this->isFailure($resp)) {
                    $this->lastProviderIndex = $i;
                    return $resp;
                }
                $last = $resp;
                if ($emitted) {
                    return $resp;
                }
                if ($i < $n - 1 && $this->onFallback) {
                    ($this->onFallback)($i, 'stream', (string)$resp->getError());
                }
            }
            return $last;
        }

        public function getLastProviderIndex(): int {
            return $this->lastProviderIndex;
        }

        public function getProviderPrices(): array {
            return $this->prices;
        }

        private function isFailure(AIClientResponse $r): bool {
            return $r->getStopReason() === 'error' || $r->getError() !== null;
        }
    }
}
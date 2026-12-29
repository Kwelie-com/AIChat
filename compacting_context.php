<?php

class CompactingContextManager implements ContextManager {
 private $pdo;
  private $convId;
 private $userId = null;
 private $system = '';
  private $turns = [];
 private $summary = '';
    private $watermarkId = 0;
    private $compactionCount = 0;
  private $compactAt = 0.75;
 private $onCompact = null;

    public function __construct(PDO $pdo, int $conversationId, ?int $userId = null) {
        $this->pdo = $pdo;
        $this->convId = $conversationId;
        $this->userId = $userId;
        $pct = (int)ai_setting($pdo, 'compaction_threshold', 75);
        $this->compactAt = max(50, min(95, $pct)) / 100.0;
        if ($conversationId > 0) {
            $this->loadSummary();
            $this->loadPostWatermarkTurns();
        }
    }

    public function setOnCompact(?callable $cb): void {
        $this->onCompact = $cb;
    }

    private function loadSummary(): void {
        try {
            $stmt = $this->pdo->prepare("SELECT summary, summary_watermark_id, compaction_count FROM ai_conversations WHERE id = ?");
            $stmt->execute([$this->convId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $this->summary = (string)($row['summary'] ?? '');
                $this->watermarkId = (int)($row['summary_watermark_id'] ?? 0);
                $this->compactionCount = (int)($row['compaction_count'] ?? 0);
            }
        } catch (Throwable $e) { }
    }

    private function loadPostWatermarkTurns(): void {
        try {
            foreach (ai_load_messages($this->pdo, $this->convId) as $m) {
                if ((int)($m['id'] ?? 0) <= $this->watermarkId) continue;
                $this->turns[] = [
                    'role' => (string)($m['role'] ?? 'user'),
                    'content' => $m['content'] ?? '',
                    'tool_calls' => is_array($m['tool_calls'] ?? null) ? $m['tool_calls'] : [],
                    'tool_call_id' => $m['tool_call_id'] ?? null,
                    'tool_result' => (($m['role'] ?? '') === 'tool') ? ($m['content'] ?? '') : null,
                    'message_id' => (int)($m['id'] ?? 0),
                    'images' => is_array($m['images'] ?? null) ? $m['images'] : [],
                    'files' => is_array($m['files'] ?? null) ? $m['files'] : [],
                ];
            }
        } catch (Throwable $e) { }
    }

    public function addTurn(string $role, ?string $content, array $toolCalls = [], ?string $toolCallId = null, ?string $toolResult = null, ?int $messageId = null, array $images = [], array $files = []): void {
        if ($role === 'system') { $this->system = (string)$content; return; }
        if ($messageId !== null && $messageId > 0) return;
        $this->turns[] = [
            'role' => $role,
            'content' => $content,
            'tool_calls' => $toolCalls,
            'tool_call_id' => $toolCallId,
            'tool_result' => $toolResult,
            'message_id' => 0,
            'images' => $images ?: [],
            'files' => $files ?: [],
        ];
    }

    public function getMessagesForLlm(int $tokenBudget): array {
        if ($this->estimateTurnsTokens() > $tokenBudget * $this->compactAt) {
            $this->compact($tokenBudget);
        }

        $messages = [];
        if ($this->system !== '') {
            $messages[] = ['role' => 'system', 'content' => $this->system];
        }
        if ($this->summary !== '') {
            $messages[] = ['role' => 'system', 'content' => "Summary of the earlier conversation:\n" . $this->summary];
        }

        $used = $this->estimateTokens($this->system) + ($this->summary !== '' ? $this->estimateTokens($this->summary) : 0);
        $firstUserIdx = null;
        for ($fi = 0, $n = count($this->turns); $fi < $n; $fi++) {
            if ($this->turns[$fi]['role'] === 'user') { $firstUserIdx = $fi; break; }
        }
        $firstUserTurn = null;
        if ($firstUserIdx !== null) {
            $firstUserTurn = $this->turns[$firstUserIdx];
            $used += $this->estimateTokens((string)($firstUserTurn['content'] ?? '')) + 4;
        }
        $kept = [];
        for ($i = count($this->turns) - 1; $i >= 0; $i--) {
            if ($i === $firstUserIdx) continue;
            $t = $this->turns[$i];
            $tok = $this->estimateTokens((string)($t['content'] ?? '')) + 4;
            if ($used + $tok > $tokenBudget && count($kept) > 0) break;
            $kept[] = $t;
            $used += $tok;
        }
        if ($firstUserTurn !== null) {
            $fu = ['role' => 'user', 'content' => (string)($firstUserTurn['content'] ?? '')];
            if (!empty($firstUserTurn['images'])) $fu['images'] = $firstUserTurn['images'];
            if (!empty($firstUserTurn['files'])) $fu['files'] = $firstUserTurn['files'];
            $messages[] = $fu;
        }
        foreach (array_reverse($kept) as $t) {
            $msg = ['role' => $t['role'], 'content' => (string)($t['content'] ?? '')];
            if (!empty($t['tool_calls'])) $msg['tool_calls'] = $t['tool_calls'];
            if (!empty($t['tool_call_id'])) $msg['tool_call_id'] = $t['tool_call_id'];
            if (!empty($t['images'])) $msg['images'] = $t['images'];
            if (!empty($t['files'])) $msg['files'] = $t['files'];
            $messages[] = $msg;
        }
        return $this->fixToolPairs($messages);
    }

    public function getSystemContext(PDO $pdo, int $userId): string {
        return ai_build_system_context($pdo, $userId);
    }

    public function estimateTokens(string $text): int {
        if ($text === '') return 0;
        $len = strlen($text);
        $struct = substr_count($text, '{') + substr_count($text, '}') + substr_count($text, '[') + substr_count($text, ']') + substr_count($text, '"');
        $divisor = ($len > 0 && ($struct / $len) > 0.15) ? 2.5 : 3;
        return (int)ceil($len / $divisor);
    }

    private function estimateTurnsTokens(): int {
        $total = 0;
        foreach ($this->turns as $t) {
            $total += $this->estimateTokens((string)($t['content'] ?? '')) + 4;
        }
        return $total;
    }


    private function compact(int $tokenBudget): void {
        try {
            $this->tier0CollapseToolPairs();
            if ($this->estimateTurnsTokens() <= $tokenBudget * $this->compactAt) return;
            $this->tier1Summarize();
        } catch (Throwable $e) {
        }
    }

    private function tier0CollapseToolPairs(): void {
        $n = count($this->turns);
        if ($n < 6) return;
        $keep = 4;
        $newTurns = [];
        for ($i = 0; $i < $n; $i++) {
            $t = $this->turns[$i];
            $isOld = $i < $n - $keep;
            if ($isOld && $t['role'] === 'assistant' && !empty($t['tool_calls'])) {
                $j = $i + 1;
                $notes = [];
                while ($j < $n && $this->turns[$j]['role'] === 'tool') {
                    $res = $this->turns[$j];
                    $tcIdx = $j - $i - 1;
                    $tname = $t['tool_calls'][$tcIdx]['name'] ?? ($t['tool_calls'][0]['name'] ?? 'tool');
                    $notes[] = $tname . ' -> ' . mb_substr((string)($res['content'] ?? ''), 0, 120);
                    $j++;
                }
                if ($notes) {
                    $newTurns[] = [
                        'role' => 'user',
                        'content' => '[Earlier tool use: ' . implode('; ', $notes) . ']',
                        'tool_calls' => [],
                        'tool_call_id' => null,
                        'tool_result' => null,
                        'message_id' => 0,
                    ];
                    $i = $j - 1;
                    continue;
                }
            }
            $newTurns[] = $t;
        }
        $this->turns = $newTurns;
    }

    private function tier1Summarize(): int {
        $dbTurns = [];
        foreach ($this->turns as $t) {
            if ((int)($t['message_id'] ?? 0) > 0) $dbTurns[] = $t;
        }
        $keep = 6;
        if (count($dbTurns) <= $keep) return 0;
        $toSummarize = array_slice($dbTurns, 0, count($dbTurns) - $keep);
        $maxId = 0;
        foreach ($toSummarize as $t) { $maxId = max($maxId, (int)($t['message_id'] ?? 0)); }

        $transcript = '';
        foreach ($toSummarize as $t) {
            $role = $t['role'] ?? 'user';
            $content = (string)($t['content'] ?? '');
            if ($role === 'assistant' && !empty($t['tool_calls'])) {
                $names = [];
                foreach ($t['tool_calls'] as $tc) { $names[] = $tc['name'] ?? 'tool'; }
                $transcript .= "assistant (called " . implode(', ', $names) . "): " . $content . "\n";
            } elseif ($role === 'tool') {
                $transcript .= "tool result: " . mb_substr($content, 0, 200) . "\n";
            } else {
                $transcript .= $role . ": " . $content . "\n";
            }
        }

        if ($this->onCompact) ($this->onCompact)('start', ['tier' => 1]);
        $summary = $this->summarizeViaLlm($transcript);
        if ($summary === '') {
            if ($this->onCompact) ($this->onCompact)('done', ['tier' => 1, 'ok' => false]);
            return 0;
        }

        $this->summary = ($this->summary !== '' ? $this->summary . "\n---\n" : '') . $summary;
        $this->watermarkId = $maxId;
        $this->compactionCount++;

        $summarizedIds = [];
        foreach ($toSummarize as $t) { if ((int)($t['message_id'] ?? 0) > 0) $summarizedIds[(int)$t['message_id']] = true; }
        $this->turns = array_values(array_filter($this->turns, function ($t) use ($summarizedIds) {
            $id = (int)($t['message_id'] ?? 0);
            return $id <= 0 || !isset($summarizedIds[$id]);
        }));
        $this->persistSummary();
        if ($this->onCompact) ($this->onCompact)('done', ['tier' => 1, 'ok' => true]);
        return count($toSummarize);
    }

    public function forceCompact(): array {
        $result = ['ok' => true, 'summarized' => 0, 'compaction_count' => $this->compactionCount];
        try {
            $result['summarized'] = $this->tier1Summarize();
            $result['compaction_count'] = $this->compactionCount;
        } catch (Throwable $e) {
            $result['ok'] = false;
        }
        return $result;
    }

    private function summarizeViaLlm(string $transcript): string {
        try {
            $client = ai_make_client($this->pdo);
            $prompt = "Summarize the following conversation so an assistant can continue it with full "
                . "context. CRITICAL: Respond with TEXT ONLY. Do NOT call any tools. Use these sections: "
                . "Session Intent / Active Constraints / Tools Called / Key Decisions / Pending Tasks / Current Work.\n\n"
                . $transcript;
            $resp = $client->chat([['role' => 'user', 'content' => $prompt]], [], ['stream' => false]);
            if ($resp->getStopReason() === 'error' || $resp->getError() !== null) return '';
            if ($this->userId !== null) {
                $inPrice = 0.0; $outPrice = 0.0; $cachePrice = 0.0;
                if ($client instanceof ProviderChainAIClient) {
                    $provIdx = $client->getLastProviderIndex();
                    $provPrices = $client->getProviderPrices();
                    if ($provIdx >= 0 && isset($provPrices[$provIdx])) {
                        $inPrice = (float)$provPrices[$provIdx][0];
                        $outPrice = (float)$provPrices[$provIdx][1];
                        $cachePrice = (float)($provPrices[$provIdx][2] ?? 0);
                    }
                }
                ai_record_usage($this->pdo, $this->userId, $resp->getUsage(), $inPrice, $outPrice, $cachePrice);
            }
            return (string)$resp->getContent();
        } catch (Throwable $e) {
            return '';
        }
    }

    private function persistSummary(): void {
        try {
            $this->pdo->prepare("UPDATE ai_conversations SET summary = ?, summary_watermark_id = ?, compaction_count = ? WHERE id = ?")
                ->execute([$this->summary, $this->watermarkId, $this->compactionCount, $this->convId]);
        } catch (Throwable $e) { }
    }


    public function fixToolPairs(array $messages): array {
        $callIds = []; $resultIds = [];
        foreach ($messages as $m) {
            $role = $m['role'] ?? '';
            if ($role === 'assistant' && !empty($m['tool_calls'])) {
                foreach ($m['tool_calls'] as $tc) { if (!empty($tc['id'])) $callIds[$tc['id']] = true; }
            } elseif ($role === 'tool' && !empty($m['tool_call_id'])) {
                $resultIds[$m['tool_call_id']] = true;
            }
        }
        $matched = array_intersect_key($callIds, $resultIds);
        $out = [];
        foreach ($messages as $m) {
            $role = $m['role'] ?? '';
            if ($role === 'tool') {
                if (!empty($m['tool_call_id']) && isset($matched[$m['tool_call_id']])) $out[] = $m;
            } elseif ($role === 'assistant' && !empty($m['tool_calls'])) {
                $allMatched = true;
                foreach ($m['tool_calls'] as $tc) {
                    if (empty($tc['id']) || !isset($matched[$tc['id']])) { $allMatched = false; break; }
                }
                if ($allMatched) $out[] = $m;
            } else {
                $out[] = $m;
            }
        }
        return $out;
    }
}
<?php

function ai_action_update_plan(PDO $pdo, array $args, int $userId): array {
    $convId = ai_current_conversation_id();
    if ($convId <= 0) {
        return ['ok' => false, 'message' => 'No active conversation to attach a plan to.'];
    }
    $steps = $args['steps'] ?? [];
    if (!is_array($steps)) {
        return ['ok' => false, 'message' => 'steps must be an array of descriptions.'];
    }
    $clean = [];
    $no = 0;
    foreach ($steps as $s) {
        $desc = trim((string)$s);
        if ($desc === '') continue;
        $no++;
        $clean[] = ['no' => $no, 'description' => mb_substr($desc, 0, 200), 'status' => 'pending'];
    }
    if (count($clean) === 0) {
        return ['ok' => false, 'message' => 'steps must contain at least one non-empty description.'];
    }
    $plan = ['status' => 'draft', 'updated_at' => date('Y-m-d H:i:s'), 'steps' => $clean];
    ai_plan_save($pdo, $convId, $plan);
    $labels = array_map(function ($s) { return $s['no'] . '. ' . $s['description']; }, $clean);
    return ['ok' => true, 'result' => ['step_count' => count($clean), 'steps' => $clean], 'message' => 'Plan set: ' . count($clean) . ' step(s) — ' . implode(' | ', $labels)];
}

function ai_action_mark_step(PDO $pdo, array $args, int $userId): array {
    $convId = ai_current_conversation_id();
    if ($convId <= 0) {
        return ['ok' => false, 'message' => 'No active conversation for the plan.'];
    }
    $plan = ai_plan_load($pdo, $convId);
    if (!$plan || empty($plan['steps'])) {
        return ['ok' => false, 'message' => 'No plan to update — call update_plan first.'];
    }
    $no = (int)($args['no'] ?? 0);
    if ($no <= 0) {
        return ['ok' => false, 'message' => 'no must be a positive step number.'];
    }
    $status = (string)($args['status'] ?? '');
    $valid = ['pending', 'in_progress', 'completed', 'skipped'];
    if (!in_array($status, $valid, true)) {
        return ['ok' => false, 'message' => 'status must be one of: ' . implode(', ', $valid) . '.'];
    }
    $found = false;
    foreach ($plan['steps'] as &$s) {
        if ((int)$s['no'] === $no) {
            $s['status'] = $status;
            if (isset($args['reason'])) $s['reason'] = mb_substr(trim((string)$args['reason']), 0, 200);
            $found = true;
            break;
        }
    }
    unset($s);
    if (!$found) {
        return ['ok' => false, 'message' => 'Step ' . $no . ' is not in the plan (it has ' . count($plan['steps']) . ' step(s)).'];
    }
    $plan['updated_at'] = date('Y-m-d H:i:s');
    ai_plan_save($pdo, $convId, $plan);
    return ['ok' => true, 'result' => ['no' => $no, 'status' => $status], 'message' => 'Step ' . $no . ' marked ' . $status . '.'];
}

function ai_action_propose_plan(PDO $pdo, array $args, int $userId): array {
    $steps = $args['steps'] ?? [];
    if (!is_array($steps) || count($steps) === 0) {
        return ['ok' => false, 'message' => 'steps must be a non-empty array of {action, args, description?}.'];
    }
    $actions = ai_gather_actions($pdo);
    $summaries = [];
    foreach ($steps as $i => $step) {
        $n = $i + 1;
        $sName = (string)($step['action'] ?? '');
        $sArgs = is_array($step['args'] ?? null) ? $step['args'] : [];
        if ($sName === '') return ['ok' => false, 'message' => "Step $n has no action."];
        if ($sName === 'propose_plan') return ['ok' => false, 'message' => "Step $n: nested plans are not supported."];
        $sDef = $actions[$sName] ?? null;
        if (!$sDef) return ['ok' => false, 'message' => "Step $n: unknown action '$sName'."];
        if (empty($sDef['destructive'])) return ['ok' => false, 'message' => "Step $n: '$sName' is not a write action (propose_plan is for writes only)."];
        if (!ai_has_any_role($sDef['requiredRole'] ?? 'ai_chat')) return ['ok' => false, 'message' => "Step $n: your roles do not permit '$sName'."];
        $v = ai_validate_args($sArgs, $sDef['inputSchema'] ?? ['type' => 'object', 'properties' => [], 'additionalProperties' => false]);
        if (!$v['ok']) return ['ok' => false, 'message' => "Step $n: invalid args for '$sName': " . implode('; ', $v['errors'])];
        $sArgs = $v['args'];
        $summaries[] = $n . '. ' . ai_human_summary($pdo, $sName, $sArgs);
    }
    return ['ok' => true, 'result' => ['step_count' => count($steps), 'summaries' => $summaries], 'message' => 'Plan validated: ' . count($steps) . ' step(s) — ' . implode(' | ', $summaries)];
}
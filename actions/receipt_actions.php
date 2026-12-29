<?php
require_once CORE_PATH . 'documents.php';

function ai_receipt_spec_prompt(?string $focus): string {
    $base = 'You are reading a receipt or supporting document image for an accounting system. '
        . 'Extract the key facts and respond with ONLY a JSON object (no markdown fences, no commentary) with these keys: '
        . '"vendor" (the merchant/seller name, string, "" if not visible), '
        . '"amount" (the TOTAL amount payable, number, the figure the bank line would match), '
        . '"currency" (the currency code or symbol, e.g. "ZAR" or "R", "" if not visible), '
        . '"date" (the transaction date as YYYY-MM-DD, "" if not visible), '
        . '"description" (a short one-line description of what was purchased, string), '
        . '"line_items" (an array of {"description": string, "amount": number} for each itemised line, [] if none), '
        . '"confidence" (one of "high", "medium", "low" — how legible/complete the receipt is), '
        . '"notes" (anything else relevant: receipt number, payment method, discounts, "" if none). '
        . 'If a field is not visible, use the empty value ("" / 0 / [] / "low") rather than guessing.';
    if ($focus !== null && $focus !== '') {
        $base .= ' Focus hint from the user: ' . $focus;
    }
    return $base;
}

function ai_action_read_receipt_image(PDO $pdo, array $args, int $userId, array $ctx = []): array {
    $absPath = null; $mime = 'image/jpeg';
    if (isset($args['document_id']) && (int)$args['document_id'] > 0) {
        $doc = document_get($pdo, (int)$args['document_id']);
        if (!$doc) {
            return ['ok' => false, 'message' => 'Document ' . (int)$args['document_id'] . ' was not found (it may have been deleted).'];
        }
        if (!in_array($doc['mime_type'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            return ['ok' => false, 'message' => 'Document ' . (int)$args['document_id'] . ' is a ' . $doc['mime_type'] . ', not an image — vision can only read JPEG/PNG/GIF/WebP.'];
        }
        $absPath = document_abs_path($doc);
        $mime = (string)$doc['mime_type'];
    } else {
        $image = $ctx['image'] ?? null;
        if ($image && !empty($image['abs_path']) && is_file($image['abs_path'])) {
            $absPath = $image['abs_path'];
            $mime = (string)($image['mime'] ?? 'image/jpeg');
        }
    }
    if ($absPath === null || !is_file($absPath)) {
        return ['ok' => false, 'message' => 'No image to read. Either attach a receipt photo to your message, or pass the document_id of an image already in the Document Inbox (see list_documents).'];
    }

    $focus = isset($args['focus']) ? trim((string)$args['focus']) : '';

    $imgBytes = @file_get_contents($absPath);
    if ($imgBytes === false) {
        return ['ok' => false, 'message' => 'Could not read the image file.'];
    }
    $imgB64 = base64_encode($imgBytes);

    $client = ai_make_client($pdo);
    $messages = [
        ['role' => 'system', 'content' => ai_receipt_spec_prompt($focus !== '' ? $focus : null)],
        ['role' => 'user',
         'content' => 'Read this receipt and return the JSON object — no markdown fences, no commentary.',
         'images' => [['b64' => $imgB64, 'mime' => $mime]]],
    ];

    $spec = null; $content = ''; $rawForError = ''; $lastErr = null;
    $visionTimeout = max(180, (int)ai_setting($pdo, 'timeout', 30));
    $visionPasses = [ ['response_format' => ['type' => 'json_object'], 'timeout' => $visionTimeout], ['timeout' => $visionTimeout] ];
    foreach ($visionPasses as $passOpts) {
        $resp = $client->chat($messages, [], $passOpts);
        $lastErr = $resp->getError();
        $content = trim((string)$resp->getContent());
        $rawForError = $content;
        if ($content !== '' && strpos($content, '```') !== false) {
            $content = preg_replace('/^\s*```(?:json)?\s*/i', '', $content);
            $content = preg_replace('/\s*```\s*$/i', '', $content);
            $content = trim($content);
        }
        if ($content !== '' && $content[0] !== '{') {
            $s = strpos($content, '{');
            $e = strrpos($content, '}');
            if ($s !== false && $e !== false && $e > $s) {
                $content = substr($content, $s, $e - $s + 1);
            }
        }
        $spec = json_decode($content, true);
        if (is_array($spec)) break;
        if ($lastErr !== null && $lastErr !== '') break;
    }
    if (!is_array($spec)) {
        if ($lastErr !== null && $lastErr !== '') {
            $isTimeout = stripos((string)$lastErr, 'timed out') !== false || stripos((string)$lastErr, 'timeout') !== false;
            $hint = $isTimeout
                ? ' The vision call allows up to ' . $visionTimeout . 's; if it still times out, raise ai_timeout in Settings → AI Settings, warm the model with a short text turn first, or use a smaller/faster vision model.'
                : ' Vision is on, so the configured model must accept image input — check Settings → AI Settings that the model is vision-capable and the endpoint is reachable.';
            return ['ok' => false, 'message' => 'The vision call failed: ' . $lastErr . '.' . $hint, 'result' => ['raw' => substr($rawForError, 0, 500)]];
        }
        $raw = $rawForError !== '' ? $rawForError : '(empty response)';
        return ['ok' => false, 'message' => 'The vision model did not return a valid JSON receipt spec (retried without JSON mode; still no valid JSON). It returned (first 800 chars): ' . PHP_EOL . substr($raw, 0, 800) . PHP_EOL . 'Try a clearer image, or a model that supports JSON output and vision.', 'result' => ['raw' => substr($raw, 0, 800)]];
    }

    $vendor = isset($spec['vendor']) ? trim((string)$spec['vendor']) : '';
    $amount = isset($spec['amount']) ? (float)$spec['amount'] : 0.0;
    $currency = isset($spec['currency']) ? trim((string)$spec['currency']) : '';
    $date = isset($spec['date']) ? trim((string)$spec['date']) : '';
    $description = isset($spec['description']) ? trim((string)$spec['description']) : '';
    $confidence = isset($spec['confidence']) ? strtolower(trim((string)$spec['confidence'])) : 'low';
    if (!in_array($confidence, ['high', 'medium', 'low'], true)) $confidence = 'low';
    $notes = isset($spec['notes']) ? trim((string)$spec['notes']) : '';
    $lineItems = [];
    if (isset($spec['line_items']) && is_array($spec['line_items'])) {
        foreach (array_slice($spec['line_items'], 0, 50) as $li) {
            if (is_array($li)) {
                $lineItems[] = [
                    'description' => isset($li['description']) ? trim((string)$li['description']) : '',
                    'amount' => isset($li['amount']) ? (float)$li['amount'] : 0.0,
                ];
            }
        }
    }
    $specOut = [
        'vendor' => $vendor, 'amount' => $amount, 'currency' => $currency, 'date' => $date,
        'description' => $description, 'line_items' => array_values($lineItems),
        'confidence' => $confidence, 'notes' => $notes,
    ];
    $src = (isset($args['document_id']) && (int)$args['document_id'] > 0)
        ? 'document ' . (int)$args['document_id'] : 'the attached image';
    return [
        'ok' => true,
        'result' => $specOut,
        'message' => 'Read ' . $src . ' as a receipt (vendor "' . ($vendor !== '' ? $vendor : '?') . '", amount ' . number_format($amount, 2) . ' ' . ($currency !== '' ? $currency : '') . ', date ' . ($date !== '' ? $date : '?') . ', confidence ' . $confidence . '). To match it to a bank line: call list_unreconciled_transactions, find the line whose amount (and, if present, date + vendor in the description) matches, then reconcile_transaction it to the right account and attach this document with attach_document.',
    ];
}
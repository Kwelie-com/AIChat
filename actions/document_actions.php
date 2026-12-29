<?php
require_once CORE_PATH . 'documents.php';

function ai_doc_shape(PDO $pdo, array $d): array {
    $out = [
        'id'            => (int)$d['id'],
        'original_name' => (string)$d['original_name'],
        'mime_type'     => (string)$d['mime_type'],
        'file_size'     => (int)$d['file_size'],
        'size'          => document_format_size((int)$d['file_size']),
        'entity_type'   => $d['entity_type'] !== null ? (string)$d['entity_type'] : null,
        'entity_id'     => $d['entity_id'] !== null ? (string)$d['entity_id'] : null,
        'notes'         => $d['notes'] !== null ? (string)$d['notes'] : '',
        'created_at'    => (string)$d['created_at'],
        'view_url'      => 'document_view.php?id=' . (int)$d['id'],
    ];
    if ($out['entity_type'] !== null && $out['entity_id'] !== null) {
        $out['assigned']  = true;
        $out['entity_label'] = document_entity_label($pdo, $out['entity_type'], $out['entity_id']);
    } else {
        $out['assigned']  = false;
        $out['entity_label'] = 'Document Inbox (unassigned)';
    }
    return $out;
}

function ai_action_list_documents(PDO $pdo, array $args, int $userId): array {
    $et  = isset($args['entity_type']) ? trim((string)$args['entity_type']) : '';
    $eid = isset($args['entity_id']) ? trim((string)$args['entity_id']) : '';
    $search = isset($args['search']) ? trim((string)$args['search']) : '';
    $limit = isset($args['limit']) ? (int)$args['limit'] : 50;
    $limit = max(1, min(200, $limit));

    if (($et !== '' && $eid === '') || ($et === '' && $eid !== '')) {
        return ['ok' => false, 'message' => 'Pass BOTH entity_type and entity_id to list an entity\'s documents, or NEITHER to list the Document Inbox (unassigned).'];
    }

    if ($et !== '' && $eid !== '') {
        if (!in_array($et, document_allowed_entity_types(), true)) {
            return ['ok' => false, 'message' => 'Unknown entity_type "' . $et . '". Use list_document_entity_types to see the valid types.'];
        }
        $rows = document_list_for_entity($pdo, $et, $eid);
        $scope = 'documents attached to ' . $et . '/' . $eid;
    } else {
        $rows = document_list_unassigned($pdo);
        $scope = 'Document Inbox (unassigned)';
    }

    $out = [];
    foreach ($rows as $r) {
        if ($search !== '') {
            $hay = strtolower(((string)$r['original_name']) . ' ' . ((string)($r['notes'] ?? '')));
            if (stripos($hay, $search) === false) continue;
        }
        $out[] = ai_doc_shape($pdo, $r);
        if (count($out) >= $limit) break;
    }
    return ['ok' => true, 'result' => $out, 'message' => count($out) . ' document(s) in ' . $scope];
}

function ai_action_get_document(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['document_id'] ?? 0);
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'A valid document_id is required.'];
    }
    $doc = document_get($pdo, $id);
    if (!$doc) {
        return ['ok' => false, 'message' => 'Document ' . $id . ' was not found (it may have been deleted).'];
    }
    return ['ok' => true, 'result' => ai_doc_shape($pdo, $doc), 'message' => 'Document ' . $id . ': ' . $doc['original_name']];
}

function ai_action_list_document_entity_types(PDO $pdo, array $args, int $userId): array {
    $types = document_allowed_entity_types();
    return ['ok' => true, 'result' => array_values($types), 'message' => count($types) . ' document entity type(s): ' . implode(', ', $types)];
}

function ai_action_attach_document(PDO $pdo, array $args, int $userId): array {
    $id  = (int)($args['document_id'] ?? 0);
    $et  = trim((string)($args['entity_type'] ?? ''));
    $eid = trim((string)($args['entity_id'] ?? ''));
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'A valid document_id is required.'];
    }
    if ($et === '' || $eid === '') {
        return ['ok' => false, 'message' => 'Both entity_type and entity_id are required.'];
    }
    $res = document_assign($pdo, $id, $et, $eid);
    if (empty($res['ok'])) {
        return ['ok' => false, 'message' => $res['error']];
    }
    $label = document_entity_label($pdo, $et, $eid);
    return ['ok' => true, 'result' => ['document_id' => $id, 'entity_type' => $et, 'entity_id' => $eid], 'message' => 'Attached document ' . $id . ' to ' . $label . '.'];
}

function ai_action_unassign_document(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['document_id'] ?? 0);
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'A valid document_id is required.'];
    }
    $doc = document_get($pdo, $id);
    if (!$doc) {
        return ['ok' => false, 'message' => 'Document ' . $id . ' was not found (it may have been deleted).'];
    }
    if ($doc['entity_type'] === null) {
        return ['ok' => false, 'message' => 'Document ' . $id . ' is already in the Document Inbox (not assigned to any entity).'];
    }
    if (!document_unassign($pdo, $id)) {
        return ['ok' => false, 'message' => 'Could not unassign document ' . $id . '.'];
    }
    return ['ok' => true, 'result' => ['document_id' => $id], 'message' => 'Sent document ' . $id . ' (' . $doc['original_name'] . ') back to the Document Inbox.'];
}

function ai_action_delete_document(PDO $pdo, array $args, int $userId): array {
    $id = (int)($args['document_id'] ?? 0);
    if ($id <= 0) {
        return ['ok' => false, 'message' => 'A valid document_id is required.'];
    }
    $doc = document_get($pdo, $id);
    if (!$doc) {
        return ['ok' => false, 'message' => 'Document ' . $id . ' was not found (it may have been deleted).'];
    }
    if (!document_delete($pdo, $id)) {
        return ['ok' => false, 'message' => 'Could not delete document ' . $id . '.'];
    }
    return ['ok' => true, 'result' => ['document_id' => $id], 'message' => 'Deleted document ' . $id . ' (' . $doc['original_name'] . ').'];
}
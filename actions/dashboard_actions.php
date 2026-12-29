<?php

require_once CORE_PATH . 'services.php';
require_once CORE_PATH . 'hooks.php';

function ai_dashboard_available_widgets(): array {
    $allWidgets = [];
    $hookService = AppServices::get('hooks');
    if ($hookService) {
        $hookContext = $hookService->dispatch_gather('REGISTER_DASHBOARD_WIDGETS', ['widgets' => []]);
        if (!empty($hookContext['widgets'])) {
            $allWidgets = array_merge($allWidgets, $hookContext['widgets']);
        }
    }
    $coreDir = realpath(PRIVATE_PATH . '/../public/dashboard');
    if ($coreDir && is_dir($coreDir)) {
        foreach (scandir($coreDir) as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) !== 'php') continue;
            $content = file_get_contents($coreDir . '/' . $f);
            $widgetInfo = [
                'name' => $f,
                'description' => 'A core dashboard widget.',
                'file' => 'public/dashboard/' . $f,
                'required_role' => 'admin',
            ];
            if (preg_match('/\* Widget Name:\s*(.*?)\n/s', $content, $m)) $widgetInfo['name'] = trim($m[1]);
            if (preg_match('/\* Description:\s*(.*?)\n/s', $content, $m)) $widgetInfo['description'] = trim($m[1]);
            if (preg_match('/\* Required Role:\s*(.*?)\n/s', $content, $m)) $widgetInfo['required_role'] = trim($m[1]);
            $allWidgets[] = $widgetInfo;
        }
    }
    $available = [];
    foreach ($allWidgets as $w) {
        if (hasRole($w['required_role'])) {
            $available[] = [
                'file' => $w['file'], 'name' => $w['name'],
                'description' => $w['description'], 'required_role' => $w['required_role'],
            ];
        }
    }
    return $available;
}

function ai_widget_label(string $file): string {
    return basename($file);
}

function ai_dashboard_save_order(PDO $pdo, int $userId, array $orderedFiles): void {
    $shouldCommit = !$pdo->inTransaction();
    if ($shouldCommit) $pdo->beginTransaction();
    $stmt = $pdo->prepare("UPDATE user_widget_layouts SET display_order = ? WHERE user_id = ? AND widget_file = ?");
    $order = 0;
    foreach ($orderedFiles as $file) {
        $stmt->execute([$order, $userId, $file]);
        $order++;
    }
    if ($shouldCommit) $pdo->commit();
}


function ai_action_list_dashboard_widgets(PDO $pdo, array $args, int $userId): array {
    $stmt = $pdo->prepare("SELECT widget_file, widget_size, display_order FROM user_widget_layouts WHERE user_id = ? ORDER BY display_order ASC");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $available = ai_dashboard_available_widgets();
    $nameByFile = [];
    foreach ($available as $w) { $nameByFile[$w['file']] = $w['name']; }

    $layoutFiles = [];
    $layout = [];
    foreach ($rows as $r) {
        $file = (string)$r['widget_file'];
        $layoutFiles[$file] = true;
        $layout[] = [
            'widget_file' => $file,
            'widget_size' => (string)$r['widget_size'],
            'display_order' => (int)$r['display_order'],
            'name' => $nameByFile[$file] ?? ai_widget_label($file),
        ];
    }
    $avail = [];
    foreach ($available as $w) {
        if (!isset($layoutFiles[$w['file']])) {
            $avail[] = ['file' => $w['file'], 'name' => $w['name'], 'description' => $w['description']];
        }
    }
    return ['ok' => true, 'result' => ['layout' => $layout, 'available' => $avail], 'message' => count($layout) . ' widget(s) on your dashboard'];
}


function ai_action_add_dashboard_widget(PDO $pdo, array $args, int $userId): array {
    $file = trim((string)($args['widget_file'] ?? ''));
    if ($file === '') return ['ok' => false, 'message' => 'widget_file is required'];
    $size = trim((string)($args['size'] ?? '')) ?: 'medium';
    if (!in_array($size, ['small', 'medium', 'large'], true)) {
        return ['ok' => false, 'message' => 'size must be one of: small, medium, large'];
    }
    $available = ai_dashboard_available_widgets();
    $permitted = false;
    foreach ($available as $w) { if ($w['file'] === $file) { $permitted = true; break; } }
    if (!$permitted) {
        return ['ok' => false, 'message' => 'Widget not available or you lack the required role: ' . $file];
    }
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM user_widget_layouts WHERE user_id = ? AND widget_file = ?");
    $cntStmt->execute([$userId, $file]);
    if ((int)$cntStmt->fetchColumn() > 0) {
        return ['ok' => false, 'message' => ai_widget_label($file) . ' is already on your dashboard'];
    }
    $orderStmt = $pdo->prepare("SELECT COALESCE(MAX(display_order), -1) + 1 FROM user_widget_layouts WHERE user_id = ?");
    $orderStmt->execute([$userId]);
    $order = (int)$orderStmt->fetchColumn();
    $stmt = $pdo->prepare("INSERT INTO user_widget_layouts (user_id, widget_file, widget_size, display_order) VALUES (?, ?, ?, ?)");
    $stmt->execute([$userId, $file, $size, $order]);
    return ['ok' => true, 'result' => ['widget_file' => $file, 'widget_size' => $size, 'display_order' => $order], 'message' => 'Added ' . ai_widget_label($file) . ' (' . $size . ') to your dashboard'];
}


function ai_action_resize_dashboard_widget(PDO $pdo, array $args, int $userId): array {
    $file = trim((string)($args['widget_file'] ?? ''));
    if ($file === '') return ['ok' => false, 'message' => 'widget_file is required'];
    $size = trim((string)($args['size'] ?? ''));
    if (!in_array($size, ['small', 'medium', 'large'], true)) {
        return ['ok' => false, 'message' => 'size must be one of: small, medium, large'];
    }
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM user_widget_layouts WHERE user_id = ? AND widget_file = ?");
    $cntStmt->execute([$userId, $file]);
    if ((int)$cntStmt->fetchColumn() === 0) {
        return ['ok' => false, 'message' => ai_widget_label($file) . ' is not on your dashboard'];
    }
    $stmt = $pdo->prepare("UPDATE user_widget_layouts SET widget_size = ? WHERE user_id = ? AND widget_file = ?");
    $stmt->execute([$size, $userId, $file]);
    return ['ok' => true, 'result' => ['widget_file' => $file, 'widget_size' => $size], 'message' => 'Resized ' . ai_widget_label($file) . ' to ' . $size];
}


function ai_action_move_dashboard_widget(PDO $pdo, array $args, int $userId): array {
    $file = trim((string)($args['widget_file'] ?? ''));
    if ($file === '') return ['ok' => false, 'message' => 'widget_file is required'];
    $position = (int)($args['position'] ?? -1);
    if ($position < 0) return ['ok' => false, 'message' => 'position must be a non-negative integer'];
    $stmt = $pdo->prepare("SELECT widget_file FROM user_widget_layouts WHERE user_id = ? ORDER BY display_order ASC");
    $stmt->execute([$userId]);
    $ordered = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $idx = array_search($file, $ordered, true);
    if ($idx === false) {
        return ['ok' => false, 'message' => ai_widget_label($file) . ' is not on your dashboard'];
    }
    array_splice($ordered, (int)$idx, 1);
    $clamped = max(0, min($position, count($ordered) - 1));
    array_splice($ordered, $clamped, 0, [$file]);
    ai_dashboard_save_order($pdo, $userId, $ordered);
    $note = ($clamped !== $position) ? (' (requested ' . $position . ' clamped to ' . $clamped . ')') : '';
    return ['ok' => true, 'result' => ['order' => $ordered, 'position' => $clamped], 'message' => 'Moved ' . ai_widget_label($file) . ' to position ' . $clamped . $note];
}


function ai_action_remove_dashboard_widget(PDO $pdo, array $args, int $userId): array {
    $file = trim((string)($args['widget_file'] ?? ''));
    if ($file === '') return ['ok' => false, 'message' => 'widget_file is required'];
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM user_widget_layouts WHERE user_id = ? AND widget_file = ?");
    $cntStmt->execute([$userId, $file]);
    if ((int)$cntStmt->fetchColumn() === 0) {
        return ['ok' => false, 'message' => ai_widget_label($file) . ' is not on your dashboard'];
    }
    $del = $pdo->prepare("DELETE FROM user_widget_layouts WHERE user_id = ? AND widget_file = ?");
    $del->execute([$userId, $file]);
    $remStmt = $pdo->prepare("SELECT COUNT(*) FROM user_widget_layouts WHERE user_id = ?");
    $remStmt->execute([$userId]);
    $remaining = (int)$remStmt->fetchColumn();
    return ['ok' => true, 'result' => ['remaining' => $remaining], 'message' => 'Removed ' . ai_widget_label($file) . ' from your dashboard (' . $remaining . ' left)'];
}


function ai_action_reset_dashboard_layout(PDO $pdo, array $args, int $userId): array {
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM user_widget_layouts WHERE user_id = ?");
    $cntStmt->execute([$userId]);
    $n = (int)$cntStmt->fetchColumn();
    $del = $pdo->prepare("DELETE FROM user_widget_layouts WHERE user_id = ?");
    $del->execute([$userId]);
    return ['ok' => true, 'result' => ['removed' => $n], 'message' => 'Removed ' . $n . ' widget(s). Default widgets will be restored next time you open the dashboard.'];
}
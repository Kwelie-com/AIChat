<?php
if (!defined('CONFIG_LOADED')) {
    require_once(__DIR__ . '/../config.php');
}

$moduleManifestPath = __DIR__ . '/module.json';
$moduleConfigPath   = __DIR__ . '/config.php';

if (!file_exists($moduleManifestPath)) die("Module manifest file not found for AI Chat module.");
if (!file_exists($moduleConfigPath))   die("Module config file not found. Please activate through the Module Manager UI.");

$manifest   = json_decode(file_get_contents($moduleManifestPath), true);
$aiConfig   = require($moduleConfigPath);
$moduleName = $manifest['name'] ?? 'AI Chat';
$modulePath = basename(__DIR__);

try {
    if (!isset($pdo) || !$pdo instanceof PDO) {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
} catch (PDOException $e) {
    die("Database Connection Failed in AI Chat init: " . $e->getMessage());
}

$stmt = $pdo->prepare("SELECT * FROM modules WHERE path = :path");
$stmt->execute([':path' => $modulePath]);
if ($stmt->fetch(PDO::FETCH_ASSOC)) {
    die("Module '$moduleName' is already installed.\n");
}

function copy_recursive_aichat($src, $dst) {
    if (is_dir($src)) {
        if (!is_dir($dst)) mkdir($dst, 0777, true);
        foreach (scandir($src) as $f) {
            if ($f != "." && $f != "..") copy_recursive_aichat("$src/$f", "$dst/$f");
        }
    } elseif (file_exists($src)) {
        copy($src, $dst);
    }
}

$pdo->beginTransaction();
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_conversations (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, title TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        is_deleted INTEGER DEFAULT 0,
        summary TEXT, summary_watermark_id INTEGER, compaction_count INTEGER DEFAULT 0,
        FOREIGN KEY (user_id) REFERENCES users(id)
    );");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT, conversation_id INTEGER NOT NULL,
        role TEXT NOT NULL CHECK(role IN ('system','user','assistant','tool')),
        content TEXT, tool_call_id TEXT, tool_name TEXT, tool_calls_json TEXT, thinking TEXT,
        tokens INTEGER DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id)
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_messages_conv ON ai_messages(conversation_id);");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_pending_actions (
        id INTEGER PRIMARY KEY AUTOINCREMENT, conversation_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
        action_name TEXT NOT NULL, args_json TEXT NOT NULL, required_role TEXT NOT NULL, tool_call_id TEXT,
        image_ref TEXT,
        status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','confirmed','cancelled','expired','executed')),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, resolved_at DATETIME,
        FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id), FOREIGN KEY (user_id) REFERENCES users(id)
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_pending_user ON ai_pending_actions(user_id, status);");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_action_audit (
        id INTEGER PRIMARY KEY AUTOINCREMENT, conversation_id INTEGER NOT NULL, message_id INTEGER,
        user_id INTEGER NOT NULL, action_name TEXT NOT NULL, args_json TEXT, result_json TEXT,
        role_ok INTEGER DEFAULT 1, schema_ok INTEGER DEFAULT 1, executed INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id), FOREIGN KEY (user_id) REFERENCES users(id)
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_audit_conv ON ai_action_audit(conversation_id);");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_rate_windows (
        user_id INTEGER NOT NULL, window_minute INTEGER NOT NULL,
        request_count INTEGER DEFAULT 0, token_count INTEGER DEFAULT 0,
        PRIMARY KEY (user_id, window_minute)
    );");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_message_images (
        id INTEGER PRIMARY KEY AUTOINCREMENT, message_id INTEGER DEFAULT NULL,
        sort_order INTEGER DEFAULT 0, stored_path TEXT NOT NULL, filename TEXT, mime TEXT NOT NULL,
        size_bytes INTEGER DEFAULT 0, sha256 TEXT NOT NULL, thumb_path TEXT, image_ref TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (message_id) REFERENCES ai_messages(id)
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_msg_images_msg ON ai_message_images(message_id);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_msg_images_ref ON ai_message_images(image_ref);");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_message_files (
        id INTEGER PRIMARY KEY AUTOINCREMENT, message_id INTEGER DEFAULT NULL,
        sort_order INTEGER DEFAULT 0, stored_path TEXT NOT NULL, filename TEXT, mime TEXT NOT NULL,
        size_bytes INTEGER DEFAULT 0, sha256 TEXT NOT NULL, kind TEXT NOT NULL,
        text_content TEXT, page_count INTEGER DEFAULT 0, file_ref TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (message_id) REFERENCES ai_messages(id)
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_msg_files_msg ON ai_message_files(message_id);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_msg_files_ref ON ai_message_files(file_ref);");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_active_turns (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
        conversation_id INTEGER NOT NULL, started_at INTEGER NOT NULL
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ai_active_turns_user ON ai_active_turns(user_id);");

    $stmt = $pdo->prepare("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role) VALUES (:name, :url, :parent_id, :order_num, :is_dropdown, :is_visible, :is_system, :required_role)");

    $helpStmt = $pdo->prepare("SELECT id FROM menu_items WHERE name = 'Help' AND parent_id IS NULL");
    $helpStmt->execute();
    $helpParentId = $helpStmt->fetchColumn();
    if ($helpParentId) {
        $stmt->execute([
            ':name' => 'AI Chat Module', ':url' => '#help-aichat',
            ':parent_id' => $helpParentId, ':order_num' => 10,
            ':is_dropdown' => 0, ':is_visible' => 1, ':is_system' => 0,
            ':required_role' => 'ai_chat'
        ]);
    }

    $rolesToAdd = ['ai_chat', 'ai_admin'];
    $stmtRole = $pdo->prepare("INSERT OR IGNORE INTO roles (name, is_system) VALUES (?, 0)");
    foreach ($rolesToAdd as $roleName) {
        $stmtRole->execute([$roleName]);
    }

    $stmtModule = $pdo->prepare("INSERT INTO modules (name, path, is_active) VALUES (:name, :path, 1)");
    $stmtModule->execute([':name' => $moduleName, ':path' => $modulePath]);
    $moduleId = $pdo->lastInsertId();

    require_once(CORE_PATH . 'users.php');
    stampRoleModuleId($pdo, (int)$moduleId, $rolesToAdd);

    $moduleFiles = ['ai_chat.php', 'ai_settings.php', 'ai_image.php', 'ai_file.php'];
    foreach ($moduleFiles as $file) {
        if (!copy(__DIR__ . '/' . $file, PUBLIC_PATH . $file)) {
            throw new Exception("Failed to copy $file to public/.");
        }
    }

    if (!is_dir(PUBLIC_PATH . 'js')) @mkdir(PUBLIC_PATH . 'js', 0775, true);
    if (!is_dir(PUBLIC_PATH . 'css')) @mkdir(PUBLIC_PATH . 'css', 0775, true);
    if (!copy(__DIR__ . '/assets/ai_chat_fab.js', PUBLIC_PATH . 'js/ai_chat_fab.js')) {
        throw new Exception("Failed to copy ai_chat_fab.js to public/js/.");
    }
    if (!copy(__DIR__ . '/assets/ai_chat_fab.css', PUBLIC_PATH . 'css/ai_chat_fab.css')) {
        throw new Exception("Failed to copy ai_chat_fab.css to public/css/.");
    }

    foreach (['marked.umd.js', 'purify.min.js'] as $lib) {
        if (!copy(__DIR__ . '/assets/' . $lib, PUBLIC_PATH . 'js/' . $lib)) {
            throw new Exception("Failed to copy $lib to public/js/.");
        }
    }
    if (!copy(__DIR__ . '/assets/ai_chat_render.js', PUBLIC_PATH . 'js/ai_chat_render.js')) {
        throw new Exception("Failed to copy ai_chat_render.js to public/js/.");
    }

    if (is_dir(__DIR__ . '/help')) {
        copy_recursive_aichat(__DIR__ . '/help', PUBLIC_PATH . 'help/aichat');
    }

    $pdo->commit();
    echo "Module '$moduleName' installed successfully (module_id=$moduleId, 8 tables, FAB + markdown assets + pages copied).\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die("Error during installation: " . $e->getMessage() . "\n");
}
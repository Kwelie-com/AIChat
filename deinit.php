<?php
if (!defined('CONFIG_LOADED')) {
    require_once(__DIR__ . '/../config.php');
}
global $pdo;
if (!isset($pdo) || !$pdo instanceof PDO) {
    try {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        die("FATAL ERROR: Database Connection Failed during AI Chat deinit: " . $e->getMessage() . "\n");
    }
}

$keepData   = isset($_REQUEST['keep_data']) ? (bool)$_REQUEST['keep_data'] : true;
$modulePath = basename(__DIR__);
echo "Deinitializing module at path: $modulePath (keep_data=" . ($keepData ? 'ON' : 'OFF') . ")...\n";

$stmtModule = $pdo->prepare("SELECT id FROM modules WHERE path = ?");
$stmtModule->execute([$modulePath]);
$module   = $stmtModule->fetch(PDO::FETCH_ASSOC);
$moduleId = $module ? (int)$module['id'] : 0;

try {
    $pdo->beginTransaction();

    $stmtParent = $pdo->prepare("SELECT id FROM menu_items WHERE name = 'AI Chat' AND parent_id IS NULL");
    $stmtParent->execute();
    $parentMenu = $stmtParent->fetch(PDO::FETCH_ASSOC);
    if ($parentMenu) {
        $pdo->prepare("DELETE FROM menu_items WHERE parent_id = ?")->execute([$parentMenu['id']]);
        $pdo->prepare("DELETE FROM menu_items WHERE id = ?")->execute([$parentMenu['id']]);
        echo "INFO: Deleted AI Chat menu items.\n";
    }

    $pdo->exec("DELETE FROM menu_items WHERE name = 'AI Chat Module'");
    echo "INFO: Deleted AI Chat help menu item.\n";

    $rolesToRemove = ['ai_chat', 'ai_admin'];
    $placeholders  = rtrim(str_repeat('?,', count($rolesToRemove)), ',');
    $pdo->prepare("DELETE FROM roles WHERE name IN ($placeholders) AND is_system = 0")->execute($rolesToRemove);
    echo "INFO: Deleted AI Chat roles.\n";

    $pdo->prepare("DELETE FROM modules WHERE path = ?")->execute([$modulePath]);
    echo "INFO: Deleted module record from database.\n";

    $pdo->commit();
    echo "SUCCESS: Metadata cleanup committed.\n";
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("Error during metadata cleanup: " . $e->getMessage() . "\n");
}

function rrmdir_aichat($dir) {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {
        if ($file->isDir()) @rmdir($file->getRealPath());
        else @unlink($file->getRealPath());
    }
    @rmdir($dir);
}

$moduleFiles = ['ai_chat.php', 'ai_settings.php', 'ai_image.php', 'ai_file.php'];
foreach ($moduleFiles as $file) {
    if (file_exists(PUBLIC_PATH . $file)) @unlink(PUBLIC_PATH . $file);
}
echo "INFO: Cleaned up public-facing page files.\n";

if (file_exists(PUBLIC_PATH . 'js/ai_chat_fab.js')) @unlink(PUBLIC_PATH . 'js/ai_chat_fab.js');
if (file_exists(PUBLIC_PATH . 'css/ai_chat_fab.css')) @unlink(PUBLIC_PATH . 'css/ai_chat_fab.css');
foreach (['marked.umd.js', 'purify.min.js', 'ai_chat_render.js'] as $lib) {
    if (file_exists(PUBLIC_PATH . 'js/' . $lib)) @unlink(PUBLIC_PATH . 'js/' . $lib);
}
echo "INFO: Deleted FAB assets + markdown stack (public/js/ai_chat_fab.js, public/css/ai_chat_fab.css, marked.umd.js, purify.min.js, ai_chat_render.js).\n";

rrmdir_aichat(PUBLIC_PATH . 'help/aichat');
echo "INFO: Deleted AI Chat help directory.\n";

if (!$keepData) {
    echo "INFO: keep_data is OFF — dropping AI Chat tables...\n";
    unset($stmtModule, $stmtParent, $module, $parentMenu);
    gc_collect_cycles();
    $pdo->exec("DROP TABLE IF EXISTS ai_action_audit");
    $pdo->exec("DROP TABLE IF EXISTS ai_pending_actions");
    $pdo->exec("DROP TABLE IF EXISTS ai_message_images");
    $pdo->exec("DROP TABLE IF EXISTS ai_messages");
    $pdo->exec("DROP TABLE IF EXISTS ai_conversations");
    $pdo->exec("DROP TABLE IF EXISTS ai_rate_windows");
    $pdo->exec("DROP TABLE IF EXISTS ai_active_turns");
    echo "INFO: Dropped AI Chat tables.\n";
} else {
    echo "INFO: keep_data is ON — AI Chat tables + conversations PRESERVED.\n";
}

echo "AI Chat module deinitialization finished.\n";
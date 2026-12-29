<?php
if (!function_exists('hasRole') || !hasRole('ai_chat')) {
    return;
}

$cssFile = PUBLIC_PATH . 'css/ai_chat_fab.css';
$jsFile = PUBLIC_PATH . 'js/ai_chat_fab.js';
$cssV = is_file($cssFile) ? ('?' . filemtime($cssFile)) : '';
$jsV = is_file($jsFile) ? ('?' . filemtime($jsFile)) : '';

echo '<link rel="stylesheet" href="css/ai_chat_fab.css' . $cssV . '">';
echo '<script src="js/ai_chat_fab.js' . $jsV . '" defer></script>';

echo '<script>window.AI_CHAT_READONLY = ' . (!empty($_SESSION['ai_readonly']) ? 'true' : 'false') . ';</script>';

global $pdo;
$aiCfg = function_exists('saasAiConfig') ? saasAiConfig() : null;
$flag = function (string $policyKey, string $ssKey, bool $default) use ($aiCfg, $pdo): bool {
    if (is_array($aiCfg) && array_key_exists($policyKey, $aiCfg) && !is_array($aiCfg[$policyKey])) {
        return ((string)$aiCfg[$policyKey]) === '1';
    }
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
            $st->execute([$ssKey]);
            $v = $st->fetchColumn();
            if ($v !== false && $v !== null) return ((string)$v) === '1';
        } catch (Throwable $e) { }
    }
    return $default;
};
$visionOn = $flag('ai_vision_enabled', 'ai_ai_vision_enabled', false);
$fileOn = $flag('ai_file_input_enabled', 'ai_ai_file_input_enabled', true);
$tokenUsageOn = $flag('show_token_usage', 'ai_show_token_usage', false);
$toolStepsOn = $flag('show_tool_steps', 'ai_show_tool_steps', false);
echo '<script>window.AI_CHAT_VISION_ENABLED = ' . ($visionOn ? 'true' : 'false') . ';</script>';
echo '<script>window.AI_CHAT_ATTACHMENTS_ENABLED = ' . (($visionOn || $fileOn) ? 'true' : 'false') . ';</script>';
echo '<script>window.AI_CHAT_TOKEN_USAGE_ENABLED = ' . ($tokenUsageOn ? 'true' : 'false') . ';</script>';
echo '<script>window.AI_CHAT_TOOL_STEPS_ENABLED = ' . ($toolStepsOn ? 'true' : 'false') . ';</script>';

$markedFile = PUBLIC_PATH . 'js/marked.umd.js';
$purifyFile = PUBLIC_PATH . 'js/purify.min.js';
$markedV = is_file($markedFile) ? ('?' . filemtime($markedFile)) : '';
$purifyV = is_file($purifyFile) ? ('?' . filemtime($purifyFile)) : '';
if ($markedV !== '') echo '<script src="js/marked.umd.js' . $markedV . '" defer></script>';
if ($purifyV !== '') echo '<script src="js/purify.min.js' . $purifyV . '" defer></script>';
$renderFile = PUBLIC_PATH . 'js/ai_chat_render.js';
$renderV = is_file($renderFile) ? ('?' . filemtime($renderFile)) : '';
if ($renderV !== '') echo '<script src="js/ai_chat_render.js' . $renderV . '" defer></script>';

return null;
<?php
$context['tabs'][] = [
    'key'           => 'aichat',
    'label'         => 'AI Chat',
    'order'         => 20,
    'required_role' => ['ai_admin'],
    'render_file'   => __DIR__ . '/../settings/render.php',
    'handle_file'   => __DIR__ . '/../settings/handle.php',
    'handle_fn'     => 'aichat_settings_handle',
];
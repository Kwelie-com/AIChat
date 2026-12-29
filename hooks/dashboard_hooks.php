<?php

if (!isset($context['widgets']) || !is_array($context['widgets'])) {
    return;
}

$aichat_widgets = [
    [
        'name' => 'AI Assistant',
        'description' => 'A launcher card that opens the AI Chat assistant drawer.',
        'file' => 'private/modules/AIChat/widgets/ai_assistant_widget.php',
        'required_role' => 'ai_chat'
    ]
];

foreach ($aichat_widgets as $widget) {
    $context['widgets'][] = $widget;
}
<?php
require_once dirname(__DIR__) . '/ai_core.php';

foreach (ai_core_action_definitions() as $def) {
    $context['actions'][] = $def;
}
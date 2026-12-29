<?php
/**
 * Widget Name: AI Assistant
 * Description: A launcher card that opens the AI Chat assistant drawer.
 * Required Role: ai_chat
 */

if (!defined('CORE_PATH')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}
?>
<div class="ai-chat-launcher">
    <div class="ai-chat-launcher-icon">AI</div>
    <div class="ai-chat-launcher-text">
        <div class="ai-chat-launcher-title">AI Assistant</div>
        <div class="ai-chat-launcher-desc">Ask about your books, post entries, and manage accounts &amp; modules.</div>
    </div>
    <button type="button" class="button button-sm" data-ai-chat-launcher>Open AI Chat</button>
</div>
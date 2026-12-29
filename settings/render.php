<?php
require_once __DIR__ . '/../ai_core.php';

ai_ensure_schema($pdo);

$aiCfg = saasAiConfig();
$managed = is_array($aiCfg) && !empty($aiCfg['managed']);

$v = function ($key, $default) use ($pdo) { return ai_setting($pdo, $key, $default); };
$cfg = ai_config_defaults();
$provider = $v('provider', $cfg['provider'] ?? 'ollama');
$endpoint = $v('endpoint', $cfg['endpoint'] ?? 'http://localhost:11434');
$model = $v('model', $cfg['model'] ?? '');
$apiKey = $v('api_key', $cfg['api_key'] ?? '');
$timeout = (int)$v('timeout', $cfg['timeout'] ?? 30);
$numCtx = (int)$v('num_ctx', $cfg['num_ctx'] ?? 32768);
$maxTurns = (int)$v('max_turns', $cfg['max_turns'] ?? 8);
$rateLimit = (int)$v('rate_limit_per_min', $cfg['rate_limit_per_min'] ?? 20);
$maxConcurrentTurns = (int)$v('max_concurrent_turns', $cfg['max_concurrent_turns'] ?? 1);
$tokenBudget = (int)$v('token_budget', $cfg['token_budget'] ?? 24000);
$compactionThreshold = (int)$v('compaction_threshold', $cfg['compaction_threshold'] ?? 75);
$maxOutputTokens = (int)$v('max_output_tokens', $cfg['max_output_tokens'] ?? 0);
$writesEnabled = $v('ai_writes_enabled', $cfg['ai_writes_enabled'] ?? '0') === '1';
$visionEnabled = $v('ai_vision_enabled', $cfg['ai_vision_enabled'] ?? '0') === '1';
$fileInputEnabled = $v('ai_file_input_enabled', $cfg['ai_file_input_enabled'] ?? '1') === '1';
$noThinking = $v('ai_no_thinking', $cfg['ai_no_thinking'] ?? '0') === '1';
$planGate = $v('plan_completion_gate', $cfg['plan_completion_gate'] ?? '0') === '1';
$planBatch = $v('ai_plan_batch_confirm', $cfg['ai_plan_batch_confirm'] ?? '0') === '1';
$wsProvider = $v('ai_web_search_provider', $cfg['ai_web_search_provider'] ?? 'off');
$wsEndpoint = $v('ai_web_search_endpoint', $cfg['ai_web_search_endpoint'] ?? '');
$wsApiKey = $v('ai_web_search_api_key', $cfg['ai_web_search_api_key'] ?? '');
$systemPrompt = (string)$v('system_prompt', '');
$refusalsEnabled = $v('ai_refusals_enabled', $cfg['ai_refusals_enabled'] ?? '1') === '1';
$showTokenUsage = $v('show_token_usage', $cfg['show_token_usage'] ?? '0') === '1';
$showToolSteps = $v('show_tool_steps', $cfg['show_tool_steps'] ?? '0') === '1';
?>
<style>
#ai-settings-form textarea {
    width: 100%;
    box-sizing: border-box;
}
</style>

<section>
    <h2>AI Chat</h2>
    <p style="color:var(--color-muted);font-size:13px;margin-bottom:14px;">
        The default backend is a local <strong>Ollama</strong> instance (no API key needed). The
        <strong>OpenAI-compatible cloud</strong> provider (Kimi K2.6 / Moonshot) gives best-in-class
        receipt + document-layout vision reading; it is <strong>opt-in</strong> — pick it, set the endpoint
        (<code>https://api.moonshot.cn/v1</code> by default), your Moonshot API key, and a model such as
        <code>kimi-k2.6</code>. <strong>Note:</strong> a cloud provider sends any attached images to that
        provider&rsquo;s servers, so enable it only when that data egress is acceptable.
    </p>

    <?php if ($managed): ?>
    <div style="background:var(--color-bg-alt,#f5f5f5);border:1px solid var(--color-border,#ddd);border-left:4px solid var(--color-info,#2196f3);border-radius:6px;padding:12px 14px;margin-bottom:16px;font-size:13px;">
        <strong>AI settings are managed by KWELIE.</strong> Your plan&rsquo;s AI provider, model, and token
        allowance are configured centrally and cannot be changed here. The values below are read-only.
        To change them, contact KWELIE support.
    </div>
    <?php endif; ?>

    <div class="form-container" style="max-width:640px;">
        <form method="post" id="ai-settings-form">
            <fieldset <?php echo $managed ? 'disabled' : ''; ?> style="border:0;padding:0;margin:0;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tab" value="aichat">
            <input type="hidden" name="action" value="save">

            <div class="form-group">
                <label for="provider">Provider</label>
                <select name="provider" id="provider" class="form-control">
                    <?php foreach (['ollama' => 'Ollama (local, default)', 'tabbyapi' => 'TabbyAPI / ExLlamaV3 (local, OpenAI-compatible)', 'mock' => 'Mock (test suite)', 'openai' => 'OpenAI-compatible cloud (Kimi K2.6 / Moonshot)', 'anthropic' => 'Anthropic (not wired)'] as $key => $label): ?>
                        <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $provider === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    <strong>TabbyAPI / ExLlamaV3</strong> serves a local Qwen3 model (e.g. <code>Qwen3.8-27B</code>) through an OpenAI-compatible API on <code>http://localhost:5000/v1</code> — no API key, and thinking is disabled automatically (a Qwen3 thinking model otherwise leaks its chain-of-thought into the reply). Selecting it pre-fills the endpoint + model below; adjust if your server runs elsewhere.
                </p>
            </div>

            <div class="form-group">
                <label for="endpoint">Endpoint</label>
                <input type="text" name="endpoint" id="endpoint" class="form-control" value="<?php echo htmlspecialchars($endpoint); ?>" placeholder="http://localhost:11434">
            </div>

            <div class="form-group">
                <label for="model">Model</label>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <select name="model" id="model" class="form-control" style="flex:1;min-width:200px;">
                        <?php if ($model !== ''): ?>
                            <option value="<?php echo htmlspecialchars($model); ?>" selected><?php echo htmlspecialchars($model); ?></option>
                        <?php else: ?>
                            <option value="" selected>— select after Refresh —</option>
                        <?php endif; ?>
                        <option value="__other__">Other (type below)</option>
                    </select>
                    <button type="button" class="button" id="ai-model-refresh" style="white-space:nowrap;">Refresh list</button>
                </div>
                <input type="text" id="model_manual" class="form-control" placeholder="Type a model name not in the list (e.g. qwen2.5:7b)" style="display:none;margin-top:6px;" autocomplete="off">
                <span id="ai-model-note" style="font-size:13px;"></span>
            </div>

            <div class="form-group">
                <label for="api_key">API key <span style="font-weight:normal;color:var(--color-muted);">(Ollama needs none. For the OpenAI-compatible / Kimi provider use your Moonshot API key, OR an env-var name like MOONSHOT_API_KEY / KIMI_API_KEY.)</span></label>
                <input type="text" name="api_key" id="api_key" class="form-control" value="<?php echo htmlspecialchars($apiKey); ?>" autocomplete="off">
            </div>

            <div class="form-group" style="display:flex;gap:16px;flex-wrap:wrap;">
                <div>
                    <label for="timeout">Timeout (s)</label>
                    <input type="number" name="timeout" id="timeout" class="form-control" value="<?php echo (int)$timeout; ?>" min="5" max="180" style="width:90px;">
                </div>
                <div>
                    <label for="max_turns">Max turns</label>
                    <input type="number" name="max_turns" id="max_turns" class="form-control" value="<?php echo (int)$maxTurns; ?>" min="1" max="30" style="width:90px;">
                </div>
                <div>
                    <label for="rate_limit_per_min">Rate limit/min</label>
                    <input type="number" name="rate_limit_per_min" id="rate_limit_per_min" class="form-control" value="<?php echo (int)$rateLimit; ?>" min="0" max="200" style="width:90px;">
                </div>
                <div>
                    <label for="max_concurrent_turns">Max concurrent chats</label>
                    <input type="number" name="max_concurrent_turns" id="max_concurrent_turns" class="form-control" value="<?php echo (int)$maxConcurrentTurns; ?>" min="0" max="10" style="width:90px;" title="How many AI chats one user may have generating at the same time (across tabs/pages). Each in-flight chat holds a PHP worker for the whole generation, so a high number lets one user starve everyone else. 1 = one chat at a time (default); 0 = unlimited.">
                </div>
                <div>
                    <label for="token_budget">Token budget</label>
                    <input type="number" name="token_budget" id="token_budget" class="form-control" value="<?php echo (int)$tokenBudget; ?>" min="1000" max="200000" style="width:120px;" title="Soft cap on the conversation context sent to the model. Auto-raised to the context window (num_ctx - 4096) when too small to hold the system prompt + history, so the AI keeps conversation context between turns.">
                </div>
                <div>
                    <label for="compaction_threshold">Compact at (%)</label>
                    <input type="number" name="compaction_threshold" id="compaction_threshold" class="form-control" value="<?php echo (int)$compactionThreshold; ?>" min="50" max="95" step="5" style="width:90px;" title="When the conversation exceeds this % of the token budget, the AI compacts it (summarizes the oldest turns) to make room. Higher = keeps more raw history before compacting; lower = compacts earlier. Default 75.">
                </div>
                <div>
                    <label for="num_ctx">Context window</label>
                    <input type="number" name="num_ctx" id="num_ctx" class="form-control" value="<?php echo (int)$numCtx; ?>" min="4096" max="262144" step="4096" style="width:120px;" title="The context window the server allocates per turn (Ollama num_ctx; for TabbyAPI/OpenAI it bounds the client-side token budget — the server's own window is set in its config).">
                </div>
                <div>
                    <label for="max_output_tokens">Max output tokens</label>
                    <input type="number" name="max_output_tokens" id="max_output_tokens" class="form-control" value="<?php echo (int)$maxOutputTokens; ?>" min="0" max="131072" step="256" style="width:120px;" title="Hard cap on the model's reply length per turn (0 = no cap). Bounds runaway generation and saves tokens/time; raise it if a long answer gets cut off.">
                </div>
            </div>
            <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                Token budget is auto-raised to the context window (num_ctx &minus; 4096) when it is too small to hold the system prompt plus a little history &mdash; the system prompt alone (the chart of accounts plus every action the AI can take) is roughly 11K tokens, so a budget below that would drop all prior conversation each turn and the AI would &ldquo;lose context&rdquo;. Raising the context window (num_ctx) gives the AI more room.
            </p>

            <div class="form-group">
                <label><input type="checkbox" name="ai_writes_enabled" value="1" <?php echo $writesEnabled ? 'checked' : ''; ?>> Enable write actions (destructive — confirmation cards, Wave 3)</label>
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="ai_vision_enabled" value="1" <?php echo $visionEnabled ? 'checked' : ''; ?>> Enable image input (attach photos to a message; a vision model reads them)</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON, a paperclip button in the composer lets you attach up to 4 images per message (jpg/png/gif/webp, &le;10&nbsp;MB each; auto-downscaled, sha256-deduplicated, stored outside the web root) and a <em>vision-capable</em> model sees them inline &mdash; the foundation for receipt reading (Receipt Scanner) and document-layout generation. Off by default; needs a vision model (a vision Ollama build, or the OpenAI-compatible cloud provider with a vision model) &mdash; a text-only model ignores images. A cloud provider sends attached images to that provider&rsquo;s servers, so enable it only when that data egress is acceptable.
                </p>
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="ai_file_input_enabled" value="1" <?php echo $fileInputEnabled ? 'checked' : ''; ?>> Enable document input (attach PDF / text / CSV / JSON files to a message)</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON, the same paperclip button also accepts documents (pdf/txt/md/csv/tsv/json/xml/log, &le;10&nbsp;MB each, up to 4 per message). PDFs with a text layer are read via <code>pdftotext</code>; scanned PDFs are rendered to page images for a vision model; text files are injected verbatim. Documents need <em>no</em> vision model (the text path) &mdash; only scanned-PDF rendering does. Stored outside the web root, sha256-deduplicated. On by default.
                </p>
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="ai_no_thinking" value="1" <?php echo $noThinking ? 'checked' : ''; ?>> Disable thinking (Qwen3-style models via exllamav3/tabbyAPI)</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON, the OpenAI-compatible client sends <code>enable_thinking=false</code> in the request. Needed for Qwen3 thinking models served by exllamav3/tabbyAPI, which otherwise embed their chain-of-thought in the reply (delimited by think tags) and pollute every answer. Off by default; non-thinking providers (Kimi/Moonshot, etc.) ignore the param, so this only matters for local Qwen3 servers.
                </p>
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="plan_completion_gate" value="1" <?php echo $planGate ? 'checked' : ''; ?>> Completion gate — keep the AI going on multi-step tasks</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON, if the AI declares a todo list (update_plan) for a multi-step request and then tries to stop before every step is done, it is nudged to continue (up to 3 times) instead of finishing early. Recommended ON &mdash; this is the fix for the AI stopping halfway through a task like &ldquo;create an account and add 5 transactions&rdquo;. Off by default.
                </p>
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="ai_plan_batch_confirm" value="1" <?php echo $planBatch ? 'checked' : ''; ?>> Batch confirm &mdash; approve several related writes on one card</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON, the AI may propose a batch of related writes (e.g. the 5 monthly transactions) on a single confirmation card; approving it runs them in order with no further prompts (each step&rsquo;s arguments are frozen, a failing step halts the plan, and a stale target refuses the whole plan upfront). Off by default &mdash; most users prefer to confirm each write individually.
                </p>
            </div>

            <div class="form-group">
                <label>Web search <span style="color:var(--color-muted);font-weight:normal;font-size:12px;">(Phase 7 — let the AI look up current tax law / regulation)</span></label>
                <select name="ai_web_search_provider" class="form-control" style="width:auto;">
                    <?php
                    $wsOpts = ['off' => 'Off (disabled — the AI cannot search the web)', 'duckduckgo' => 'DuckDuckGo (no API key; HTML scrape)', 'searxng' => 'SearXNG (self-hosted; needs endpoint below)', 'brave' => 'Brave Search API (needs API key below)'];
                    foreach ($wsOpts as $val => $lbl) {
                        echo '<option value="' . htmlspecialchars($val) . '"' . ($wsProvider === $val ? ' selected' : '') . '>' . htmlspecialchars($lbl) . '</option>';
                    }
                    ?>
                </select>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When enabled, the AI gets a read-only <code>web_search</code> tool it calls to answer current-fact questions (tax thresholds, rate changes, regulations). It summarizes results and cites the source URL. Off-by-default — the model never sees the tool unless you turn it on.
                </p>
            </div>

            <div class="form-group">
                <label for="ai_web_search_endpoint">SearXNG endpoint</label>
                <input type="text" name="ai_web_search_endpoint" id="ai_web_search_endpoint" class="form-control" value="<?php echo htmlspecialchars($wsEndpoint); ?>" placeholder="http://localhost:8888 (only used when provider = SearXNG)">
            </div>

            <div class="form-group">
                <label for="ai_web_search_api_key">Brave Search API key</label>
                <input type="password" name="ai_web_search_api_key" id="ai_web_search_api_key" class="form-control" value="<?php echo htmlspecialchars($wsApiKey); ?>" placeholder="only used when provider = Brave" autocomplete="off">
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="show_token_usage" value="1" <?php echo $showTokenUsage ? 'checked' : ''; ?>> Show token usage in the chat drawer</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON, a small readout below the chat box (visible in both the collapsed and expanded views) shows the current conversation&rsquo;s estimated tokens over the context window &mdash; e.g. <code>43576/212992 (Context window)</code> &mdash; so you can see how close the chat is to the model&rsquo;s context limit before compaction kicks in. On a SaaS plan it also shows your cumulative AI tokens used against the plan allowance &mdash; e.g. <code>108,166/500,000 (Plan)</code> &mdash; the same total shown in your client area. The context figure is a rough estimate (~3 chars/token), for the UI only. Off by default.
                </p>
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="show_tool_steps" value="1" <?php echo $showToolSteps ? 'checked' : ''; ?>> Show tool steps in the chat drawer</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON, the AI&rsquo;s tool-step cards (each action it takes, e.g. &ldquo;list_accounts&rdquo;, &ldquo;create_journal&rdquo;) are shown in the chat. When OFF (default), they are hidden so the generated text stays readable during a long tool-call run. Off by default.
                </p>
            </div>

            <div class="form-group">
                <label><input type="checkbox" name="ai_refusals_enabled" value="1" <?php echo $refusalsEnabled ? 'checked' : ''; ?>> Off-topic refusal guardrail — keep the AI on accounting topics</label>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    When ON (default), the assistant is confined to your KWELIE books and refuses out-of-scope requests (homework, coding, general chat) with one sentence, which is audit-logged; if it false-refuses an in-scope request right after calling a tool, the engine detects that and re-prompts it once. When OFF, the assistant helps with anything you ask and never refuses as &ldquo;out of scope&rdquo; &mdash; turn this OFF only if the guardrail is causing false refusals you can&rsquo;t otherwise resolve. Your custom instructions below still apply either way.
                </p>
            </div>

            <div class="form-group">
                <label for="system_prompt">Custom system instructions <span style="color:var(--color-muted);font-weight:normal;font-size:12px;">(optional — appended to the AI's built-in system prompt)</span></label>
                <textarea name="system_prompt" id="system_prompt" rows="6" class="form-control" placeholder="e.g. Always confirm the VAT rate as a percentage before creating it. Refer to the company as &quot;Acme Ltd&quot;." style="font-family:monospace;"><?php echo htmlspecialchars($systemPrompt); ?></textarea>
                <p style="color:var(--color-muted);font-size:12px;margin-top:4px;">
                    This text is <strong>appended</strong> to the AI's built-in system prompt (its scope, accounting rules, chart of accounts, and available actions) — it <em>augments</em>, it does not replace them. Use it for firm-specific guidance (tone, naming, confirmation preferences). Leave blank for none. The built-in prompt also already instructs the AI to ask you for any missing information rather than guessing.
                </p>
            </div>

            <div class="form-group" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <button type="submit" class="button">Save settings</button>
                <button type="button" class="button" id="ai-test-btn">Test connection</button>
                <button type="button" class="button" id="ai-sysprompt-btn">View system prompt</button>
                <span id="ai-test-result" style="font-size:13px;"></span>
            </div>
            <div id="ai-sysprompt-wrap" style="display:none;margin-top:12px;">
                <p style="color:var(--color-muted);font-size:12px;margin-bottom:6px;">
                    The exact system prompt sent to the model this turn (built-in grounding + your live chart of accounts + every available action + the current plan + your custom instructions above). <span id="ai-sysprompt-tokens"></span>
                </p>
                <pre id="ai-sysprompt" style="background:var(--color-bg-alt,#f5f5f5);border:1px solid var(--color-border,#ddd);border-radius:6px;padding:12px;font-size:12px;line-height:1.5;max-height:480px;overflow:auto;white-space:pre-wrap;word-break:break-word;"></pre>
            </div>
            </fieldset>
        </form>
    </div>
</section>

<script>
function aiFetchModels(label, noteEl, okCb) {
    if (noteEl) { noteEl.textContent = label; noteEl.style.color = 'var(--color-muted)'; }
    var fd = new FormData();
    fd.append('endpoint', document.getElementById('endpoint').value);
    fd.append('provider', document.getElementById('provider').value);
    fd.append('api_key', document.getElementById('api_key').value);
    fd.append('csrf_token', window.CSRF_TOKEN || '');
    fetch('ai_settings.php?ajax=test', {
        method: 'POST', body: fd,
        headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' }
    }).then(function (r) { return r.json(); }).then(function (d) {
        if (noteEl) {
            noteEl.textContent = d.message || (d.ok ? 'Connected.' : 'Failed.');
            noteEl.style.color = d.ok ? 'var(--color-success)' : 'var(--color-danger)';
        }
        if (okCb) okCb(d);
    }).catch(function () {
        if (noteEl) { noteEl.textContent = 'Network error.'; noteEl.style.color = 'var(--color-danger)'; }
    });
}

document.getElementById('ai-test-btn').addEventListener('click', function () {
    aiFetchModels('Testing…', document.getElementById('ai-test-result'));
});

document.getElementById('ai-sysprompt-btn').addEventListener('click', function () {
    var wrap = document.getElementById('ai-sysprompt-wrap');
    var pre = document.getElementById('ai-sysprompt');
    var tok = document.getElementById('ai-sysprompt-tokens');
    if (wrap.style.display !== 'none') { wrap.style.display = 'none'; return; }
    wrap.style.display = '';
    pre.textContent = 'Loading…';
    tok.textContent = '';
    fetch('ai_chat.php?ajax=system_prompt', { headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            pre.textContent = d.prompt || '(empty)';
            tok.textContent = d.tokens ? '≈ ' + d.tokens + ' tokens.' : '';
        })
        .catch(function () { pre.textContent = 'Failed to load the system prompt.'; });
});

var AI_PROVIDER_DEFAULTS = <?php echo json_encode(array_map(function ($pd) { return ['endpoint' => $pd['endpoint'], 'model' => $pd['model']]; }, $cfg['provider_defaults'] ?? []), JSON_UNESCAPED_SLASHES); ?>;

(function () {
    var sel = document.getElementById('model');
    var man = document.getElementById('model_manual');
    var note = document.getElementById('ai-model-note');
    function syncManual() {
        var show = sel.value === '__other__';
        man.style.display = show ? '' : 'none';
        if (show) man.focus();
    }
    function populate(d) {
        if (!d || !d.ok || !Array.isArray(d.models) || d.models.length === 0) return false;
        var cur = sel.value;
        sel.innerHTML = '';
        var seen = {};
        d.models.forEach(function (m) { seen[m] = true; var o = document.createElement('option'); o.value = m; o.textContent = m; sel.appendChild(o); });
        if (cur && cur !== '__other__' && !seen[cur]) { var co = document.createElement('option'); co.value = cur; co.textContent = cur + ' (current)'; sel.appendChild(co); }
        var other = document.createElement('option'); other.value = '__other__'; other.textContent = 'Other (type below)'; sel.appendChild(other);
        sel.value = (cur && cur !== '__other__' && (seen[cur] || cur !== '')) ? cur : d.models[0];
        syncManual();
        return true;
    }
    document.getElementById('ai-model-refresh').addEventListener('click', function () {
        aiFetchModels('Refreshing…', note, populate);
    });
    sel.addEventListener('change', syncManual);
    document.getElementById('provider').addEventListener('change', function () {
        var d = AI_PROVIDER_DEFAULTS[this.value];
        if (!d) return;
        document.getElementById('endpoint').value = d.endpoint;
        if (d.model === '') {
            sel.value = '';
        } else {
            var found = false;
            for (var i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === d.model) { sel.selectedIndex = i; found = true; break; }
            }
            if (!found) { sel.value = '__other__'; man.value = d.model; }
        }
        syncManual();
        aiFetchModels('Loading models…', note, populate);
    });
    document.getElementById('ai-settings-form').addEventListener('submit', function () {
        if (sel.value === '__other__' && man.value.trim() !== '') sel.value = man.value.trim();
    });
    aiFetchModels('Loading models…', note, populate);
})();
</script>
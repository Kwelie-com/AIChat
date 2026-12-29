<?php

function ai_web_http_get(string $url, array $headers = [], int $timeout = 20): string|false
{
    if (!function_exists('curl_init')) {
        $ctx = ['http' => ['timeout' => max(5, $timeout), 'method' => 'GET', 'header' => $headers ? implode("\r\n", $headers) : '']];
        return @file_get_contents($url, false, stream_context_create($ctx));
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, max(5, $timeout));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    curl_setopt($ch, CURLOPT_USERAGENT, 'DONNOTEC-AIChat-websearch/1.5 (+accounting)');
    if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code >= 400) return false;
    return $body;
}

function ai_web_result(?string $title, ?string $url, ?string $snippet): array
{
    $t = trim((string)$title);
    $u = trim((string)$url);
    return ['title' => $t !== '' ? $t : '(untitled)', 'url' => $u, 'snippet' => trim((string)$snippet)];
}

function ai_web_unwrap_ddg(string $href): string
{
    if (preg_match('#uddg=([^&]+)#', $href, $u)) return rawurldecode($u[1]);
    return $href;
}

function ai_web_parse_duckduckgo(string $html, string $query, int $max): array
{
    if ($html === '') return ['ok' => false, 'message' => 'DuckDuckGo returned no response.'];
    $out = [];
    if (preg_match_all('#<a[^>]*class="[^"]*result__a[^"]*"[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $href = ai_web_unwrap_ddg(html_entity_decode($row[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $title = trim(strip_tags(html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($title === '' || $href === '') continue;
            $out[] = ai_web_result($title, $href, '');
            if (count($out) >= $max) break;
        }
    }
    if ($out && preg_match_all('#<a[^>]*class="[^"]*result__snippet[^"]*"[^>]*>(.*?)</a>#is', $html, $sn, PREG_SET_ORDER)) {
        for ($i = 0; $i < count($sn) && $i < count($out); $i++) {
            $out[$i]['snippet'] = trim(strip_tags(html_entity_decode($sn[$i][1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
    }
    if (!$out) return ['ok' => false, 'message' => 'DuckDuckGo returned no parseable results (the HTML layout may have changed).'];
    return ['ok' => true, 'results' => $out, 'query' => $query, 'provider' => 'duckduckgo'];
}

function ai_web_parse_searxng(string $jsonBody, string $query, int $max): array
{
    if ($jsonBody === '') return ['ok' => false, 'message' => 'SearXNG returned no response.'];
    $data = json_decode($jsonBody, true);
    if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
        return ['ok' => false, 'message' => 'SearXNG returned no JSON results.'];
    }
    $out = [];
    foreach ($data['results'] as $r) {
        if (!is_array($r)) continue;
        $out[] = ai_web_result($r['title'] ?? null, $r['url'] ?? null, $r['content'] ?? null);
        if (count($out) >= $max) break;
    }
    if (!$out) return ['ok' => false, 'message' => 'SearXNG returned no results.'];
    return ['ok' => true, 'results' => $out, 'query' => $query, 'provider' => 'searxng'];
}

function ai_web_parse_brave(string $jsonBody, string $query, int $max): array
{
    if ($jsonBody === '') return ['ok' => false, 'message' => 'Brave returned no response.'];
    $data = json_decode($jsonBody, true);
    if (!is_array($data) || !isset($data['web']['results']) || !is_array($data['web']['results'])) {
        return ['ok' => false, 'message' => 'Brave returned no JSON results.'];
    }
    $out = [];
    foreach ($data['web']['results'] as $r) {
        if (!is_array($r)) continue;
        $out[] = ai_web_result($r['title'] ?? null, $r['url'] ?? null, $r['description'] ?? null);
        if (count($out) >= $max) break;
    }
    if (!$out) return ['ok' => false, 'message' => 'Brave returned no results.'];
    return ['ok' => true, 'results' => $out, 'query' => $query, 'provider' => 'brave'];
}

function ai_web_search_duckduckgo(string $query, int $max): array
{
    $html = ai_web_http_get('https://html.duckduckgo.com/html/?q=' . rawurlencode($query));
    if ($html === false) return ['ok' => false, 'message' => 'DuckDuckGo search failed (no response / blocked).'];
    return ai_web_parse_duckduckgo($html, $query, $max);
}

function ai_web_search_searxng(string $endpoint, string $query, int $max): array
{
    $base = rtrim($endpoint, '/');
    if ($base === '' || !preg_match('#^https?://#i', $base)) {
        return ['ok' => false, 'message' => 'SearXNG endpoint not configured (set the URL in Settings).'];
    }
    $body = ai_web_http_get($base . '/search?q=' . rawurlencode($query) . '&format=json&pageno=1');
    if ($body === false) return ['ok' => false, 'message' => 'SearXNG search failed (no response). Is the instance running?'];
    return ai_web_parse_searxng($body, $query, $max);
}

function ai_web_search_brave(string $apiKey, string $query, int $max): array
{
    if ($apiKey === '') return ['ok' => false, 'message' => 'Brave Search needs an API key (set it in Settings).'];
    $url = 'https://api.search.brave.com/res/v1/web/search?q=' . rawurlencode($query) . '&count=' . max(1, min(20, $max));
    $body = ai_web_http_get($url, ['Accept: application/json', 'X-Subscription-Token: ' . $apiKey]);
    if ($body === false) return ['ok' => false, 'message' => 'Brave search failed (no response). Check the API key.'];
    return ai_web_parse_brave($body, $query, $max);
}

function ai_action_web_search(PDO $pdo, array $args, int $userId): array
{
    $query = trim((string)($args['query'] ?? ''));
    if ($query === '') return ['ok' => false, 'message' => 'Empty search query.'];
    $max = (int)($args['max_results'] ?? 5);
    if ($max < 1) $max = 5;
    if ($max > 20) $max = 20;

    $provider = (string)ai_setting($pdo, 'ai_web_search_provider', 'off');
    if ($provider === '' || $provider === 'off') {
        return ['ok' => false, 'message' => 'Web search is disabled. Enable it in AI Chat → Settings.'];
    }
    switch ($provider) {
        case 'duckduckgo': return ai_web_search_duckduckgo($query, $max);
        case 'searxng':    return ai_web_search_searxng((string)ai_setting($pdo, 'ai_web_search_endpoint', ''), $query, $max);
        case 'brave':      return ai_web_search_brave((string)ai_setting($pdo, 'ai_web_search_api_key', ''), $query, $max);
        default:           return ['ok' => false, 'message' => "Unknown web search provider '" . $provider . "'. Configure it in Settings."];
    }
}
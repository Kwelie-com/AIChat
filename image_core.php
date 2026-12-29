<?php

function ai_image_data_dir(): string {
    return (defined('DATA_PATH') ? DATA_PATH : __DIR__ . '/data/') . 'ai_images/';
}

function ai_image_config(): array {
    return [
        'allowed_exts'  => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
        'allowed_mimes' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'max_bytes'     => 10 * 1024 * 1024,
        'max_edge'      => 1568,
        'jpeg_quality'  => 85,
        'max_images'    => 4,
    ];
}

function ai_vision_enabled(PDO $pdo): bool {
    return ((string)ai_setting($pdo, 'ai_vision_enabled', '0')) === '1';
}

function ai_validate_image_upload(string $tmpPath, string $origName, int $size): array {
    $cfg = ai_image_config();
    if ($size <= 0) return ['ok' => false, 'err' => 'Empty file.', 'mime' => '', 'ext' => ''];
    if ($size > $cfg['max_bytes']) return ['ok' => false, 'err' => 'Image exceeds the 10 MB limit.', 'mime' => '', 'ext' => ''];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $cfg['allowed_exts'], true)) {
        return ['ok' => false, 'err' => 'File type not allowed (jpg/png/gif/webp).', 'mime' => '', 'ext' => $ext];
    }
    if (!file_exists($tmpPath)) return ['ok' => false, 'err' => 'Upload lost.', 'mime' => '', 'ext' => $ext];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmpPath) : '';
    if ($finfo) finfo_close($finfo);
    if (!in_array($mime, $cfg['allowed_mimes'], true)) {
        return ['ok' => false, 'err' => 'MIME type not allowed.', 'mime' => $mime, 'ext' => $ext];
    }
    if (!@getimagesize($tmpPath)) return ['ok' => false, 'err' => 'Not a real image (getimagesize failed).', 'mime' => $mime, 'ext' => $ext];
    return ['ok' => true, 'err' => '', 'mime' => $mime, 'ext' => $ext];
}

function ai_downscale_to_temp(string $srcPath, string $mime): ?string {
    if (!function_exists('imagecreatetruecolor')) return null;
    switch ($mime) {
        case 'image/jpeg': $src = @imagecreatefromjpeg($srcPath); break;
        case 'image/png':  $src = @imagecreatefrompng($srcPath);  break;
        case 'image/gif':  $src = @imagecreatefromgif($srcPath);  break;
        case 'image/webp': $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false; break;
        default: return null;
    }
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src);
    $cfg = ai_image_config();
    $long = max($w, $h);
    if ($long > $cfg['max_edge']) {
        $scale = $cfg['max_edge'] / $long;
        $newW = (int)round($w * $scale);
        $newH = (int)round($h * $scale);
    } else {
        $newW = $w; $newH = $h;
    }
    $dst = imagecreatetruecolor($newW, $newH);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
    $tmp = tempnam(sys_get_temp_dir(), 'aichat_img_');
    $ok = imagejpeg($dst, $tmp, $cfg['jpeg_quality']);
    imagedestroy($src);
    imagedestroy($dst);
    if (!$ok) { @unlink($tmp); return null; }
    return $tmp;
}

function ai_make_image_thumb(string $srcPath, string $mime, string $destPath, int $maxW = 320): bool {
    if (!function_exists('imagecreatetruecolor')) return false;
    switch ($mime) {
        case 'image/jpeg': $src = @imagecreatefromjpeg($srcPath); break;
        case 'image/png':  $src = @imagecreatefrompng($srcPath);  break;
        case 'image/gif':  $src = @imagecreatefromgif($srcPath);  break;
        case 'image/webp': $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false; break;
        default: return false;
    }
    if (!$src) return false;
    $w = imagesx($src); $h = imagesy($src);
    $newW = min($maxW, $w);
    $newH = (int)($h * ($newW / max(1, $w)));
    $dst = imagecreatetruecolor($newW, $newH);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
    $ok = imagejpeg($dst, $destPath, 75);
    imagedestroy($src);
    imagedestroy($dst);
    return $ok;
}

function ai_normalize_files_array(array $files): array {
    $out = [];
    if (empty($files['name']) || !is_array($files['name'])) return $out;
    $n = count($files['name']);
    for ($i = 0; $i < $n; $i++) {
        if ((int)($files['error'][$i] ?? UPLOAD_ERR_OK) === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name'     => (string)($files['name'][$i] ?? ''),
            'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
            'size'     => (int)($files['size'][$i] ?? 0),
            'error'    => (int)($files['error'][$i] ?? UPLOAD_ERR_OK),
        ];
    }
    return $out;
}

function ai_store_uploaded_images(PDO $pdo, array $files): array {
    $cfg = ai_image_config();
    $entries = ai_normalize_files_array($files);
    $refs = []; $images = [];
    if (!$entries) return ['ok' => false, 'err' => 'No images received.', 'refs' => [], 'images' => []];
    if (count($entries) > $cfg['max_images']) {
        return ['ok' => false, 'err' => 'Too many images (max ' . $cfg['max_images'] . ').', 'refs' => [], 'images' => []];
    }
    $base = ai_image_data_dir();
    foreach ($entries as $e) {
        if ($e['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'err' => 'Upload error (' . $e['error'] . ').', 'refs' => $refs, 'images' => $images];
        }
        $v = ai_validate_image_upload($e['tmp_name'], $e['name'], $e['size']);
        if (!$v['ok']) return ['ok' => false, 'err' => $v['err'], 'refs' => $refs, 'images' => $images];

        $processed = ai_downscale_to_temp($e['tmp_name'], $v['mime']);
        if ($processed !== null) {
            $storeMime = 'image/jpeg';
            $storeExt  = 'jpg';
            $srcForSha = $processed;
        } else {
            $storeMime = $v['mime'];
            $storeExt  = ($v['ext'] === 'jpeg') ? 'jpg' : $v['ext'];
            $srcForSha = $e['tmp_name'];
        }
        $sha = hash_file('sha256', $srcForSha);
        if (!$sha) {
            if ($processed !== null) @unlink($processed);
            return ['ok' => false, 'err' => 'Could not hash image.', 'refs' => $refs, 'images' => $images];
        }

        $yyyy = date('Y');
        $mm = date('m');
        $dir = $base . '/' . $yyyy . '/' . $mm;
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $rel = $yyyy . '/' . $mm . '/' . $sha . '.' . $storeExt;
        $abs = $base . '/' . $rel;
        if (!file_exists($abs)) {
            if ($processed !== null) {
                if (!@rename($processed, $abs)) { @copy($processed, $abs); @unlink($processed); }
            } else {
                if (!@move_uploaded_file($e['tmp_name'], $abs)) {
                    if (!@copy($e['tmp_name'], $abs)) {
                        return ['ok' => false, 'err' => 'Could not store image file.', 'refs' => $refs, 'images' => $images];
                    }
                    @unlink($e['tmp_name']);
                }
            }
        } else {
            if ($processed !== null) @unlink($processed);
        }

        $thumbRel = $yyyy . '/' . $mm . '/' . $sha . '_thumb.jpg';
        $thumbAbs = $base . '/' . $thumbRel;
        if (!file_exists($thumbAbs)) ai_make_image_thumb($abs, $storeMime, $thumbAbs, 320);

        $ref = bin2hex(random_bytes(16));
        $stmt = $pdo->prepare("INSERT INTO ai_message_images
            (message_id, sort_order, stored_path, filename, mime, size_bytes, sha256, thumb_path, image_ref)
            VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([count($refs), $rel, $e['name'], $storeMime, filesize($abs), $sha, file_exists($thumbAbs) ? $thumbRel : null, $ref]);
        $refs[] = $ref;
        $images[] = ['ref' => $ref, 'thumb_url' => 'ai_image.php?ref=' . $ref . '&thumb=1', 'mime' => $storeMime, 'filename' => $e['name']];
    }
    return ['ok' => true, 'err' => '', 'refs' => $refs, 'images' => $images];
}

function ai_link_message_images(PDO $pdo, int $messageId, array $refs): void {
    if (!$refs || $messageId <= 0) return;
    $in = implode(',', array_fill(0, count($refs), '?'));
    $pdo->prepare("UPDATE ai_message_images SET message_id = ? WHERE image_ref IN ($in) AND message_id IS NULL")
        ->execute(array_merge([$messageId], $refs));
}

function ai_load_message_images_for_conv(PDO $pdo, int $convId): array {
    $out = [];
    try {
        $stmt = $pdo->prepare("SELECT im.image_ref AS ref, im.thumb_path, im.mime, im.filename, im.message_id
            FROM ai_message_images im
            JOIN ai_messages m ON m.id = im.message_id
            WHERE m.conversation_id = ? AND im.message_id > 0
            ORDER BY im.message_id ASC, im.sort_order ASC");
        $stmt->execute([$convId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $mid = (int)$r['message_id'];
            if (!isset($out[$mid])) $out[$mid] = [];
            $out[$mid][] = ['ref' => $r['ref'], 'thumb_url' => 'ai_image.php?ref=' . $r['ref'] . '&thumb=1', 'mime' => $r['mime'], 'filename' => $r['filename']];
        }
    } catch (Throwable $e) { }
    return $out;
}

function ai_resolve_message_images(PDO $pdo, array $messages): array {
    $any = false;
    foreach ($messages as $m) {
        if (!empty($m['images']) && is_array($m['images'])) { $any = true; break; }
    }
    if (!$any) return $messages;

    $refs = [];
    foreach ($messages as $m) {
        if (empty($m['images']) || !is_array($m['images'])) continue;
        foreach ($m['images'] as $r) {
            $ref = is_array($r) ? (string)($r['ref'] ?? '') : (string)$r;
            if ($ref !== '') $refs[] = $ref;
        }
    }
    $map = [];
    if ($refs) {
        try {
            $refs = array_values(array_unique($refs));
            $in = implode(',', array_fill(0, count($refs), '?'));
            $stmt = $pdo->prepare("SELECT image_ref, stored_path, mime FROM ai_message_images WHERE image_ref IN ($in)");
            $stmt->execute($refs);
            $realBase = realpath(ai_image_data_dir());
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ($realBase === false) continue;
                $abs = ai_image_data_dir() . '/' . $r['stored_path'];
                $realAbs = realpath($abs);
                if ($realAbs === false || strpos($realAbs, $realBase) !== 0 || !is_file($realAbs)) continue;
                $bytes = file_get_contents($realAbs);
                if ($bytes === false) continue;
                $map[$r['image_ref']] = ['b64' => base64_encode($bytes), 'mime' => $r['mime']];
            }
        } catch (Throwable $e) { }
    }
    foreach ($messages as &$m) {
        if (empty($m['images']) || !is_array($m['images'])) continue;
        $resolved = [];
        foreach ($m['images'] as $r) {
            $ref = is_array($r) ? (string)($r['ref'] ?? '') : (string)$r;
            if (isset($map[$ref])) $resolved[] = $map[$ref];
        }
        $m['images'] = $resolved;
    }
    unset($m);
    return $messages;
}

function ai_serve_message_image(PDO $pdo, int $userId, string $ref, bool $thumb = false): bool {
    $stmt = $pdo->prepare("SELECT * FROM ai_message_images WHERE image_ref = ? LIMIT 1");
    $stmt->execute([$ref]);
    $img = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$img) return false;
    $mid = (int)($img['message_id'] ?? 0);
    if ($mid <= 0) return false;
    $mStmt = $pdo->prepare("SELECT c.user_id FROM ai_messages m JOIN ai_conversations c ON c.id = m.conversation_id WHERE m.id = ?");
    $mStmt->execute([$mid]);
    $uid = (int)$mStmt->fetchColumn();
    if ($uid !== $userId) return false;

    $rel = ($thumb && !empty($img['thumb_path'])) ? $img['thumb_path'] : $img['stored_path'];
    $abs = ai_image_data_dir() . '/' . $rel;
    $realAbs = realpath($abs);
    $realBase = realpath(ai_image_data_dir());
    if ($realAbs === false || $realBase === false || strpos($realAbs, $realBase) !== 0 || !is_file($realAbs)) return false;

    $mime = ($thumb && !empty($img['thumb_path'])) ? 'image/jpeg' : $img['mime'];
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($realAbs));
    header('Cache-Control: private, no-store');
    readfile($realAbs);
    return true;
}


function ai_resolve_image_ref(PDO $pdo, string $ref): ?array {
    if ($ref === '') return null;
    try {
        $stmt = $pdo->prepare("SELECT * FROM ai_message_images WHERE image_ref = ? LIMIT 1");
        $stmt->execute([$ref]);
        $img = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return null; }
    if (!$img) return null;
    $realBase = realpath(ai_image_data_dir());
    if ($realBase === false) return null;
    $abs = ai_image_data_dir() . '/' . $img['stored_path'];
    $realAbs = realpath($abs);
    if ($realAbs === false || strpos($realAbs, $realBase) !== 0 || !is_file($realAbs)) return null;
    return [
        'abs_path' => $realAbs,
        'filename' => (string)($img['filename'] ?? 'image.jpg'),
        'mime'     => (string)($img['mime'] ?? 'image/jpeg'),
        'size'     => (int)($img['size_bytes'] ?? filesize($realAbs)),
    ];
}

function ai_handler_image_ref_for_args(PDO $pdo, int $convId, array $args): ?string {
    if ($convId <= 0) return null;
    $idx = (int)($args['image_index'] ?? 0);
    if ($idx < 0) $idx = 0;
    try {
        $mStmt = $pdo->prepare("SELECT id FROM ai_messages WHERE conversation_id = ? AND role = 'user' ORDER BY id DESC");
        $mStmt->execute([$convId]);
        $mids = $mStmt->fetchAll(PDO::FETCH_COLUMN, 0);
        if (!$mids) return null;
        $iStmt = $pdo->prepare("SELECT image_ref FROM ai_message_images WHERE message_id = ? ORDER BY sort_order ASC, id ASC");
        foreach ($mids as $mid) {
            $mid = (int)$mid;
            if ($mid <= 0) continue;
            $iStmt->execute([$mid]);
            $refs = $iStmt->fetchAll(PDO::FETCH_COLUMN, 0);
            if (!$refs) continue;
            return isset($refs[$idx]) ? (string)$refs[$idx]
                                       : null;
        }
        return null;
    } catch (Throwable $e) { return null; }
}

function ai_build_handler_context(PDO $pdo, ?string $frozenRef, int $convId, array $args): array {
    $ref = ($frozenRef !== null && $frozenRef !== '')
        ? $frozenRef
        : ai_handler_image_ref_for_args($pdo, $convId, $args);
    return [
        'image'     => $ref !== null ? ai_resolve_image_ref($pdo, $ref) : null,
        'image_ref' => $ref,
    ];
}
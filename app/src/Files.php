<?php
declare(strict_types=1);

/** Stores uploaded files on disk under data/uploads and serves them to signed-in users. */
final class Files
{
    /** Extension => content type served back. Anything else is refused. */
    public const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'heic' => 'image/heic', 'heif' => 'image/heif',
        'pdf' => 'application/pdf',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
        'csv' => 'text/csv', 'txt' => 'text/plain', 'md' => 'text/markdown', 'json' => 'application/json',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel',
    ];

    /** What the server's own file sniffing may report for each family. */
    private const SNIFF_OK = [
        'image/' => ['image/'],
        'application/pdf' => ['application/pdf'],
        'video/' => ['video/', 'application/octet-stream'],
        'text/' => ['text/', 'application/csv', 'application/json', 'inode/x-empty', 'application/octet-stream'],
        'application/json' => ['text/', 'application/json', 'inode/x-empty'],
        'application/vnd.openxmlformats' => ['application/zip', 'application/vnd.openxmlformats', 'application/octet-stream'],
        'application/msword' => ['application/msword', 'application/vnd.ms-', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'application/vnd.ms-excel' => ['application/vnd.ms-', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
    ];

    private const BY_TYPE = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
        'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov',
        'text/csv' => 'csv', 'text/plain' => 'txt', 'text/markdown' => 'md', 'application/json' => 'json',
    ];

    public static function url(string $id): string
    {
        return 'api/?r=files/' . rawurlencode($id);
    }

    public static function upload(array $user): array
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = is_array($f) ? (int) $f['error'] : UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (!$f && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)) {
                fail(413, 'too_large', 'That file is larger than this server accepts.');
            }
            fail(400, 'no_file', 'No file was received.');
        }
        $max = (int) config('max_upload_mb') * 1048576;
        if ($f['size'] > $max) {
            fail(413, 'too_large', 'That file is over ' . config('max_upload_mb') . ' MB.');
        }
        $name = self::cleanName((string) ($_POST['name'] ?? $f['name'] ?? 'file'));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            $ext = self::BY_TYPE[strtolower((string) ($f['type'] ?? ''))] ?? '';
        }
        if (!isset(self::TYPES[$ext])) {
            fail(415, 'unsupported_type', 'That file type is not supported.');
        }
        $type = self::TYPES[$ext];
        $sniffed = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: 'application/octet-stream';
        if (!self::sniffMatches($type, $sniffed)) {
            fail(415, 'unsupported_type', 'That file does not look like a .' . $ext . ' file.');
        }

        $id = new_id();
        $rel = 'uploads/' . gmdate('Y/m') . '/' . $id . '.' . $ext;
        $abs = data_dir() . '/' . $rel;
        if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0750, true)) {
            fail(500, 'storage', 'The server could not create the uploads folder.');
        }
        if (!move_uploaded_file($f['tmp_name'], $abs)) {
            fail(500, 'storage', 'The server could not save that file.');
        }
        $size = (int) filesize($abs);
        Db::get()->prepare('INSERT INTO files (id, org_id, path, content_type, size, original_name, created_by, created_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$id, $user['org_id'], $rel, $type, $size, $name, $user['id'], now_iso()]);
        return ['id' => $id, 'url' => self::url($id), 'sizeBytes' => $size, 'contentType' => $type, 'name' => $name];
    }

    public static function serve(string $id, bool $download, array $user): void
    {
        $st = Db::get()->prepare('SELECT * FROM files WHERE id = ? AND org_id = ?');
        $st->execute([$id, $user['org_id']]);
        $file = $st->fetch();
        $abs = $file ? data_dir() . '/' . $file['path'] : '';
        if (!$file || !is_file($abs)) {
            fail(404, 'not_found', 'That file no longer exists.');
        }
        $name = self::downloadName($id, $file);
        $size = filesize($abs);
        $type = in_array($file['content_type'], self::TYPES, true) ? $file['content_type'] : 'application/octet-stream';
        if (str_starts_with($type, 'text/') || $type === 'application/json') {
            $type .= '; charset=utf-8';
        }
        header('Content-Type: ' . $type);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=86400');
        header('Accept-Ranges: bytes');
        if ($file['content_type'] !== 'application/pdf') {
            // PDFs are left without a sandbox so the browser's own PDF viewer can open them.
            header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'");
        }
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . "; filename=\"" . addcslashes(self::ascii($name), '"\\') . "\"; filename*=UTF-8''" . rawurlencode($name));

        // Byte ranges let phones seek in videos.
        $start = 0;
        $end = $size - 1;
        if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m)) {
            if ($m[1] === '' && $m[2] !== '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                if ($m[2] !== '') {
                    $end = min((int) $m[2], $size - 1);
                }
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header("Content-Range: bytes */$size");
                return;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
        header('Content-Length: ' . ($end - $start + 1));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            return;
        }
        $fh = fopen($abs, 'rb');
        fseek($fh, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fh)) {
            $chunk = fread($fh, (int) min(1048576, $left));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            $left -= strlen($chunk);
            @flush();
        }
        fclose($fh);
    }

    /** Deletes a stored file unless an attachment still points at it. */
    /** $orgId limits it to one organization's files (API calls); internal cascades pass null. */
    public static function deleteIfUnused(string $id, ?string $orgId = null): bool
    {
        $pdo = Db::get();
        if ($orgId !== null) {
            $st = $pdo->prepare('SELECT 1 FROM files WHERE id = ? AND org_id = ?');
            $st->execute([$id, $orgId]);
            if (!$st->fetchColumn()) {
                return false;
            }
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM attachments WHERE file_id = ?');
        $st->execute([$id]);
        if ((int) $st->fetchColumn() > 0) {
            return false;
        }
        $st = $pdo->prepare('SELECT path FROM files WHERE id = ?');
        $st->execute([$id]);
        $path = $st->fetchColumn();
        if ($path === false) {
            return false;
        }
        $pdo->prepare('DELETE FROM files WHERE id = ?')->execute([$id]);
        @unlink(data_dir() . '/' . $path);
        return true;
    }

    private static function sniffMatches(string $type, string $sniffed): bool
    {
        foreach (self::SNIFF_OK as $family => $allowed) {
            if (str_starts_with($type, $family)) {
                foreach ($allowed as $a) {
                    if (stripos($sniffed, $a) === 0) {
                        return true;
                    }
                }
                return false;
            }
        }
        return false;
    }

    private static function downloadName(string $id, array $file): string
    {
        // Prefer the name shown in the app, keeping the real extension.
        $st = Db::get()->prepare('SELECT name, caption, kind FROM attachments WHERE file_id = ? LIMIT 1');
        $st->execute([$id]);
        $a = $st->fetch();
        $ext = pathinfo($file['path'], PATHINFO_EXTENSION);
        $base = $a ? ($a['kind'] === 'image' && $a['caption'] !== '' ? $a['caption'] : $a['name']) : $file['original_name'];
        $base = self::cleanName((string) $base) ?: 'file';
        if (strtolower(pathinfo($base, PATHINFO_EXTENSION)) !== strtolower($ext)) {
            $base = preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $base) . '.' . $ext;
        }
        return $base;
    }

    private static function cleanName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        return function_exists('mb_substr') ? mb_substr($name, 0, 150) : substr($name, 0, 150);
    }

    private static function ascii(string $s): string
    {
        $a = preg_replace('/[^\x20-\x7E]/', '_', $s) ?? 'file';
        return $a === '' ? 'file' : $a;
    }
}

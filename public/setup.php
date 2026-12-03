<?php
declare(strict_types=1);

// One-time setup: creates the owner login. It stops working once any user exists.
require dirname(__DIR__) . '/app/bootstrap.php';

$h = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$error = '';
$done = false;
$checks = [];

$checks[] = ['PHP 8.0 or newer', PHP_VERSION_ID >= 80000, 'This server runs PHP ' . PHP_VERSION . '. Pick PHP 8.1 or newer in your hosting panel.'];
$checks[] = ['SQLite database support (pdo_sqlite)', extension_loaded('pdo_sqlite'), 'Turn on the pdo_sqlite extension in your hosting panel\'s PHP settings.'];
$checks[] = ['File type checks (fileinfo)', extension_loaded('fileinfo'), 'Turn on the fileinfo extension in your hosting panel\'s PHP settings.'];
$checks[] = ['HTTPS', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true) || str_starts_with((string) ($_SERVER['HTTP_HOST'] ?? ''), '127.0.0.1:') || str_starts_with((string) ($_SERVER['HTTP_HOST'] ?? ''), 'localhost:'), 'Open this page with https:// (turn on the free SSL certificate in your hosting panel) before setting a password.'];
$ok = !in_array(false, array_column($checks, 1), true);

$dataOk = true;
try {
    $users = Auth::userCount();
} catch (Throwable $e) {
    $dataOk = false;
    $users = -1;
    $error = 'The database could not be opened: ' . $e->getMessage();
}

$uploadLimit = static function (): int {
    $toBytes = static function ($v): int {
        $v = trim((string) $v);
        $n = (int) $v;
        switch (strtolower(substr($v, -1))) {
            case 'g': return $n * 1073741824;
            case 'm': return $n * 1048576;
            case 'k': return $n * 1024;
        }
        return $n;
    };
    return (int) floor(min($toBytes(ini_get('upload_max_filesize')), $toBytes(ini_get('post_max_size'))) / 1048576);
};

if ($dataOk && $ok && $users === 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (!hash_equals($_COOKIE['sitelog_setup'] ?? '', (string) ($_POST['token'] ?? ''))) {
            fail(400, 'stale', 'This page expired. Reload it and try again.');
        }
        if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) {
            fail(400, 'mismatch', 'The two passwords do not match.');
        }
        $pdo = Db::get();
        $pdo->beginTransaction();
        $orgId = 'org-default'; // created by migration 002
        $pdo->prepare('UPDATE organizations SET name = ?, updated_at = ? WHERE id = ?')
            ->execute([trim((string) ($_POST['company'] ?? '')) ?: 'My Company', now_iso(), $orgId]);
        $owner = Auth::createUser((string) ($_POST['name'] ?? ''), (string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''), 'owner', $orgId);
        $owner['org_id'] = $orgId;
        if (!empty($_POST['seed'])) {
            $seed = json_decode((string) file_get_contents(SITELOG_ROOT . '/task-lists/6129-basement-suite.json'), true);
            $job = $seed['job'] + ['jobType' => 'builtin:basement-legal-suite'];
            Resources::put('jobs', $job['id'], $job, $owner);
            foreach ($seed['tasks'] as $t) {
                Resources::put('tasks', $t['id'], $t, $owner);
            }
        }
        $pdo->commit();
        Auth::login((string) $_POST['email'], (string) $_POST['password']);
        $done = true;
    } catch (HttpError $e) {
        if (Db::get()->inTransaction()) {
            Db::get()->rollBack();
        }
        $error = $e->getMessage();
    }
}

$token = bin2hex(random_bytes(16));
setcookie('sitelog_setup', $token, ['httponly' => true, 'samesite' => 'Strict', 'path' => '/']);
header('X-Frame-Options: DENY');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Site Log setup</title>
<style>
:root{--paper:#f4f5f2;--card:#fff;--ink:#1c2430;--muted:#5d6672;--line:#d9ddd6;--chalk:#1f5fbf;--bad:#b3261e;--good:#2e7d4f}
@media (prefers-color-scheme:dark){:root{--paper:#12161c;--card:#1a2029;--ink:#e7eaee;--muted:#9aa3ae;--line:#2c3440;--chalk:#7fb0ff;--bad:#ff8a80;--good:#5cc58a}}
*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
main{max-width:520px;margin:0 auto;padding:32px 16px}
h1{font-size:24px;margin:0 0 4px}p{color:var(--muted);margin:0 0 16px}
.card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px;margin-bottom:16px}
label{display:block;font-weight:600;font-size:13px;margin:12px 0 4px}
input[type=text],input[type=email],input[type=password]{width:100%;padding:10px;border:1px solid var(--line);border-radius:8px;background:var(--paper);color:var(--ink);font:inherit}
.check{display:flex;gap:8px;align-items:flex-start;font-weight:400;font-size:14px}
button,.btn{display:inline-block;margin-top:16px;background:var(--chalk);color:#fff;border:0;border-radius:8px;padding:11px 18px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
ul{margin:0;padding:0;list-style:none}li{padding:4px 0}.ok{color:var(--good)}.no{color:var(--bad)}.err{color:var(--bad);font-weight:600}
small{color:var(--muted)}
</style></head><body><main>
<h1>Site Log setup</h1>
<?php if ($done): ?>
  <div class="card"><p>Your owner login is ready and you're signed in.</p><a class="btn" href="./">Open Site Log</a></div>
<?php elseif ($users > 0): ?>
  <div class="card"><p>Site Log is already set up. This page no longer does anything.</p><a class="btn" href="./">Open Site Log</a></div>
<?php else: ?>
  <p>Create the owner login. You only do this once.</p>
  <div class="card"><ul>
  <?php foreach ($checks as [$label, $pass, $fix]): ?>
    <li><span class="<?= $pass ? 'ok' : 'no' ?>"><?= $pass ? '✓' : '✗' ?></span> <?= $h($label) ?><?php if (!$pass): ?><br><small><?= $h($fix) ?></small><?php endif; ?></li>
  <?php endforeach; ?>
    <li><span class="<?= $dataOk ? 'ok' : 'no' ?>"><?= $dataOk ? '✓' : '✗' ?></span> Data folder is writable</li>
    <li><span class="ok">ℹ</span> Largest upload PHP allows here: <?= $uploadLimit() ?> MB <small>(app limit <?= (int) config('max_upload_mb') ?> MB)</small></li>
  </ul></div>
  <?php if ($error): ?><p class="err"><?= $h($error) ?></p><?php endif; ?>
  <?php if ($ok && $dataOk): ?>
  <form method="post" class="card" autocomplete="on">
    <input type="hidden" name="token" value="<?= $h($token) ?>">
    <label for="company">Company name</label><input type="text" id="company" name="company" required value="<?= $h($_POST['company'] ?? '') ?>">
    <label for="name">Your name</label><input type="text" id="name" name="name" required value="<?= $h($_POST['name'] ?? '') ?>">
    <label for="email">Email (your login)</label><input type="email" id="email" name="email" required autocomplete="username" value="<?= $h($_POST['email'] ?? '') ?>">
    <label for="password">Password (10+ characters)</label><input type="password" id="password" name="password" required minlength="10" autocomplete="new-password">
    <label for="password2">Password again</label><input type="password" id="password2" name="password2" required minlength="10" autocomplete="new-password">
    <label class="check"><input type="checkbox" name="seed" value="1" checked> Load the 6129 Dansereau Crescent basement suite checklist (73 tasks)</label>
    <button type="submit">Create owner login</button>
  </form>
  <?php endif; ?>
<?php endif; ?>
</main></body></html>

<?php
// Site Log server check. Uses no other Site Log files and only old PHP syntax, so it still
// runs when something is missing or the PHP version is too old. It shows no paths or secrets.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
error_reporting(0);

$root = dirname(dirname(__FILE__));
$rows = array();
function row(&$rows, $label, $ok, $fix) { $rows[] = array($label, $ok, $fix); }

row($rows, 'PHP version ' . PHP_VERSION . ' (needs 8.1 or newer)', version_compare(PHP_VERSION, '8.1.0', '>='),
    'In hPanel go to Advanced > PHP Configuration and pick PHP 8.2 or 8.3 for this website.');
row($rows, 'SQLite database support (pdo_sqlite)', extension_loaded('pdo_sqlite'),
    'In hPanel PHP Configuration > PHP extensions, tick pdo_sqlite (and sqlite3).');
row($rows, 'File type checks (fileinfo)', extension_loaded('fileinfo'),
    'In hPanel PHP Configuration > PHP extensions, tick fileinfo.');
row($rows, 'mbstring', extension_loaded('mbstring'),
    'In hPanel PHP Configuration > PHP extensions, tick mbstring.');

$appOk = is_file($root . '/app/bootstrap.php') && is_file($root . '/app/src/Db.php') && is_file($root . '/app/migrations/001_core.sql');
row($rows, 'The app folder sits next to the public folder', $appOk,
    'Only the public folder was uploaded. Upload the whole project (app, public, task-lists, config.sample.php and the .htaccess files) into the subdomain folder, keeping the folders as they are.');
row($rows, 'config.sample.php is present', is_file($root . '/config.sample.php'),
    'Upload config.sample.php into the same folder as the app and public folders.');

$dataDir = $root . '/data';
$cfgOk = true;
if (is_file($root . '/config.php')) {
    $cfg = @include $root . '/config.php';
    if (is_array($cfg) && isset($cfg['data_dir'])) { $dataDir = $cfg['data_dir']; }
    elseif (!is_array($cfg)) { $cfgOk = false; }
}
row($rows, 'config.php is readable (optional file)', $cfgOk, 'config.php has a mistake in it. Copy config.sample.php again and redo your change.');
$writable = false;
if ($appOk && !is_dir($dataDir)) { @mkdir($dataDir, 0750, true); }
if (is_dir($dataDir)) { $t = $dataDir . '/.write-test'; $writable = @file_put_contents($t, 'ok') !== false; @unlink($t); }
row($rows, 'The data folder exists and PHP can write to it', $writable,
    'Create the data folder (or the one named in config.php) in File Manager and give it permission 755.');

$allOk = true;
foreach ($rows as $r) { if (!$r[1]) { $allOk = false; } }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Site Log server check</title>
<style>body{font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;background:#f4f5f2;color:#1c2430;margin:0}main{max-width:640px;margin:0 auto;padding:32px 16px}
li{background:#fff;border:1px solid #d9ddd6;border-radius:10px;padding:10px 14px;margin:8px 0;list-style:none}ul{padding:0}.ok{color:#2e7d4f;font-weight:700}.no{color:#b3261e;font-weight:700}small{display:block;color:#5d6672;margin-top:4px}
@media (prefers-color-scheme:dark){body{background:#12161c;color:#e7eaee}li{background:#1a2029;border-color:#2c3440}small{color:#9aa3ae}}</style></head>
<body><main><h1>Site Log server check</h1>
<p><?php echo $allOk ? '<span class="ok">Everything this page can check is fine.</span> Next, open <a href="setup.php">setup</a>.' : '<span class="no">Something needs fixing.</span> Fix the items marked ✗, then reload this page.'; ?></p>
<ul><?php foreach ($rows as $r) { echo '<li><span class="' . ($r[1] ? 'ok">✓' : 'no">✗') . '</span> ' . htmlspecialchars($r[0]) . ($r[1] ? '' : '<small>' . htmlspecialchars($r[2]) . '</small>') . '</li>'; } ?></ul>
</main></body></html>

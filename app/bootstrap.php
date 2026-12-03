<?php
declare(strict_types=1);

// Shared start-up for every PHP entry point (api/index.php, setup.php).

const SITELOG_VERSION = '2.2.0';
define('SITELOG_ROOT', dirname(__DIR__));

$configFile = SITELOG_ROOT . '/config.php';
$GLOBALS['config'] = array_merge(
    require SITELOG_ROOT . '/config.sample.php',
    is_file($configFile) ? require $configFile : []
);

function config(string $key)
{
    return $GLOBALS['config'][$key] ?? null;
}

ini_set('display_errors', config('debug') ? '1' : '0');
error_reporting(E_ALL);

require __DIR__ . '/src/Http.php';
require __DIR__ . '/src/Db.php';
require __DIR__ . '/src/Auth.php';
require __DIR__ . '/src/Resources.php';
require __DIR__ . '/src/Files.php';
require __DIR__ . '/src/Templates.php';

function data_dir(): string
{
    $dir = rtrim((string) config('data_dir'), '/\\');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        throw new RuntimeException('The data folder could not be created: ' . $dir);
    }
    $guard = $dir . '/.htaccess';
    if (!is_file($guard)) {
        @file_put_contents($guard, "Require all denied\nDeny from all\n");
    }
    return $dir;
}

function new_id(int $len = 20): string
{
    $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $out = '';
    $bytes = random_bytes($len);
    for ($i = 0; $i < $len; $i++) {
        $out .= $alphabet[ord($bytes[$i]) % 62];
    }
    return $out;
}

function now_iso(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function valid_id($id): bool
{
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) === 1;
}

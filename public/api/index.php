<?php
declare(strict_types=1);

// Site Log API. Every route is api/?r=<path>, so no URL-rewrite rules are needed on the host.
//
//   auth/me            GET     who is signed in (401 if nobody)
//   auth/login         POST    {email, password}
//   auth/logout        POST
//   users              GET, POST {name, email, password, role}       (owner/admin)
//   users/<id>         PATCH {name, role, active, password}, DELETE  (owner/admin)
//   files              POST multipart: file, name                    -> {id, url, sizeBytes, contentType}
//   files/<id>         GET (?download=1 to save instead of open), DELETE (only if unused)
//   <type>             GET (?field=value filters), e.g. tasks?jobId=abc
//   <type>/<id>        GET, PUT (create or update), PATCH, DELETE
//   (types: clients, jobs, tasks, photos; add more in app/src/Resources.php)

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = trim((string) ($_GET['r'] ?? ''), '/');
$parts = $route === '' ? [] : explode('/', $route);

try {
    // Cross-site form posts cannot set custom headers, so requiring one blocks CSRF.
    if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && ($_SERVER['HTTP_X_SITELOG'] ?? '') !== '1') {
        fail(403, 'bad_origin', 'Missing request header.');
    }

    [$a, $b, $c] = array_pad($parts, 3, null);

    if ($a === null) {
        json_out(['app' => 'Site Log', 'version' => SITELOG_VERSION]);
        exit;
    }

    if ($a === 'auth') {
        if ($b === 'me' && $method === 'GET') {
            $u = Auth::user();
            if (!$u) {
                json_out(['error' => 'not_signed_in', 'message' => 'Please sign in.', 'needsSetup' => Auth::userCount() === 0], 401);
                exit;
            }
            json_out(['user' => $u, 'version' => SITELOG_VERSION]);
        } elseif ($b === 'login' && $method === 'POST') {
            $in = json_in();
            json_out(['user' => Auth::login((string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''))]);
        } elseif ($b === 'logout' && $method === 'POST') {
            Auth::logout();
            json_out(['ok' => true]);
        } else {
            fail(404, 'not_found', 'Unknown route.');
        }
        exit;
    }

    $user = Auth::require();

    if ($a === 'users') {
        Auth::requireAdmin();
        $pdo = Db::get();
        if ($b === null && $method === 'GET') {
            json_out($pdo->query('SELECT id, name, email, role, active, created_at AS createdAt FROM users ORDER BY created_at')->fetchAll());
        } elseif ($b === null && $method === 'POST') {
            $in = json_in();
            $role = (string) ($in['role'] ?? 'member');
            if ($role === 'owner' && $user['role'] !== 'owner') {
                fail(403, 'forbidden', 'Only the owner can add another owner.');
            }
            json_out(Auth::createUser((string) ($in['name'] ?? ''), (string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), $role), 201);
        } elseif ($b !== null && valid_id($b) && $method === 'PATCH') {
            $in = json_in();
            if ($b === $user['id'] && (isset($in['role']) || isset($in['active']))) {
                fail(400, 'self_change', 'You cannot change your own role or turn off your own login.');
            }
            if (isset($in['name'])) {
                $pdo->prepare('UPDATE users SET name = ?, updated_at = ? WHERE id = ?')->execute([trim((string) $in['name']), now_iso(), $b]);
            }
            if (isset($in['role'])) {
                if (!in_array($in['role'], ['owner', 'admin', 'member'], true)) {
                    fail(400, 'bad_role', 'Unknown role.');
                }
                if ($in['role'] === 'owner' && $user['role'] !== 'owner') {
                    fail(403, 'forbidden', 'Only the owner can make someone an owner.');
                }
                $pdo->prepare('UPDATE users SET role = ?, updated_at = ? WHERE id = ?')->execute([(string) $in['role'], now_iso(), $b]);
            }
            if (isset($in['active'])) {
                $pdo->prepare('UPDATE users SET active = ?, updated_at = ? WHERE id = ?')->execute([$in['active'] ? 1 : 0, now_iso(), $b]);
            }
            if (isset($in['password'])) {
                if (strlen((string) $in['password']) < 10) {
                    fail(400, 'weak_password', 'Use a password of at least 10 characters.');
                }
                $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')->execute([password_hash((string) $in['password'], PASSWORD_DEFAULT), now_iso(), $b]);
            }
            json_out(['ok' => true]);
        } else {
            fail(404, 'not_found', 'Unknown route.');
        }
        exit;
    }

    if ($a === 'files') {
        if ($b === null && $method === 'POST') {
            json_out(Files::upload($user), 201);
        } elseif ($b !== null && valid_id($b) && in_array($method, ['GET', 'HEAD'], true)) {
            Files::serve($b, isset($_GET['download']));
        } elseif ($b !== null && valid_id($b) && $method === 'DELETE') {
            json_out(['deleted' => Files::deleteIfUnused($b)]);
        } else {
            fail(404, 'not_found', 'Unknown route.');
        }
        exit;
    }

    // Generic record types
    if ($b === null) {
        if ($method !== 'GET') {
            fail(405, 'method', 'Use PUT with an id to create a record.');
        }
        $query = $_GET;
        unset($query['r']);
        json_out(Resources::list($a, $query));
    } elseif (valid_id($b) && $c === null) {
        switch ($method) {
            case 'GET':
                json_out(Resources::get($a, $b));
                break;
            case 'PUT':
                json_out(Resources::put($a, $b, json_in(), $user));
                break;
            case 'PATCH':
                json_out(Resources::patch($a, $b, json_in()));
                break;
            case 'DELETE':
                Resources::delete($a, $b);
                json_out(['ok' => true]);
                break;
            default:
                fail(405, 'method', 'Method not allowed.');
        }
    } else {
        fail(404, 'not_found', 'Unknown route.');
    }
} catch (HttpError $e) {
    if (!headers_sent()) {
        json_out(['error' => $e->codeName, 'message' => $e->getMessage()], $e->getCode());
    }
} catch (Throwable $e) {
    error_log('[sitelog] ' . $e);
    if (!headers_sent()) {
        json_out(['error' => 'server_error', 'message' => config('debug') ? (string) $e : 'Something went wrong on the server.'], 500);
    }
}

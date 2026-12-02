<?php
declare(strict_types=1);

// Site Log API. Every route is api/?r=<path>, so no URL-rewrite rules are needed on the host.
//
//   auth/me            GET     who is signed in (401 if nobody)
//   auth/login         POST    {email, password}
//   auth/logout        POST
//   auth/password      POST {current, new}                           change your own password
//   org                GET, PATCH {name}                             your company (PATCH: owner/admin)
//   users              GET, POST {name, email, password, role}       (owner/admin, your company only)
//   users/<id>         PATCH {name, email, role, active, password}, DELETE  (owner/admin)
//   templates          GET (built-in + saved job types), POST {name, description, stages}
//   templates/<id>     DELETE (saved job types only)
//   jobs/new           POST {name, address, jobType, stages}         job + all tasks in one step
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
        } elseif ($b === 'password' && $method === 'POST') {
            $in = json_in();
            Auth::changePassword(Auth::require(), (string) ($in['current'] ?? ''), (string) ($in['new'] ?? ''));
            json_out(['ok' => true]);
        } else {
            fail(404, 'not_found', 'Unknown route.');
        }
        exit;
    }

    $user = Auth::require();
    $org = $user['org_id'];
    $pdo = Db::get();

    if ($a === 'org') {
        if ($method === 'GET') {
            $st = $pdo->prepare('SELECT id, name, plan, status, seat_limit AS seatLimit FROM organizations WHERE id = ?');
            $st->execute([$org]);
            json_out($st->fetch());
        } elseif ($method === 'PATCH') {
            Auth::requireAdmin();
            $name = trim((string) (json_in()['name'] ?? ''));
            if ($name === '') {
                fail(400, 'bad_name', 'Enter a company name.');
            }
            $pdo->prepare('UPDATE organizations SET name = ?, updated_at = ? WHERE id = ?')->execute([mb_substr($name, 0, 120), now_iso(), $org]);
            json_out(['ok' => true]);
        } else {
            fail(405, 'method', 'Method not allowed.');
        }
        exit;
    }

    if ($a === 'users') {
        Auth::requireAdmin();
        $target = null;
        if ($b !== null) {
            $st = $pdo->prepare('SELECT * FROM users WHERE id = ? AND org_id = ?');
            $st->execute([$b, $org]);
            $target = $st->fetch() ?: fail(404, 'not_found', 'That user no longer exists.');
            if ($target['role'] === 'owner' && $user['role'] !== 'owner') {
                fail(403, 'forbidden', 'Only an owner can change another owner.');
            }
        }
        if ($b === null && $method === 'GET') {
            $st = $pdo->prepare('SELECT id, name, email, role, active, created_at AS createdAt FROM users WHERE org_id = ? ORDER BY created_at');
            $st->execute([$org]);
            json_out(array_map(static fn ($r) => ['active' => (bool) $r['active']] + $r, $st->fetchAll()));
        } elseif ($b === null && $method === 'POST') {
            $in = json_in();
            $role = (string) ($in['role'] ?? 'member');
            if ($role === 'owner' && $user['role'] !== 'owner') {
                fail(403, 'forbidden', 'Only an owner can add another owner.');
            }
            $limit = $pdo->prepare('SELECT seat_limit FROM organizations WHERE id = ?');
            $limit->execute([$org]);
            $seats = $limit->fetchColumn();
            if ($seats !== null && $seats !== false) {
                $c = $pdo->prepare('SELECT COUNT(*) FROM users WHERE org_id = ? AND active = 1');
                $c->execute([$org]);
                if ((int) $c->fetchColumn() >= (int) $seats) {
                    fail(402, 'seat_limit', 'Your plan has no free user seats. Upgrade the plan or remove a user first.');
                }
            }
            json_out(Auth::createUser((string) ($in['name'] ?? ''), (string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), $role, $org), 201);
        } elseif ($target && $method === 'PATCH') {
            $in = json_in();
            $self = $target['id'] === $user['id'];
            if ($self && (isset($in['role']) || isset($in['active']))) {
                fail(400, 'self_change', 'You cannot change your own role or turn off your own login.');
            }
            if (isset($in['name'])) {
                $n = trim((string) $in['name']);
                if ($n === '') {
                    fail(400, 'bad_user', 'Enter a name.');
                }
                $pdo->prepare('UPDATE users SET name = ?, updated_at = ? WHERE id = ?')->execute([$n, now_iso(), $b]);
            }
            if (isset($in['email'])) {
                $e = trim((string) $in['email']);
                if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    fail(400, 'bad_user', 'Enter a valid email address.');
                }
                try {
                    $pdo->prepare('UPDATE users SET email = ?, updated_at = ? WHERE id = ?')->execute([$e, now_iso(), $b]);
                } catch (PDOException $ex) {
                    fail(409, 'email_taken', 'Someone already uses that email address.');
                }
            }
            if (isset($in['role'])) {
                if (!in_array($in['role'], ['owner', 'admin', 'member'], true)) {
                    fail(400, 'bad_role', 'Unknown role.');
                }
                if ($in['role'] === 'owner' && $user['role'] !== 'owner') {
                    fail(403, 'forbidden', 'Only an owner can make someone an owner.');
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
        } elseif ($target && $method === 'DELETE') {
            if ($target['id'] === $user['id']) {
                fail(400, 'self_change', 'You cannot delete your own login.');
            }
            if ($target['role'] === 'owner' && Auth::ownersLeft($org, $target['id']) === 0) {
                fail(400, 'last_owner', 'Every company needs at least one owner.');
            }
            // Their jobs, tasks, photos and files stay; only the login is removed.
            $pdo->prepare('DELETE FROM users WHERE id = ? AND org_id = ?')->execute([$b, $org]);
            json_out(['ok' => true]);
        } else {
            fail(404, 'not_found', 'Unknown route.');
        }
        exit;
    }

    if ($a === 'templates') {
        if ($b === null && $method === 'GET') {
            json_out(Templates::list($user));
        } elseif ($b === null && $method === 'POST') {
            json_out(Templates::save($user, json_in()), 201);
        } elseif ($b !== null && valid_id($b) && $method === 'DELETE') {
            Templates::delete($user, $b);
            json_out(['ok' => true]);
        } else {
            fail(404, 'not_found', 'Unknown route.');
        }
        exit;
    }

    if ($a === 'jobs' && $b === 'new' && $method === 'POST') {
        json_out(Templates::createJob($user, json_in()), 201);
        exit;
    }

    if ($a === 'files') {
        if ($b === null && $method === 'POST') {
            json_out(Files::upload($user), 201);
        } elseif ($b !== null && valid_id($b) && in_array($method, ['GET', 'HEAD'], true)) {
            Files::serve($b, isset($_GET['download']), $user);
        } elseif ($b !== null && valid_id($b) && $method === 'DELETE') {
            json_out(['deleted' => Files::deleteIfUnused($b, $org)]);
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
        json_out(Resources::list($a, $query, $user));
    } elseif (valid_id($b) && $c === null) {
        switch ($method) {
            case 'GET':
                json_out(Resources::get($a, $b, $user));
                break;
            case 'PUT':
                json_out(Resources::put($a, $b, json_in(), $user));
                break;
            case 'PATCH':
                json_out(Resources::patch($a, $b, json_in(), $user));
                break;
            case 'DELETE':
                Resources::delete($a, $b, $user);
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

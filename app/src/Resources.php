<?php
declare(strict_types=1);

/**
 * Generic CRUD for simple record types. To add a new record type (quotes, invoices, visits...):
 *   1. add a migration in app/migrations creating its table (id, created_at, updated_at + columns)
 *   2. add an entry to Resources::defs() mapping API field names to columns
 * It is then available at api/?r=<name> (list, filter by any field, get, put, patch, delete).
 *
 * Field types: str, int, bool, ref (id of another record; 3rd item = its table, checked to be in the
 * same organization), iso (date/time text).
 *
 * Every table has org_id: a signed-in user only ever sees and changes their own organization's rows.
 */
final class Resources
{
    public static function defs(): array
    {
        return [
            'clients' => [
                'table' => 'clients',
                'fields' => [
                    'name' => ['name', 'str'], 'company' => ['company', 'str'], 'email' => ['email', 'str'],
                    'phone' => ['phone', 'str'], 'address' => ['address', 'str'], 'notes' => ['notes', 'str'],
                ],
            ],
            'jobs' => [
                'table' => 'jobs',
                'fields' => [
                    'clientId' => ['client_id', 'ref', 'clients'], 'name' => ['name', 'str'], 'address' => ['address', 'str'],
                    'status' => ['status', 'str'], 'sort' => ['sort', 'int'], 'createdAt' => ['created_at', 'iso'],
                    'jobType' => ['job_type', 'str'],
                ],
            ],
            'tasks' => [
                'table' => 'tasks',
                'fields' => [
                    'jobId' => ['job_id', 'ref', 'jobs'], 'stage' => ['stage', 'str'], 'stageOrder' => ['stage_order', 'int'],
                    'order' => ['sort_order', 'int'], 'title' => ['title', 'str'], 'detail' => ['detail', 'str'],
                    'who' => ['who', 'str'], 'tip' => ['tip', 'str'], 'notes' => ['notes', 'str'],
                    'done' => ['done', 'bool'], 'doneAt' => ['done_at', 'iso'],
                ],
            ],
            // The screens call attachments "photos" (they hold photos and files).
            'photos' => [
                'table' => 'attachments',
                'fields' => [
                    'jobId' => ['job_id', 'ref', 'jobs'], 'taskId' => ['task_id', 'ref', 'tasks'], 'assetId' => ['file_id', 'ref', 'files'],
                    'kind' => ['kind', 'str'], 'name' => ['name', 'str'], 'contentType' => ['content_type', 'str'],
                    'size' => ['size', 'int'], 'caption' => ['caption', 'str'], 'takenAt' => ['taken_at', 'iso'],
                ],
                'computed' => static fn (array $row): array => [
                    'url' => $row['file_id'] ? Files::url($row['file_id']) : null,
                ],
                'createdBy' => 'created_by',
            ],
        ];
    }

    public static function def(string $name): array
    {
        $defs = self::defs();
        if ($name === 'attachments') {
            $name = 'photos';
        }
        if (!isset($defs[$name])) {
            fail(404, 'unknown_resource', 'Unknown record type.');
        }
        return $defs[$name];
    }

    public static function toApi(array $def, array $row): array
    {
        $out = ['id' => $row['id']];
        foreach ($def['fields'] as $api => $f) {
            [$col, $type] = $f;
            $v = $row[$col] ?? null;
            if ($v !== null) {
                if ($type === 'int') {
                    $v = (int) $v;
                } elseif ($type === 'bool') {
                    $v = (bool) $v;
                }
            }
            $out[$api] = $v;
        }
        if (isset($def['computed'])) {
            $out += ($def['computed'])($row);
        }
        $out['updatedAt'] = $row['updated_at'] ?? null;
        return $out;
    }

    /** Converts API input to column => value, ignoring unknown fields (such as computed ones). */
    private static function toColumns(array $def, array $in, string $org): array
    {
        $cols = [];
        foreach ($in as $api => $v) {
            if (!isset($def['fields'][$api])) {
                continue;
            }
            [$col, $type] = $def['fields'][$api];
            $refTable = $def['fields'][$api][2] ?? null;
            if ($v === null) {
                $cols[$col] = null;
                continue;
            }
            switch ($type) {
                case 'int':
                    if (!is_numeric($v)) {
                        fail(400, 'bad_field', "$api must be a number.");
                    }
                    $cols[$col] = (int) $v;
                    break;
                case 'bool':
                    $cols[$col] = $v ? 1 : 0;
                    break;
                case 'ref':
                    if (!valid_id($v)) {
                        fail(400, 'bad_field', "$api is not a valid id.");
                    }
                    if ($refTable) {
                        $chk = Db::get()->prepare("SELECT 1 FROM $refTable WHERE id = ? AND org_id = ?");
                        $chk->execute([$v, $org]);
                        if (!$chk->fetchColumn()) {
                            fail(400, 'bad_record', 'That record could not be saved. A linked job, task or file no longer exists.');
                        }
                    }
                    $cols[$col] = $v;
                    break;
                default:
                    if (!is_scalar($v)) {
                        fail(400, 'bad_field', "$api must be text.");
                    }
                    $s = (string) $v;
                    if (strlen($s) > 20000) {
                        fail(400, 'bad_field', "$api is too long.");
                    }
                    $cols[$col] = $s;
            }
        }
        return $cols;
    }

    public static function list(string $name, array $query, array $user): array
    {
        $def = self::def($name);
        $where = ['org_id = ?'];
        $args = [$user['org_id']];
        foreach ($query as $k => $v) {
            if (isset($def['fields'][$k]) && is_string($v)) {
                $where[] = $def['fields'][$k][0] . ' = ?';
                $args[] = $v;
            }
        }
        $sql = 'SELECT * FROM ' . $def['table'] . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at, id';
        $st = Db::get()->prepare($sql);
        $st->execute($args);
        return array_map(static fn ($r) => self::toApi($def, $r), $st->fetchAll());
    }

    public static function get(string $name, string $id, array $user): array
    {
        $def = self::def($name);
        $st = Db::get()->prepare('SELECT * FROM ' . $def['table'] . ' WHERE id = ? AND org_id = ?');
        $st->execute([$id, $user['org_id']]);
        $row = $st->fetch();
        if (!$row) {
            fail(404, 'not_found', 'That record no longer exists.');
        }
        return self::toApi($def, $row);
    }

    /** Create or fully replace a record with the given id. */
    public static function put(string $name, string $id, array $in, array $user): array
    {
        if (!valid_id($id)) {
            fail(400, 'bad_id', 'Invalid id.');
        }
        $def = self::def($name);
        $cols = self::toColumns($def, $in, $user['org_id']);
        $pdo = Db::get();
        $t = now_iso();
        $exists = $pdo->prepare('SELECT org_id FROM ' . $def['table'] . ' WHERE id = ?');
        $exists->execute([$id]);
        $owner = $exists->fetchColumn();
        if ($owner !== false && $owner !== $user['org_id']) {
            fail(409, 'id_taken', 'That id is already in use.');
        }
        if ($owner !== false) {
            // An existing record keeps its children (tasks, attachments), so only the given fields change.
            return self::patch($name, $id, $in, $user);
        }
        $cols['id'] = $id;
        $cols['org_id'] = $user['org_id'];
        $cols['created_at'] = $cols['created_at'] ?? $t;
        $cols['updated_at'] = $t;
        if (isset($def['createdBy'])) {
            $cols[$def['createdBy']] = $user['id'];
        }
        $cols = array_filter($cols, static fn ($v) => $v !== null);
        $sql = 'INSERT INTO ' . $def['table'] . ' (' . implode(',', array_keys($cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        try {
            $pdo->prepare($sql)->execute(array_values($cols));
        } catch (PDOException $e) {
            fail(400, 'bad_record', 'That record could not be saved. A linked job or task may have been deleted.');
        }
        return self::get($name, $id, $user);
    }

    public static function patch(string $name, string $id, array $in, array $user): array
    {
        $def = self::def($name);
        $cols = self::toColumns($def, $in, $user['org_id']);
        unset($cols['created_at']);
        if (!$cols) {
            return self::get($name, $id, $user);
        }
        $cols['updated_at'] = now_iso();
        $set = implode(',', array_map(static fn ($c) => "$c = ?", array_keys($cols)));
        $st = Db::get()->prepare('UPDATE ' . $def['table'] . " SET $set WHERE id = ? AND org_id = ?");
        try {
            $st->execute([...array_values($cols), $id, $user['org_id']]);
        } catch (PDOException $e) {
            fail(400, 'bad_record', 'That change could not be saved.');
        }
        if ($st->rowCount() === 0) {
            fail(404, 'not_found', 'That record no longer exists.');
        }
        return self::get($name, $id, $user);
    }

    public static function delete(string $name, string $id, array $user): void
    {
        $def = self::def($name);
        $pdo = Db::get();
        self::get($name, $id, $user); // 404 unless it is this organization's
        // Remove stored files that belong only to attachments being deleted (directly or by cascade).
        $fileIds = [];
        if ($def['table'] === 'attachments') {
            $fileIds = self::col('SELECT file_id FROM attachments WHERE id = ?', [$id]);
        } elseif ($def['table'] === 'tasks') {
            $fileIds = self::col('SELECT file_id FROM attachments WHERE task_id = ?', [$id]);
        } elseif ($def['table'] === 'jobs') {
            $fileIds = self::col('SELECT file_id FROM attachments WHERE job_id = ?', [$id]);
        }
        $pdo->prepare('DELETE FROM ' . $def['table'] . ' WHERE id = ?')->execute([$id]);
        foreach (array_filter($fileIds) as $fid) {
            Files::deleteIfUnused($fid);
        }
    }

    private static function col(string $sql, array $args): array
    {
        $st = Db::get()->prepare($sql);
        $st->execute($args);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }
}

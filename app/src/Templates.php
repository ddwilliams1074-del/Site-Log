<?php
declare(strict_types=1);

/**
 * Job types: built-in ones from app/templates/*.json (same for every company) plus
 * job types a company saves itself (job_templates table).
 * Stages format: [{name, tasks: [{title, who, detail?}]}]
 */
final class Templates
{
    private const MAX_STAGES = 60;
    private const MAX_TASKS = 600;

    public static function list(array $user): array
    {
        $out = [];
        foreach (glob(SITELOG_ROOT . '/app/templates/*.json') ?: [] as $file) {
            $t = json_decode((string) file_get_contents($file), true);
            if (!is_array($t) || empty($t['name'])) {
                continue;
            }
            $out[] = ['id' => 'builtin:' . basename($file, '.json'), 'name' => $t['name'], 'description' => $t['description'] ?? '',
                'builtIn' => true, 'stages' => self::clean($t['stages'] ?? [])];
        }
        usort($out, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        $st = Db::get()->prepare('SELECT * FROM job_templates WHERE org_id = ? ORDER BY name');
        $st->execute([$user['org_id']]);
        foreach ($st->fetchAll() as $r) {
            $out[] = ['id' => $r['id'], 'name' => $r['name'], 'description' => $r['description'], 'builtIn' => false,
                'stages' => self::clean(json_decode($r['stages'], true) ?: [])];
        }
        return $out;
    }

    public static function save(array $user, array $in): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            fail(400, 'bad_template', 'Give the job type a name.');
        }
        $stages = self::clean($in['stages'] ?? []);
        if (!$stages) {
            fail(400, 'bad_template', 'Add at least one stage.');
        }
        $id = new_id();
        $t = now_iso();
        Db::get()->prepare('INSERT INTO job_templates (id, org_id, name, description, stages, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$id, $user['org_id'], mb_substr($name, 0, 120), mb_substr(trim((string) ($in['description'] ?? '')), 0, 500),
                json_encode($stages, JSON_UNESCAPED_UNICODE), $user['id'], $t, $t]);
        return ['id' => $id, 'name' => $name, 'builtIn' => false, 'stages' => $stages];
    }

    public static function delete(array $user, string $id): void
    {
        $st = Db::get()->prepare('DELETE FROM job_templates WHERE id = ? AND org_id = ?');
        $st->execute([$id, $user['org_id']]);
        if ($st->rowCount() === 0) {
            fail(404, 'not_found', 'Only job types you saved yourself can be deleted.');
        }
    }

    /** Validates and trims a stages list; drops empty stages and blank tasks. */
    public static function clean($stages): array
    {
        if (!is_array($stages)) {
            fail(400, 'bad_stages', 'The stages list is not valid.');
        }
        $out = [];
        $count = 0;
        foreach (array_slice($stages, 0, self::MAX_STAGES) as $s) {
            if (!is_array($s)) {
                continue;
            }
            $name = mb_substr(trim((string) ($s['name'] ?? '')), 0, 120);
            $tasks = [];
            foreach ((array) ($s['tasks'] ?? []) as $t) {
                if (!is_array($t)) {
                    continue;
                }
                $title = mb_substr(trim((string) ($t['title'] ?? '')), 0, 300);
                if ($title === '' || ++$count > self::MAX_TASKS) {
                    continue;
                }
                $tasks[] = ['title' => $title, 'who' => mb_substr(trim((string) ($t['who'] ?? '')), 0, 120),
                    'detail' => mb_substr(trim((string) ($t['detail'] ?? '')), 0, 2000)];
            }
            if ($name === '' && !$tasks) {
                continue;
            }
            $out[] = ['name' => $name !== '' ? $name : 'Stage ' . (count($out) + 1), 'tasks' => $tasks];
        }
        return $out;
    }

    /** Creates a job and all its stages' tasks in one step. */
    public static function createJob(array $user, array $in): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            fail(400, 'bad_job', 'Give the job a name.');
        }
        $stages = self::clean($in['stages'] ?? []);
        $id = isset($in['id']) && valid_id($in['id']) ? $in['id'] : new_id();
        $pdo = Db::get();
        $pdo->beginTransaction();
        try {
            $sort = (int) $pdo->query('SELECT COUNT(*) FROM jobs WHERE org_id = ' . $pdo->quote($user['org_id']))->fetchColumn() + 1;
            $job = Resources::put('jobs', $id, ['name' => $name, 'address' => trim((string) ($in['address'] ?? '')),
                'jobType' => mb_substr((string) ($in['jobType'] ?? ''), 0, 120), 'status' => 'active', 'sort' => $sort, 'createdAt' => now_iso()], $user);
            $t = now_iso();
            $ins = $pdo->prepare('INSERT INTO tasks (id, org_id, job_id, stage, stage_order, sort_order, title, detail, who, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($stages as $si => $s) {
                foreach ($s['tasks'] as $ti => $task) {
                    $ins->execute([new_id(), $user['org_id'], $id, $s['name'], $si + 1, $ti + 1, $task['title'], $task['detail'], $task['who'], $t, $t]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $job;
    }
}

<?php
// Generic, whitelisted data endpoint used by js/supabase-client.js.
// Request (POST JSON):
// { table, action: select|insert|update|delete|upsert,
//   columns: "a, b" | "*", filters: [[col, op, value]], order: [[col, asc, nullsFirst]],
//   limit, count: "exact", head: bool, values: {..} | [{..}], onConflict: "col" }

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Use POST', 405);
require_same_origin();

$req = read_json_body();
$tableName = $req['table'] ?? '';
$action = $req['action'] ?? 'select';

if (!isset(TABLES[$tableName])) json_error("Unknown table: $tableName", 404);
try { ensure_schema(); } catch (Throwable $e) { error_log('QT ensure_schema: ' . $e->getMessage()); }
$T = TABLES[$tableName];
$cols = $T['cols'];
$admin = is_admin();

const IMAGE_TABLES = ['news_posts', 'events', 'gallery_images', 'event_images'];

function q(string $ident): string { return '`' . str_replace('`', '', $ident) . '`'; }

function check_col(string $c, array $cols): string {
    $c = trim($c);
    if (!isset($cols[$c])) json_error("Unknown column: $c", 400);
    return $c;
}

// ---- WHERE builder ----
function build_where(array $filters, array $cols, array &$params): string {
    $ops = ['eq' => '=', 'neq' => '<>', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<=', 'like' => 'LIKE', 'ilike' => 'LIKE'];
    $parts = [];
    foreach ($filters as $f) {
        if (!is_array($f) || count($f) < 3) json_error('Bad filter');
        [$c, $op, $v] = $f;
        $c = check_col((string)$c, $cols);
        if ($op === 'is') {
            $parts[] = q($c) . ($v === null ? ' IS NULL' : ' IS NOT NULL');
        } elseif ($op === 'in') {
            if (!is_array($v) || !$v) { $parts[] = '0'; continue; }
            $ph = [];
            foreach ($v as $item) { $params[] = cast_in($item, $cols[$c]); $ph[] = '?'; }
            $parts[] = q($c) . ' IN (' . implode(',', $ph) . ')';
        } elseif (isset($ops[$op])) {
            if ($v === null) { $parts[] = q($c) . ($op === 'neq' ? ' IS NOT NULL' : ' IS NULL'); continue; }
            $params[] = cast_in($v, $cols[$c]);
            $parts[] = q($c) . ' ' . $ops[$op] . ' ?';
        } else {
            json_error("Unsupported filter operator: $op");
        }
    }
    return $parts ? ' WHERE ' . implode(' AND ', $parts) : '';
}

function clean_values(array $row, array $cols, ?array $allowed): array {
    $out = [];
    foreach ($row as $k => $v) {
        if (!isset($cols[$k])) json_error("Unknown column: $k");
        if ($allowed !== null && !in_array($k, $allowed, true)) json_error("Not allowed to set $k", 403);
        $out[$k] = cast_in($v, $cols[$k]);
    }
    return $out;
}

function db_error(PDOException $e): void {
    $info = $e->errorInfo;
    if (($info[1] ?? 0) == 1062) json_error('Duplicate value', 409, '23505'); // same code Supabase used
    error_log('QT API DB error: ' . $e->getMessage());
    json_error('Database error', 500);
}

$filters = $req['filters'] ?? [];
if (!is_array($filters)) json_error('Bad filters');

try {
    switch ($action) {
        case 'select': {
            $publicRule = $T['public_select'] ?? false;
            if (!$admin && !$publicRule) json_error('Not authorised', 401);
            if (!$admin && $publicRule === 'published') $filters[] = ['is_published', 'eq', true];

            $colSpec = trim((string)($req['columns'] ?? '*'));
            if ($colSpec === '*' || $colSpec === '') {
                $selectCols = array_keys($cols);
            } else {
                $selectCols = array_map(fn($c) => check_col($c, $cols), explode(',', $colSpec));
            }

            $params = [];
            $where = build_where($filters, $cols, $params);

            $result = ['data' => null, 'count' => null];

            if (($req['count'] ?? null) === 'exact') {
                $st = db()->prepare('SELECT COUNT(*) FROM ' . q($tableName) . $where);
                $st->execute($params);
                $result['count'] = (int)$st->fetchColumn();
            }
            if (!empty($req['head'])) json_out($result);

            $sql = 'SELECT ' . implode(', ', array_map('q', $selectCols)) . ' FROM ' . q($tableName) . $where;

            $order = $req['order'] ?? [];
            if ($order) {
                $ob = [];
                foreach ($order as $o) {
                    $c = check_col((string)$o[0], $cols);
                    $asc = !empty($o[1]);
                    $nullsFirst = array_key_exists(2, $o) && $o[2] !== null ? (bool)$o[2] : !$asc; // Postgres default
                    $ob[] = q($c) . ' IS NULL ' . ($nullsFirst ? 'DESC' : 'ASC');
                    $ob[] = q($c) . ($asc ? ' ASC' : ' DESC');
                }
                $sql .= ' ORDER BY ' . implode(', ', $ob);
            }
            if (isset($req['limit'])) $sql .= ' LIMIT ' . max(0, (int)$req['limit']);

            $st = db()->prepare($sql);
            $st->execute($params);
            $result['data'] = array_map(fn($r) => cast_out($r, $cols), $st->fetchAll());
            json_out($result);
        }

        case 'insert':
        case 'upsert': {
            $values = $req['values'] ?? null;
            if (!is_array($values) || !$values) json_error('No values');
            $rows = array_is_list($values) ? $values : [$values];

            $allowed = null;
            if (!$admin) {
                if ($action === 'upsert' || empty($T['public_insert'])) json_error('Not authorised', 401);
                $allowed = $T['public_insert'];
                if (count($rows) > 1) json_error('One row at a time', 400);
            }

            $pk = $T['pk'];
            $inserted = [];
            db()->beginTransaction();
            foreach ($rows as $row) {
                if (!is_array($row)) json_error('Bad row');
                $clean = clean_values($row, $cols, $allowed);
                if ($pk === 'id' && empty($clean['id'])) $clean['id'] = uuid4();

                if (!$admin) {
                    // Basic validation for the public forms.
                    if (isset($clean['email']) && !filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) json_error('Please enter a valid email address.', 422);
                    foreach ($clean as $k => $v) if (is_string($v) && mb_strlen($v) > 5000) json_error("$k is too long", 422);
                    if ($tableName === 'enquiries' && (empty($clean['name']) || empty($clean['message']))) json_error('Name and message are required.', 422);
                }

                $keys = array_keys($clean);
                $sql = 'INSERT INTO ' . q($tableName) . ' (' . implode(',', array_map('q', $keys)) . ') VALUES (' . implode(',', array_fill(0, count($keys), '?')) . ')';
                if ($action === 'upsert') {
                    $upd = array_filter($keys, fn($k) => $k !== $pk);
                    $sql .= ' ON DUPLICATE KEY UPDATE ' . ($upd ? implode(', ', array_map(fn($k) => q($k) . ' = VALUES(' . q($k) . ')', $upd)) : q($pk) . ' = ' . q($pk));
                }
                db()->prepare($sql)->execute(array_values($clean));
                $inserted[] = $clean[$pk] ?? null;
            }
            db()->commit();
            json_out(['data' => $admin ? $inserted : null, 'count' => count($inserted)], 201);
        }

        case 'update': {
            if (!$admin) json_error('Not authorised', 401);
            if (!$filters) json_error('Update needs a filter');
            $clean = clean_values($req['values'] ?? [], $cols, null);
            unset($clean[$T['pk']]);
            if (!$clean) json_error('No values');
            $params = array_values($clean);
            $set = implode(', ', array_map(fn($k) => q($k) . ' = ?', array_keys($clean)));
            $where = build_where($filters, $cols, $params);
            $st = db()->prepare('UPDATE ' . q($tableName) . " SET $set" . $where);
            $st->execute($params);
            $n = $st->rowCount();
            if (in_array($tableName, IMAGE_TABLES, true)) cleanup_unused_uploads();
            json_out(['data' => null, 'count' => $n]);
        }

        case 'delete': {
            if (!$admin) json_error('Not authorised', 401);
            if (!$filters) json_error('Delete needs a filter');
            $params = [];
            $where = build_where($filters, $cols, $params);
            $st = db()->prepare('DELETE FROM ' . q($tableName) . $where);
            $st->execute($params);
            $n = $st->rowCount();
            if (in_array($tableName, IMAGE_TABLES, true)) cleanup_unused_uploads();
            json_out(['data' => null, 'count' => $n]);
        }

        default:
            json_error("Unknown action: $action");
    }
} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    db_error($e);
}

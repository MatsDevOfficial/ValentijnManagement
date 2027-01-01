<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

function db(): SQLite3
{
    static $connection = null;
    if ($connection instanceof SQLite3) {
        return $connection;
    }

    $path = db_path();
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Kan gegevensmap niet aanmaken.');
    }

    $db = new SQLite3($path, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA journal_mode = WAL');

    $schema = file_get_contents(__DIR__ . '/../schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Kan schema.sql niet lezen.');
    }
    $db->exec($schema);
    migrate_schema($db);

    $connection = $db;
    return $connection;
}

/**
 * Voeg nieuwe kolommen toe aan bestaande databases zonder bestaande gegevens te wijzigen.
 * Kolommen die al bestaan worden met rust gelaten.
 */
function migrate_schema(SQLite3 $db): void
{
    $columns = [];
    $info = $db->query('PRAGMA table_info(cards)');
    while (($row = $info->fetchArray(SQLITE3_ASSOC)) !== false) {
        $columns[$row['name']] = true;
    }
    $info->finalize();

    if (!isset($columns['anonymous'])) {
        $db->exec('ALTER TABLE cards ADD COLUMN anonymous INTEGER NOT NULL DEFAULT 0 CHECK (anonymous IN (0, 1))');
    }
    if (!isset($columns['held_at'])) {
        $db->exec('ALTER TABLE cards ADD COLUMN held_at TEXT');
    }
    if (!isset($columns['held_by'])) {
        $db->exec('ALTER TABLE cards ADD COLUMN held_by INTEGER REFERENCES users(id)');
    }
    $db->exec('CREATE INDEX IF NOT EXISTS idx_cards_held ON cards (held_at)');
}

/**
 * Voer een query uit met uitsluitend gebonden parameters.
 * $params is een array [':naam' => waarde] of [1 => waarde].
 */
function query(string $sql, array $params = []): SQLite3Result
{
    $stmt = db()->prepare($sql);
    if (!$stmt instanceof SQLite3Stmt) {
        throw new RuntimeException('Query kon niet worden voorbereid.');
    }

    foreach ($params as $key => $value) {
        $type = match (true) {
            $value === null => SQLITE3_NULL,
            is_int($value) => SQLITE3_INTEGER,
            is_float($value) => SQLITE3_FLOAT,
            is_bool($value) => SQLITE3_INTEGER,
            default => SQLITE3_TEXT,
        };
        $param = is_int($key) ? $key + 1 : (str_starts_with($key, ':') ? $key : ':' . $key);
        if ($stmt->bindValue($param, $value, $type) === false) {
            throw new RuntimeException('Parameter kon niet worden gebonden.');
        }
    }

    $result = $stmt->execute();
    if (!$result instanceof SQLite3Result) {
        throw new RuntimeException('Query kon niet worden uitgevoerd.');
    }
    return $result;
}

function fetch_all(string $sql, array $params = []): array
{
    $result = query($sql, $params);
    $rows = [];
    while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
        $rows[] = $row;
    }
    $result->finalize();
    return $rows;
}

function fetch_one(string $sql, array $params = []): ?array
{
    $result = query($sql, $params);
    $row = $result->fetchArray(SQLITE3_ASSOC);
    $result->finalize();
    return is_array($row) ? $row : null;
}

function transaction(callable $fn): mixed
{
    $db = db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $result = $fn();
        $db->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

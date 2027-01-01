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
    $userColumns = table_columns($db, 'users');
    if (!isset($userColumns['approved'])) {
        $db->exec('ALTER TABLE users ADD COLUMN approved INTEGER NOT NULL DEFAULT 1 CHECK (approved IN (0, 1))');
    }
    if (!isset($userColumns['class_name'])) {
        $db->exec("ALTER TABLE users ADD COLUMN class_name TEXT NOT NULL DEFAULT ''");
    }

    $cardColumns = table_columns($db, 'cards');
    if (!isset($cardColumns['anonymous'])) {
        $db->exec('ALTER TABLE cards ADD COLUMN anonymous INTEGER NOT NULL DEFAULT 0 CHECK (anonymous IN (0, 1))');
    }
    if (!isset($cardColumns['recipient_class'])) {
        $db->exec("ALTER TABLE cards ADD COLUMN recipient_class TEXT NOT NULL DEFAULT ''");
    }
    if (!isset($cardColumns['held_at'])) {
        $db->exec('ALTER TABLE cards ADD COLUMN held_at TEXT');
    }
    if (!isset($cardColumns['held_by'])) {
        $db->exec('ALTER TABLE cards ADD COLUMN held_by INTEGER REFERENCES users(id)');
    }
    $db->exec('CREATE INDEX IF NOT EXISTS idx_users_approved ON users (approved, active)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_cards_held ON cards (held_at)');

    if (function_exists('name_keys_for')) {
        $users = $db->query('SELECT id, first_name, last_name FROM users');
        $insert = $db->prepare('INSERT OR IGNORE INTO user_name_keys (user_id, name_key) VALUES (:id, :key)');
        if (!$insert instanceof SQLite3Stmt) {
            throw new RuntimeException('Naamindex kon niet worden voorbereid.');
        }
        while (($user = $users->fetchArray(SQLITE3_ASSOC)) !== false) {
            foreach (name_keys_for((string) $user['first_name'], (string) $user['last_name']) as $key) {
                $insert->reset();
                $insert->bindValue(':id', (int) $user['id'], SQLITE3_INTEGER);
                $insert->bindValue(':key', $key, SQLITE3_TEXT);
                $insert->execute()->finalize();
            }
        }
        $users->finalize();
    }
}

/** @return array<string, bool> */
function table_columns(SQLite3 $db, string $table): array
{
    $allowed = ['users', 'cards'];
    if (!in_array($table, $allowed, true)) {
        throw new InvalidArgumentException('Ongeldige tabelnaam voor schema-inspectie.');
    }
    $columns = [];
    $info = $db->query('PRAGMA table_info(' . $table . ')');
    while (($row = $info->fetchArray(SQLITE3_ASSOC)) !== false) {
        $columns[(string) $row['name']] = true;
    }
    $info->finalize();
    return $columns;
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

<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

final class UserRepository
{
    public static function find_by_id(int $id): ?array
    {
        return fetch_one(
            'SELECT id, first_name, last_name, role, active, approved, class_name, created_at
             FROM users WHERE id = :id AND active = 1',
            [':id' => $id]
        );
    }

    public static function find_by_name(string $first, string $last): ?array
    {
        return fetch_one(
            'SELECT id, first_name, last_name, role, password_hash, active, approved
             FROM users
             WHERE first_name = :first COLLATE NOCASE
               AND last_name = :last COLLATE NOCASE
               AND active = 1 AND approved = 1',
            [':first' => $first, ':last' => $last]
        );
    }

    public static function list_all(): array
    {
        return fetch_all(
            'SELECT id, first_name, last_name, role, active, approved, class_name, created_at
             FROM users
             ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE'
        );
    }

    public static function create(
        string $first,
        string $last,
        string $role,
        string $password,
        string $className = '',
        bool $approved = true
    ): int
    {
        return transaction(static fn(): int => self::create_in_transaction(
            $first,
            $last,
            $role,
            $password,
            $className,
            $approved
        ));
    }

    /**
     * Create an account inside a caller-owned transaction, for atomic invitation redemption.
     */
    public static function create_in_transaction(
        string $first,
        string $last,
        string $role,
        string $password,
        string $className = '',
        bool $approved = true
    ): int {
        $first = trim($first);
        $last = trim($last);
        $className = trim($className);
        if ($first === '' || mb_strlen($first, 'UTF-8') > 60
            || $last === '' || mb_strlen($last, 'UTF-8') > 60) {
            throw new ValidationException('Vul een voor- en achternaam in (maximaal 60 tekens).');
        }
        if (mb_strlen($className, 'UTF-8') > 60) {
            throw new ValidationException('De klas mag maximaal 60 tekens bevatten.');
        }
        if (!in_array($role, ['seller', 'admin'], true)) {
            throw new ValidationException('Ongeldige rol.');
        }
        if (strlen($password) < 8 || strlen($password) > 128) {
            throw new ValidationException('Het wachtwoord moet minimaal 8 tekens lang zijn.');
        }

        $existing = fetch_one(
            'SELECT id FROM users
             WHERE first_name = :first COLLATE NOCASE AND last_name = :last COLLATE NOCASE',
            [':first' => $first, ':last' => $last]
        );
        if ($existing !== null) {
            throw new ValidationException('Er bestaat al een account met deze voor- en achternaam.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new RuntimeException('Wachtwoord kon niet worden gehasht.');
        }

        query(
            'INSERT INTO users (first_name, last_name, role, password_hash, active, approved, class_name, created_at)
             VALUES (:first, :last, :role, :hash, 1, :approved, :class_name, :now)',
            [
                ':first' => $first,
                ':last' => $last,
                ':role' => $role,
                ':hash' => $hash,
                ':approved' => $approved ? 1 : 0,
                ':class_name' => $className,
                ':now' => gmdate('Y-m-d H:i:s'),
            ]
        );
        $id = (int) db()->lastInsertRowID();
        self::sync_name_keys($id, $first, $last);
        return $id;
    }

    public static function sync_name_keys(int $userId, string $first, string $last): void
    {
        query('DELETE FROM user_name_keys WHERE user_id = :id', [':id' => $userId]);
        foreach (name_keys_for($first, $last) as $key) {
            query(
                'INSERT OR IGNORE INTO user_name_keys (user_id, name_key) VALUES (:id, :key)',
                [':id' => $userId, ':key' => $key]
            );
        }
    }

    public static function set_active(int $id, bool $active): void
    {
        $user = fetch_one('SELECT id, role FROM users WHERE id = :id', [':id' => $id]);
        if ($user === null) {
            throw new ValidationException('Account niet gevonden.');
        }
        if (!$active && $user['role'] === 'admin' && self::count_active_admins() <= 1) {
            throw new ValidationException('Er moet minimaal één actieve beheerder blijven.');
        }
        query('UPDATE users SET active = :active WHERE id = :id', [
            ':active' => $active ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public static function set_approved(int $id, bool $approved): void
    {
        $user = fetch_one('SELECT id, role FROM users WHERE id = :id', [':id' => $id]);
        if ($user === null || $user['role'] !== 'seller') {
            throw new ValidationException('Verkopersaccount niet gevonden.');
        }
        query('UPDATE users SET approved = :approved WHERE id = :id', [
            ':approved' => $approved ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public static function set_password(int $id, string $password): void
    {
        if (strlen($password) < 8 || strlen($password) > 128) {
            throw new ValidationException('Het wachtwoord moet minimaal 8 tekens lang zijn.');
        }
        $user = fetch_one('SELECT id FROM users WHERE id = :id', [':id' => $id]);
        if ($user === null) {
            throw new ValidationException('Account niet gevonden.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new RuntimeException('Wachtwoord kon niet worden gehasht.');
        }
        query('UPDATE users SET password_hash = :hash WHERE id = :id', [
            ':hash' => $hash,
            ':id' => $id,
        ]);
    }

    public static function change_password(int $id, string $currentPassword, string $newPassword): void
    {
        $user = fetch_one('SELECT password_hash FROM users WHERE id = :id AND active = 1 AND approved = 1', [
            ':id' => $id,
        ]);
        if ($user === null || !password_verify($currentPassword, (string) $user['password_hash'])) {
            throw new ValidationException('Het huidige wachtwoord is onjuist.');
        }
        self::set_password($id, $newPassword);
    }

    public static function count_active_admins(): int
    {
        $row = fetch_one("SELECT COUNT(*) AS n FROM users WHERE role = 'admin' AND active = 1");
        return (int) ($row['n'] ?? 0);
    }
}

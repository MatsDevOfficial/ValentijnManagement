<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

final class InvitationRepository
{
    public static function is_valid(string $token): bool
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1) {
            return false;
        }
        return fetch_one(
            'SELECT id FROM invitations
             WHERE token_hash = :hash AND expires_at >= :now
               AND used_at IS NULL AND revoked_at IS NULL',
            [':hash' => hash('sha256', $token), ':now' => time()]
        ) !== null;
    }

    public static function create(int $adminId): string
    {
        $token = bin2hex(random_bytes(32));
        $now = time();
        query(
            'INSERT INTO invitations (token_hash, created_by, created_at, expires_at)
             VALUES (:hash, :created_by, :created_at, :expires_at)',
            [
                ':hash' => hash('sha256', $token),
                ':created_by' => $adminId,
                ':created_at' => $now,
                ':expires_at' => $now + 7 * 24 * 60 * 60,
            ]
        );

        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $directory = rtrim(dirname($script), '/.');
        $path = ($directory === '' ? '' : $directory) . '/' . basename($script);
        $baseUrl = getenv('VALENTIJN_BASE_URL');
        if (is_string($baseUrl) && trim($baseUrl) !== '') {
            $baseUrl = rtrim(trim($baseUrl), '/');
            $parts = parse_url($baseUrl);
            if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
                || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || isset($parts['query']) || isset($parts['fragment'])) {
                throw new RuntimeException('VALENTIJN_BASE_URL is ongeldig.');
            }
            $path = rtrim((string) ($parts['path'] ?? ''), '/') . $path;
            $baseUrl = $parts['scheme'] . '://' . $parts['host']
                . (isset($parts['port']) ? ':' . $parts['port'] : '');
        } else {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            if (preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?(?::[0-9]{1,5})?\z/D', $host) === 1) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $baseUrl = $scheme . '://' . $host;
            } else {
                $baseUrl = '';
            }
        }
        return $baseUrl . $path . '?view=register&token=' . rawurlencode($token);
    }

    public static function register(
        string $token,
        string $first,
        string $last,
        string $className,
        string $password
    ): int {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1) {
            throw new ValidationException('Deze uitnodigingslink is ongeldig of verlopen.');
        }

        return transaction(static function () use ($token, $first, $last, $className, $password): int {
            $now = time();
            $hash = hash('sha256', $token);
            $invitation = fetch_one(
                'SELECT id FROM invitations
                 WHERE token_hash = :hash AND expires_at >= :now
                   AND used_at IS NULL AND revoked_at IS NULL',
                [':hash' => $hash, ':now' => $now]
            );
            if ($invitation === null) {
                throw new ValidationException('Deze uitnodigingslink is ongeldig, verlopen of al gebruikt.');
            }

            query(
                'UPDATE invitations SET used_at = :now
                 WHERE id = :id AND used_at IS NULL AND revoked_at IS NULL AND expires_at >= :now',
                [':now' => $now, ':id' => (int) $invitation['id']]
            );
            if (db()->changes() !== 1) {
                throw new ValidationException('Deze uitnodigingslink is ongeldig, verlopen of al gebruikt.');
            }

            return UserRepository::create_in_transaction(
                $first,
                $last,
                'seller',
                $password,
                $className,
                false
            );
        });
    }

    public static function list_all(): array
    {
        return fetch_all(
            'SELECT i.id, i.created_at, i.expires_at, i.used_at, i.revoked_at,
                    u.first_name || \' \' || u.last_name AS created_by_name
             FROM invitations i
             JOIN users u ON u.id = i.created_by
             ORDER BY i.created_at DESC, i.id DESC'
        );
    }

    public static function revoke(int $id): bool
    {
        query(
            'UPDATE invitations SET revoked_at = :now
             WHERE id = :id AND used_at IS NULL AND revoked_at IS NULL AND expires_at >= :now',
            [':now' => time(), ':id' => $id]
        );
        return db()->changes() === 1;
    }
}

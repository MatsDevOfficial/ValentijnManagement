<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

final class Auth
{
    public static function user(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        if (!is_int($id) || $id <= 0) {
            return null;
        }
        $user = UserRepository::find_by_id($id);
        if ($user === null || (int) $user['approved'] !== 1) {
            self::logout();
            return null;
        }
        return $user;
    }

    public static function login(string $first, string $last, string $password): bool
    {
        if (login_rate_limited()) {
            throw new ValidationException('Te veel mislukte inlogpogingen. Probeer het over 15 minuten opnieuw.');
        }

        $user = UserRepository::find_by_name(trim($first), trim($last));
        if ($user === null || !password_verify($password, $user['password_hash']) || (int) $user['active'] !== 1) {
            record_failed_login();
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        rotate_csrf();
        clear_failed_logins();
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'],
            ]);
        }
        session_destroy();
        session_start();
        rotate_csrf();
    }

    public static function require_user(): array
    {
        $user = self::user();
        if ($user === null) {
            redirect('index.php?view=login');
        }
        return $user;
    }

    public static function require_admin(): array
    {
        $user = self::require_user();
        if ($user['role'] !== 'admin') {
            http_response_code(403);
            exit('Geen toegang: alleen beheerders mogen accounts beheren.');
        }
        return $user;
    }
}

<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    define('VALENTIJN_APP', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/invitations.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/auth.php';

security_headers();

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $https,
        'samesite' => 'Strict',
    ]);
    session_name('valentijn_session');
    session_start();
}

// Session na 2 uur inactiviteit verversen.
$now = time();
if (isset($_SESSION['last_activity']) && is_int($_SESSION['last_activity']) && $now - $_SESSION['last_activity'] > 7200) {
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
}
$_SESSION['last_activity'] = $now;

csrf_token();

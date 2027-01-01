<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

/** Pad naar de SQLite-database, buiten de webroot. */
function db_path(): string
{
    $path = getenv('VALENTIJN_DB_PATH');
    if (is_string($path) && $path !== '') {
        return $path;
    }
    return __DIR__ . '/../data/valentijn.sqlite';
}

/**
 * Geheim voor HMAC van IP-adressen in de inlog-rate-limiter.
 * Wordt eenmalig aangemaakt in data/ en nooit in de webroot geplaatst.
 */
function app_secret(): string
{
    $fromEnv = getenv('VALENTIJN_SECRET');
    if (is_string($fromEnv) && strlen($fromEnv) >= 32) {
        return $fromEnv;
    }

    $file = dirname(db_path()) . '/app.secret';
    if (is_file($file)) {
        $secret = file_get_contents($file);
        if (is_string($secret) && strlen($secret) >= 32) {
            return $secret;
        }
    }

    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Kan gegevensmap niet aanmaken.');
    }
    $secret = bin2hex(random_bytes(32));
    if (file_put_contents($file, $secret, LOCK_EX) === false) {
        throw new RuntimeException('Kan app-geheim niet opslaan.');
    }
    @chmod($file, 0600);
    return $secret;
}

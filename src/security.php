<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

final class ValidationException extends RuntimeException {}

/** Escape alle dynamische tekst vóór uitvoer in HTML (XSS-bescherming). */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function security_headers(): void
{
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; "
        . "img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'");
}

/** Normaliseer namen voor case-, accent-, punctuatie- en spatie-onafhankelijke vergelijking. */
function normalize_name(string $name): string
{
    $s = mb_strtolower(trim($name), 'UTF-8');
    if (class_exists('Normalizer')) {
        $decomposed = Normalizer::normalize($s, Normalizer::FORM_D);
        if (is_string($decomposed)) {
            $s = $decomposed;
        }
        $s = preg_replace('/\p{M}/u', '', $s) ?? $s;
    } else {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if (is_string($ascii)) {
            $s = $ascii;
        }
    }
    $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? $s;
    return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
}

/** Naamvarianten die als "aan mij gericht" tellen (o.a. "Voornaam Achternaam", omgekeerd, voornaam). */
function name_keys_for(string $first, string $last): array
{
    $keys = [
        normalize_name($first . ' ' . $last),
        normalize_name($last . ' ' . $first),
    ];
    $firstKey = normalize_name($first);
    if (mb_strlen($firstKey, 'UTF-8') >= 3) {
        $keys[] = $firstKey;
    }
    return array_values(array_unique(array_filter($keys, static fn(string $k): bool => $k !== '')));
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function rotate_csrf(): string
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(mixed $token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

function ip_hash(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return hash_hmac('sha256', $ip, app_secret());
}

/** Eenvoudige IP-gebaseerde bruteforce-beperking: max 8 fouten per 15 minuten. */
function login_rate_limited(): bool
{
    $since = time() - 900;
    query('DELETE FROM login_attempts WHERE attempt_time < :since', [':since' => $since]);
    $row = fetch_one(
        'SELECT COUNT(*) AS n FROM login_attempts WHERE ip_hash = :ip AND attempt_time >= :since',
        [':ip' => ip_hash(), ':since' => $since]
    );
    return (int) ($row['n'] ?? 0) >= 8;
}

function record_failed_login(): void
{
    query(
        'INSERT INTO login_attempts (ip_hash, attempt_time) VALUES (:ip, :now)',
        [':ip' => ip_hash(), ':now' => time()]
    );
}

function clear_failed_logins(): void
{
    query('DELETE FROM login_attempts WHERE ip_hash = :ip', [':ip' => ip_hash()]);
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function consume_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

/** Escape LIKE-wildcards zodat zoekopdrachten niet als patroon werken. */
function like_escape(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

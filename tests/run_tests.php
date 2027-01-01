<?php
declare(strict_types=1);

/**
 * Functionele tests via de PHP-ingebouwde webserver.
 * Gebruik: php tests/run_tests.php
 */

define('VALENTIJN_APP', true);
require_once __DIR__ . '/../src/bootstrap.php';

$phpBinary = PHP_BINARY;
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/valentijn-test-' . getmypid();
mkdir($tmp, 0700, true);
$dbPath = $tmp . '/test.sqlite';
putenv('VALENTIJN_DB_PATH=' . $dbPath);
putenv('VALENTIJN_SECRET=' . bin2hex(random_bytes(32)));

$passes = 0;
$failures = [];
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passes, $failures;
    if ($ok) {
        $passes++;
    } else {
        $failures[] = $name . ($detail !== '' ? " ($detail)" : '');
    }
}

// Maak eerst een database met het óude schema en bestaande gegevens,
// en controleer dat de migratie die gegevens volledig behoudt.
$legacy = new SQLite3($dbPath, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
$legacy->enableExceptions(true);
$legacy->exec('PRAGMA foreign_keys = ON');
$legacy->exec(<<<'SQL'
CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name TEXT NOT NULL, last_name TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('seller', 'admin')),
    password_hash TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
    created_at TEXT NOT NULL
);
CREATE UNIQUE INDEX idx_users_name ON users (first_name COLLATE NOCASE, last_name COLLATE NOCASE);
CREATE TABLE user_name_keys (
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name_key TEXT NOT NULL, PRIMARY KEY (user_id, name_key)
);
CREATE TABLE cards (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product TEXT NOT NULL CHECK (product IN ('roos', 'lolly')),
    recipient TEXT NOT NULL, recipient_key TEXT NOT NULL,
    message TEXT NOT NULL DEFAULT '',
    entered_by INTEGER NOT NULL REFERENCES users(id), entered_at TEXT NOT NULL,
    delivered_at TEXT, delivered_by INTEGER REFERENCES users(id)
);
CREATE TABLE login_attempts (ip_hash TEXT NOT NULL, attempt_time INTEGER NOT NULL);
SQL);
$legacy->exec("INSERT INTO users (id, first_name, last_name, role, password_hash, active, created_at)
               VALUES (1, 'Oud', 'Gebruiker', 'seller', 'legacy-hash', 1, '2026-02-01 10:00:00')");
$legacy->exec("INSERT INTO user_name_keys (user_id, name_key) VALUES (1, 'oud gebruiker'), (1, 'gebruiker oud'), (1, 'oud')");
$legacy->exec("INSERT INTO cards (id, product, recipient, recipient_key, message, entered_by, entered_at)
               VALUES (1, 'roos', 'Lisa de Vries', 'lisa de vries', 'Bestaand kaartje', 1, '2026-02-01 10:05:00')");
$legacy->close();

// db() voert de migratie uit.
db();
$legacyCard = fetch_one('SELECT * FROM cards WHERE id = 1');
$legacyColumns = array_column(fetch_all('PRAGMA table_info(cards)'), 'name');
check('migratie behoudt bestaand kaartje', $legacyCard !== null
    && $legacyCard['message'] === 'Bestaand kaartje'
    && $legacyCard['recipient'] === 'Lisa de Vries');
check('migratie behoudt bestaande gebruiker', UserRepository::find_by_name('Oud', 'Gebruiker') !== null);
check('migratie voegt nieuwe kolommen toe', in_array('anonymous', $legacyColumns, true)
    && in_array('held_at', $legacyColumns, true)
    && in_array('held_by', $legacyColumns, true)
    && in_array('recipient_class', $legacyColumns, true));
check('migratie zet anoniem standaard op niet-anoniem', (int) $legacyCard['anonymous'] === 0
    && $legacyCard['held_at'] === null && $legacyCard['held_by'] === null
    && $legacyCard['recipient_class'] === '');
check('migratie keurt bestaande accounts goed en houdt klas leeg', (int) UserRepository::find_by_id(1)['approved'] === 1
    && UserRepository::find_by_id(1)['class_name'] === '');

$adminId = UserRepository::create('Eva', 'Baas', 'admin', 'AdminPass123!');
$lisaId = UserRepository::create('Lisa', 'de Vries', 'seller', 'SellerPass123!');
$tomId = UserRepository::create('Tom', 'Jansen', 'seller', 'SellerPass123!');
SettingsRepository::save_configuration('2.00', '1.00', '');

// Kaartjes rechtstreeks in de database plaatsen (zonder de self-check van create()).
$seed = static function (string $product, string $recipient, string $message, int $enteredBy): int {
    query(
        'INSERT INTO cards (product, recipient, recipient_key, message, entered_by, entered_at)
         VALUES (:product, :recipient, :key, :message, :by, :now)',
        [
            ':product' => $product,
            ':recipient' => $recipient,
            ':key' => normalize_name($recipient),
            ':message' => $message,
            ':by' => $enteredBy,
            ':now' => gmdate('Y-m-d H:i:s'),
        ]
    );
    return (int) db()->lastInsertRowID();
};
$c1 = $seed('roos', 'Lisa de Vries', 'Aan Lisa', $tomId);
$c2 = $seed('lolly', 'de Vries, Lisa', 'Tweede voor Lisa', $tomId);
$c3 = $seed('roos', 'Lisa', 'Derde', $tomId);
$c4 = $seed('roos', 'Sanne Bakker', "<script>alert('xss')</script> & \"quote\"", $tomId);
$c5 = $seed('lolly', 'Bram de Vries', "'; DROP TABLE cards; --", $lisaId);
$c6 = $seed('roos', 'Sanne Bakker', 'Nog een roos', $lisaId);

// Vrije poort kiezen.
$probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($probe === false) {
    fwrite(STDERR, "Geen poort beschikbaar: $errstr\n");
    exit(1);
}
$address = stream_socket_get_name($probe, false);
fclose($probe);
$port = (int) substr($address, strrpos($address, ':') + 1);
$base = "http://127.0.0.1:$port";

$server = proc_open(
    [$phpBinary, '-S', "127.0.0.1:$port", '-t', $root . '/public'],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    $root,
    getenv()
);
if (!is_resource($server)) {
    fwrite(STDERR, "Webserver kon niet starten.\n");
    exit(1);
}

// Wachten tot de server antwoordt.
for ($i = 0; $i < 50; $i++) {
    $sock = @fsockopen('127.0.0.1', $port, $en, $es, 0.1);
    if ($sock !== false) {
        fclose($sock);
        break;
    }
    usleep(100000);
}

function request(string $path, array $post = [], string $cookie = ''): array
{
    global $base;
    $ch = curl_init($base . $path);
    $headers = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($line);
        },
    ]);
    if ($cookie !== '') {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie);
    }
    if ($post !== []) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        throw new RuntimeException('cURL: ' . curl_error($ch));
    }
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $body = substr($raw, (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE));
    curl_close($ch);
    return ['status' => $status, 'body' => $body, 'headers' => $headers];
}

/** Haal het CSRF-token uit een HTML-antwoord. */
function csrf_from(string $html): string
{
    if (preg_match('/name="csrf" value="([a-f0-9]{64})"/', $html, $m) !== 1) {
        throw new RuntimeException('Geen CSRF-token gevonden in antwoord.');
    }
    return $m[1];
}

try {
    $lisaCookie = $tmp . '/lisa.cookie';
    $tomCookie = $tmp . '/tom.cookie';
    $adminCookie = $tmp . '/admin.cookie';

    // 1. Auth- en beveiligingsheaders
    $r = request('/index.php?view=entry');
    check('niet-ingelogd doorverwezen naar login', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', 'view=login'));
    check('CSP-header aanwezig', str_contains($r['headers']['content-security-policy'] ?? '', "default-src 'self'"));
    check('X-Content-Type-Options: nosniff', ($r['headers']['x-content-type-options'] ?? '') === 'nosniff');
    check('X-Frame-Options: DENY', ($r['headers']['x-frame-options'] ?? '') === 'DENY');

    $loginPage = request('/index.php?view=login', [], $lisaCookie);
    check('cookie HttpOnly', str_contains($loginPage['headers']['set-cookie'] ?? '', 'HttpOnly'));
    check('cookie SameSite=Strict', str_contains($loginPage['headers']['set-cookie'] ?? '', 'SameSite=Strict'));
    $csrfLogin = csrf_from($loginPage['body']);

    // 2. CSRF op POST
    $r = request('/index.php', ['action' => 'login', 'first_name' => 'Lisa', 'last_name' => 'de Vries', 'password' => 'SellerPass123!'], $lisaCookie);
    check('POST zonder CSRF geweigerd', $r['status'] === 403);

    // 3. SQL-injectie bij inloggen en fout wachtwoord
    $r = request('/index.php', [
        'csrf' => $csrfLogin, 'action' => 'login',
        'first_name' => "' OR '1'='1", 'last_name' => "' OR '1'='1", 'password' => 'x',
    ], $lisaCookie);
    check('SQL-injectie bij login faalt', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', 'view=login'));
    $loginPage = request('/index.php?view=login', [], $lisaCookie);
    check('inlogfout toont melding', str_contains($loginPage['body'], 'Onjuiste voornaam'));
    $csrfLogin = csrf_from($loginPage['body']);

    // 4. Inloggen als Lisa
    $r = request('/index.php', [
        'csrf' => $csrfLogin, 'action' => 'login',
        'first_name' => 'lisa', 'last_name' => 'DE VRIES', 'password' => 'SellerPass123!',
    ], $lisaCookie);
    check('inloggen met hoofdletter/onbeklemtoonde naam slaagt', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', 'view=entry'));

    $entryPage = request('/index.php?view=entry', [], $lisaCookie);
    check('inlogpagina toont invoerformulier', str_contains($entryPage['body'], 'Kaartje invoeren'));
    $csrfLisa = csrf_from($entryPage['body']);
    query('DELETE FROM settings');
    $noPricePage = request('/index.php?view=entry', [], $lisaCookie);
    check('verkoper ziet dat prijzen eerst moeten worden ingesteld',
        str_contains($noPricePage['body'], 'prijzen van rozen en lolly') && str_contains($noPricePage['body'], 'disabled'));
    $cardCountWithoutPrices = (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0);
    $r = request('/index.php', [
        'csrf' => csrf_from($noPricePage['body']), 'action' => 'card_create',
        'product' => 'roos', 'recipient' => 'Sanne Bakker', 'sender' => 'Test',
    ], $lisaCookie);
    check('kaartje kan niet zonder ingestelde prijzen worden ingevoerd', $r['status'] === 303
        && (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $cardCountWithoutPrices);
    SettingsRepository::save_configuration('2.00', '1.00', '');
    $entryPage = request('/index.php?view=entry', [], $lisaCookie);
    $csrfLisa = csrf_from($entryPage['body']);

    // 5. Zelfgericht filter in het bezorgoverzicht
    $overview = request('/index.php?view=overview', [], $lisaCookie);
    check('bezorgoverzicht toont andermans kaartjes', $overview['status'] === 200 && str_contains($overview['body'], 'Sanne Bakker'));
    check('zelfgericht kaartje (volledige naam) verborgen', !str_contains($overview['body'], 'Aan Lisa') && !preg_match('/<h2>Lisa de Vries\b/u', $overview['body']));
    check('zelfgericht kaartje (omgekeerde naam) verborgen', !str_contains($overview['body'], 'Tweede voor Lisa') && !preg_match('/<h2>de Vries, Lisa\b/u', $overview['body']));
    check('zelfgericht kaartje (alleen voornaam) verborgen', !str_contains($overview['body'], 'Derde') && !preg_match('/<h2>Lisa\s*</u', $overview['body']));
    $stats = CardRepository::stats($lisaId);
    check('statistieken sluiten zelfgerichte kaartjes uit', $stats['total'] === 3, 'total=' . $stats['total']);

    // 6. Zelf-filter ook bij schrijfacties (ID-raden)
    $r = request('/index.php', ['csrf' => $csrfLisa, 'action' => 'delivery_set', 'card_id' => (string) $c1, 'done' => '1'], $lisaCookie);
    check(' zelfgericht kaartje kan niet worden afgevinkt', $r['status'] === 403);
    $row = fetch_one('SELECT delivered_at FROM cards WHERE id = :id', [':id' => $c1]);
    check(' zelfgericht kaartje ongewijzigd in DB', $row['delivered_at'] === null);

    // 7. Zelfgericht kaartje invoeren geweigerd
    $before = (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0);
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create', 'product' => 'roos',
        'recipient' => 'lisa de vries', 'sender' => 'Sanne Bakker', 'message' => 'test',
    ], $lisaCookie);
    check('invoeren van zelfgericht kaartje geweigerd', $r['status'] === 303);
    check('geen kaartje opgeslagen bij weigering', (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $before);

    // 8. Afzender nooit opslaan of tonen na invoer
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create', 'product' => 'lolly',
        'recipient' => 'Sanne Bakker', 'sender' => 'GEHEIMAFZENDER999', 'message' => 'Hallo & welkom',
    ], $lisaCookie);
    check('kaartje invoeren slaagt', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', 'view=entry'));
    $entryAfter = request('/index.php?view=entry', [], $lisaCookie);
    $overviewAfter = request('/index.php?view=overview', [], $lisaCookie);
    check('afzender niet getoond na invoer', !str_contains($entryAfter['body'] . $overviewAfter['body'], 'GEHEIMAFZENDER999'));
    $columns = fetch_all('PRAGMA table_info(cards)');
    check('geen afzenderkolom in database', !in_array('sender', array_column($columns, 'name'), true)
        && !in_array('sender_name', array_column($columns, 'name'), true));
    check('aantal kaartjes met 1 verhoogd', (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $before + 1);

    // 9. XSS-escape
    check('XSS in bericht geëscaped', str_contains($overview['body'], '&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;')
        && !str_contains($overview['body'], "<script>alert('xss')</script>"));
    check('ampersand geëscaped', str_contains($overview['body'], '&amp; &quot;quote&quot;'));

    // 10. SQL-injectie in zoekopdracht en invoer
    $r = request('/index.php?view=overview&q=' . rawurlencode("%' OR '1'='1"), [], $lisaCookie);
    check('SQL-injectie in zoekopdracht geeft geen fout of alle kaartjes', $r['status'] === 200 && !str_contains($r['body'], 'Sanne Bakker'));
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create', 'product' => 'roos',
        'recipient' => "Sanne'); DROP TABLE cards; --", 'sender' => 'Iemand', 'message' => 'injectie',
    ], $lisaCookie);
    check('SQL-injectie in ontvanger opgeslagen als gewone tekst', $r['status'] === 303
        && fetch_one('SELECT recipient FROM cards WHERE message = :m', [':m' => 'injectie'])['recipient'] === "Sanne'); DROP TABLE cards; --");
    check('cards-tabel intact na injectie', (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $before + 2);

    // 11. Bezorgstatus afvinken
    $r = request('/index.php', ['csrf' => $csrfLisa, 'action' => 'delivery_set', 'card_id' => (string) $c4, 'done' => '1'], $lisaCookie);
    check('kaartje afvinken slaagt', $r['status'] === 303);
    $row = fetch_one('SELECT delivered_at, delivered_by FROM cards WHERE id = :id', [':id' => $c4]);
    check('afgevinkt kaartje heeft bezorgdatum en bezorger', $row['delivered_at'] !== null && (int) $row['delivered_by'] === $lisaId);
    $deliveredView = request('/index.php?view=overview&status=delivered', [], $lisaCookie);
    check('bezorgd filter toont afgevinkt kaartje', str_contains($deliveredView['body'], 'Sanne Bakker'));
    $r = request('/index.php', ['csrf' => $csrfLisa, 'action' => 'delivery_set', 'card_id' => (string) $c4], $lisaCookie);
    check('afvinken ongedaan maken', fetch_one('SELECT delivered_at FROM cards WHERE id = :id', [':id' => $c4])['delivered_at'] === null);

    // 12. Autorisatie accounts
    $r = request('/index.php?view=accounts', [], $lisaCookie);
    check('verkoper kan accountpagina niet openen', $r['status'] === 403);
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'account_create', 'first_name' => 'Hack', 'last_name' => 'Admin',
        'role' => 'admin', 'password' => 'Password123!', 'password_confirm' => 'Password123!',
    ], $lisaCookie);
    check('verkoper kan geen account aanmaken', $r['status'] === 403);

    // 13. Beheerder maakt accounts
    $adminLogin = request('/index.php?view=login', [], $adminCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($adminLogin['body']), 'action' => 'login',
        'first_name' => 'Eva', 'last_name' => 'Baas', 'password' => 'AdminPass123!',
    ], $adminCookie);
    check('beheerder kan inloggen', $r['status'] === 303);
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    check('beheerder ziet accountbeheer', $accountsPage['status'] === 200 && str_contains($accountsPage['body'], 'Nieuw account'));
    $r = request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']), 'action' => 'account_create',
        'first_name' => 'Nieuwe', 'last_name' => 'Verkoper', 'role' => 'seller',
        'password' => 'Wachtwoord123!', 'password_confirm' => 'Wachtwoord123!',
    ], $adminCookie);
    check('beheerder maakt account aan', $r['status'] === 303 && UserRepository::find_by_name('Nieuwe', 'Verkoper') !== null);
    $r = request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']), 'action' => 'account_create',
        'first_name' => 'Nieuwe', 'last_name' => 'Verkoper', 'role' => 'seller',
        'password' => 'Wachtwoord123!', 'password_confirm' => 'Wachtwoord123!',
    ], $adminCookie);
    check('dubbel account geweigerd', $r['status'] === 303);
    $duplicateFlash = request('/index.php?view=accounts', [], $adminCookie);
    check('melding bij dubbel account', str_contains($duplicateFlash['body'], 'bestaat al'));

    // Secure invitation, one-time registration, and administrator approval
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']),
        'action' => 'invitation_create',
    ], $adminCookie);
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    check('beheerder kan uitnodiging maken', $r['status'] === 303
        && preg_match('/id="invite-link"[^>]*value="([^"]+)"/', $accountsPage['body'], $inviteMatch) === 1);
    $inviteUrl = html_entity_decode($inviteMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    preg_match('/token=([a-f0-9]{64})/', $inviteUrl, $tokenMatch);
    $inviteToken = $tokenMatch[1] ?? '';
    check('uitnodiging heeft een onraadbare tokenlengte', strlen($inviteToken) === 64);
    $hashedInvitation = fetch_one('SELECT id, created_at, expires_at FROM invitations WHERE token_hash = :hash', [
        ':hash' => hash('sha256', $inviteToken),
    ]);
    check('database bewaart alleen de tokenhash', $inviteToken !== ''
        && $hashedInvitation !== null
        && fetch_one('SELECT id FROM invitations WHERE token_hash = :token', [':token' => $inviteToken]) === null);
    check('uitnodiging verloopt exact na zeven dagen', $hashedInvitation !== null
        && (int) $hashedInvitation['expires_at'] - (int) $hashedInvitation['created_at'] === 7 * 24 * 60 * 60);
    $inviteCookie = $tmp . '/invite.cookie';
    $invitePath = (string) (parse_url($inviteUrl, PHP_URL_PATH) ?? '/');
    $registerPage = request($invitePath . '?view=register&token=' . rawurlencode($inviteToken), [], $inviteCookie);
    check('geldige uitnodiging toont aanmeldformulier', $registerPage['status'] === 200
        && str_contains($registerPage['body'], 'Account aanvragen'));
    $r = request('/index.php', [
        'csrf' => csrf_from($registerPage['body']),
        'action' => 'seller_register',
        'token' => $inviteToken,
        'first_name' => 'Uitgenodigd',
        'last_name' => 'Tester',
        'class_name' => '3B',
        'password' => 'InvitePass123!',
        'password_confirm' => 'InvitePass123!',
    ], $inviteCookie);
    check('registratie via uitnodiging slaagt', $r['status'] === 303);
    $pending = fetch_one('SELECT approved, class_name, role FROM users WHERE first_name = :first', [':first' => 'Uitgenodigd']);
    check('nieuw account wacht op goedkeuring en bewaart de klas', $pending !== null
        && (int) $pending['approved'] === 0 && $pending['class_name'] === '3B' && $pending['role'] === 'seller');
    check('onbevestigd account kan niet inloggen', UserRepository::find_by_name('Uitgenodigd', 'Tester') === null);
    $r = request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']),
        'action' => 'account_approve',
        'user_id' => (string) fetch_one('SELECT id FROM users WHERE first_name = :first', [':first' => 'Uitgenodigd'])['id'],
        'approved' => '1',
    ], $adminCookie);
    check('beheerder kan account goedkeuren', $r['status'] === 303
        && UserRepository::find_by_name('Uitgenodigd', 'Tester') !== null);
    $loginPage = request('/index.php?view=login', [], $inviteCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($loginPage['body']),
        'action' => 'login',
        'first_name' => 'Uitgenodigd',
        'last_name' => 'Tester',
        'password' => 'InvitePass123!',
    ], $inviteCookie);
    check('goedgekeurd account kan inloggen', $r['status'] === 303);
    $registerPage = request('/index.php?view=register&token=' . rawurlencode($inviteToken), [], $inviteCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($registerPage['body']),
        'action' => 'seller_register',
        'token' => $inviteToken,
        'first_name' => 'Tweede',
        'last_name' => 'Gebruik',
        'class_name' => '',
        'password' => 'InvitePass123!',
        'password_confirm' => 'InvitePass123!',
    ], $inviteCookie);
    check('uitnodiging kan maar één keer worden gebruikt', $r['status'] === 303
        && fetch_one('SELECT id FROM users WHERE first_name = :first', [':first' => 'Tweede']) === null);
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']),
        'action' => 'invitation_create',
    ], $adminCookie);
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    preg_match('/id="invite-link"[^>]*value="([^"]+)"/', $accountsPage['body'], $revocableLinkMatch);
    $revocableUrl = html_entity_decode($revocableLinkMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    preg_match('/token=([a-f0-9]{64})/', $revocableUrl, $revocableTokenMatch);
    $revocableToken = $revocableTokenMatch[1] ?? '';
    $revocableInvitation = fetch_one('SELECT id, token_hash FROM invitations ORDER BY id DESC LIMIT 1');
    check('nieuw aangemaakte uitnodiging werkt', $revocableToken !== ''
        && hash_equals((string) $revocableInvitation['token_hash'], hash('sha256', $revocableToken)));
    $r = request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']),
        'action' => 'invitation_revoke',
        'invitation_id' => (string) $revocableInvitation['id'],
    ], $adminCookie);
    check('beheerder kan ongebruikte uitnodiging intrekken', $r['status'] === 303
        && fetch_one('SELECT revoked_at FROM invitations WHERE id = :id', [':id' => (int) $revocableInvitation['id']])['revoked_at'] !== null);
    check('ingetrokken uitnodiging kan niet meer worden gebruikt',
        InvitationRepository::is_valid($revocableToken) === false);
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']),
        'action' => 'invitation_create',
    ], $adminCookie);
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    preg_match('/id="invite-link"[^>]*value="([^"]+)"/', $accountsPage['body'], $expiredLinkMatch);
    $expiredUrl = html_entity_decode($expiredLinkMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    preg_match('/token=([a-f0-9]{64})/', $expiredUrl, $expiredTokenMatch);
    $expiredToken = $expiredTokenMatch[1] ?? '';
    $expiredInvitation = fetch_one('SELECT id FROM invitations ORDER BY id DESC LIMIT 1');
    query('UPDATE invitations SET expires_at = :expires WHERE id = :id', [
        ':expires' => time() - 1,
        ':id' => (int) $expiredInvitation['id'],
    ]);
    check('verlopen uitnodiging kan niet meer worden gebruikt', $expiredToken !== ''
        && InvitationRepository::is_valid($expiredToken) === false);

    // Create a second administrator and configure pricing/deadline.
    $accountsPage = request('/index.php?view=accounts', [], $adminCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($accountsPage['body']),
        'action' => 'account_create',
        'first_name' => 'Tweede',
        'last_name' => 'Beheerder',
        'role' => 'admin',
        'password' => 'SecondAdmin123!',
        'password_confirm' => 'SecondAdmin123!',
    ], $adminCookie);
    check('beheerder kan tweede beheerder maken', $r['status'] === 303
        && UserRepository::find_by_name('Tweede', 'Beheerder') !== null);
    $financePage = request('/index.php?view=finance', [], $adminCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($financePage['body']),
        'action' => 'settings_save',
        'rose_price' => '1.50',
        'lolly_price' => '0.75',
        'order_deadline' => '',
    ], $adminCookie);
    check('beheerder kan prijzen instellen', $r['status'] === 303
        && SettingsRepository::prices() === ['roos' => 150, 'lolly' => 75]);
    check('voorraad is niet standaard als bekend aangemerkt',
        !SettingsRepository::stock_configured() && SettingsRepository::stock() === ['roos' => null, 'lolly' => null]);
    $cardsBeforeUnconfiguredStock = (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0);
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create',
        'product' => 'roos', 'recipient' => 'Sanne Bakker', 'sender' => 'Afzender',
        'message' => 'Voorraad niet ingesteld',
    ], $lisaCookie);
    check('bestelling geblokkeerd totdat voorraad is ingesteld', $r['status'] === 303
        && (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $cardsBeforeUnconfiguredStock);
    $r = request('/index.php', [
        'csrf' => csrf_from($financePage['body']),
        'action' => 'stock_save',
        'rose_stock' => '50',
        'lolly_stock' => '50',
    ], $adminCookie);
    check('beheerder kan voorraad instellen', $r['status'] === 303
        && SettingsRepository::stock() === ['roos' => 50, 'lolly' => 50]);
    check('verkoper kan voorraad niet instellen', request('/index.php', [
        'csrf' => $csrfLisa,
        'action' => 'stock_save',
        'rose_stock' => '10',
        'lolly_stock' => '10',
    ], $lisaCookie)['status'] === 403);
    $r = request('/index.php', [
        'csrf' => csrf_from(request('/index.php?view=finance', [], $adminCookie)['body']),
        'action' => 'stock_save',
        'rose_stock' => '-1',
        'lolly_stock' => '10',
    ], $adminCookie);
    check('negatieve voorraad wordt geweigerd', $r['status'] === 303
        && SettingsRepository::stock() === ['roos' => 50, 'lolly' => 50]);
    $r = request('/index.php', [
        'csrf' => csrf_from(request('/index.php?view=finance', [], $adminCookie)['body']),
        'action' => 'stock_save',
        'rose_stock' => '50',
        'lolly_stock' => '0',
    ], $adminCookie);
    $cardsBeforeOutOfStock = (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0);
    $sellerEntry = request('/index.php?view=entry', [], $lisaCookie);
    check('verkoper ziet een uitverkocht product als niet beschikbaar',
        str_contains($sellerEntry['body'], 'Lolly (niet beschikbaar)'));
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create',
        'product' => 'lolly', 'recipient' => 'Sanne Bakker', 'sender' => 'Afzender',
        'message' => 'Uitverkocht product',
    ], $lisaCookie);
    check('uitverkocht product kan niet worden besteld', $r['status'] === 303
        && (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $cardsBeforeOutOfStock
        && SettingsRepository::stock()['lolly'] === 0);
    SettingsRepository::save_stock('50', '50');
    $financePage = request('/index.php?view=finance', [], $adminCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($financePage['body']),
        'action' => 'settings_save',
        'rose_price' => '2.00',
        'lolly_price' => '1.00',
        'order_deadline' => '2000-01-01T00:00',
    ], $adminCookie);
    check('beheerder kan sluitingstijd instellen', $r['status'] === 303 && !SettingsRepository::orders_open());
    $countBeforeClosed = (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0);
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create', 'product' => 'roos',
        'recipient' => 'Sanne Bakker', 'sender' => 'Afzender', 'message' => 'Na sluiting',
    ], $lisaCookie);
    check('bestelling na sluitingstijd geweigerd', $r['status'] === 303
        && (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $countBeforeClosed);
    $financePage = request('/index.php?view=finance', [], $adminCookie);
    request('/index.php', [
        'csrf' => csrf_from($financePage['body']),
        'action' => 'settings_save',
        'rose_price' => '2.00',
        'lolly_price' => '1.00',
        'order_deadline' => '',
    ], $adminCookie);
    check('sluitingstijd wissen heropent bestellingen', SettingsRepository::orders_open());

    $financePage = request('/index.php?view=finance', [], $adminCookie);
    check('kasoverzicht en inkooplijst alleen voor beheerders', $financePage['status'] === 200
        && str_contains($financePage['body'], 'Kas per verkoper')
        && str_contains($financePage['body'], 'Benodigdheden')
        && str_contains($financePage['body'], 'Voorraad beheren')
        && str_contains($financePage['body'], 'rozen op voorraad'));
    check('verkoper kan kasoverzicht niet openen',
        request('/index.php?view=finance', [], $lisaCookie)['status'] === 403);
    $sellerCash = SettingsRepository::cash_by_seller($adminId);
    $cashMatches = true;
    foreach ($sellerCash as $sellerRow) {
        $sellerCounts = fetch_one(
            'SELECT
                SUM(CASE WHEN product = \'roos\' THEN 1 ELSE 0 END) AS roses,
                SUM(CASE WHEN product = \'lolly\' THEN 1 ELSE 0 END) AS lollies
             FROM cards c
             WHERE c.entered_by = :seller AND c.held_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM user_name_keys k
                   WHERE k.user_id = :viewer AND k.name_key = c.recipient_key
               )',
            [':seller' => (int) $sellerRow['id'], ':viewer' => $adminId]
        ) ?? [];
        $expectedAmount = (int) ($sellerCounts['roses'] ?? 0) * 200
            + (int) ($sellerCounts['lollies'] ?? 0) * 100;
        $cashMatches = $cashMatches && (int) $sellerRow['amount_cents'] === $expectedAmount;
    }
    check('kas per verkoper telt prijzen en sluit eigen kaartjes uit', $cashMatches
        && count(array_filter($sellerCash, static fn(array $row): bool => (int) $row['amount_cents'] > 0)) >= 1);
    $classPrint = request('/index.php?view=class_print&class=2A', [], $adminCookie);
    check('bezorglijst per klas toont geen berichten of afzenders', $classPrint['status'] === 200
        && str_contains($classPrint['body'], 'Sanne Bakker')
        && !str_contains($classPrint['body'], 'Stille groet')
        && !str_contains($classPrint['body'], 'GEHEIMAFZENDER999'));
    request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create',
        'product' => 'roos', 'recipient' => 'Sanne Bakker', 'anonymous' => '1',
        'message' => '=2+2',
    ], $lisaCookie);
    $csv = request('/index.php?view=export', [], $adminCookie);
    check('CSV-export alleen voor beheerders en zonder afzenders', $csv['status'] === 200
        && str_contains($csv['headers']['content-type'] ?? '', 'text/csv')
        && !str_contains($csv['body'], 'GEHEIMAFZENDER999')
        && str_contains($csv['body'], 'Ontvanger'));
    check('CSV-export voorkomt spreadsheetformules', str_contains($csv['body'], "'=2+2"));
    check('verkoper kan CSV niet exporteren', request('/index.php?view=export', [], $lisaCookie)['status'] === 403);

    $passwordPage = request('/index.php?view=password', [], $lisaCookie);
    $csrfPassword = csrf_from($passwordPage['body']);
    request('/index.php', [
        'csrf' => $csrfPassword, 'action' => 'password_change',
        'current_password' => 'SellerPass123!', 'password' => 'SellerPass456!',
        'password_confirm' => 'SellerPass456!',
    ], $lisaCookie);
    $lisaHash = fetch_one('SELECT password_hash FROM users WHERE id = :id', [':id' => $lisaId])['password_hash'];
    check('verkoper kan wachtwoord wijzigen na verificatie huidig wachtwoord',
        password_verify('SellerPass456!', (string) $lisaHash));
    $passwordPage = request('/index.php?view=password', [], $lisaCookie);
    request('/index.php', [
        'csrf' => csrf_from($passwordPage['body']), 'action' => 'password_change',
        'current_password' => 'SellerPass456!', 'password' => 'SellerPass123!',
        'password_confirm' => 'SellerPass123!',
    ], $lisaCookie);

    // 14. CSRF op overige POST's
    $r = request('/index.php', ['action' => 'delivery_set', 'card_id' => (string) $c4, 'done' => '1'], $lisaCookie);
    check('CSRF op afvinken geweigerd', $r['status'] === 403);

    // 16. Optie "anoniem"
    $anonRecipient = 'Sanne Bakker';
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create', 'product' => 'lolly',
        'recipient' => $anonRecipient, 'recipient_class' => '2A', 'anonymous' => '1', 'message' => 'Stille groet',
    ], $lisaCookie);
    check('anoniem kaartje invoeren zonder afzender slaagt', $r['status'] === 303);
    $anonRow = fetch_one('SELECT id, anonymous FROM cards WHERE message = :m', [':m' => 'Stille groet']);
    check('anoniem vlag opgeslagen', $anonRow !== null && (int) $anonRow['anonymous'] === 1);
    check('nieuwe lolly wordt direct van voorraad afgeboekt', SettingsRepository::stock() === ['roos' => 49, 'lolly' => 49]);
    check('klas van ontvanger opgeslagen', fetch_one('SELECT recipient_class FROM cards WHERE id = :id', [':id' => (int) $anonRow['id']])['recipient_class'] === '2A');
    $anonId = (int) ($anonRow['id'] ?? 0);
    check('anoniem kaartje getoond met Anoniem-badge', str_contains(
        request('/index.php?view=overview', [], $lisaCookie)['body'],
        'Anoniem'
    ));
    $countBefore = (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0);
    request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create', 'product' => 'roos',
        'recipient' => 'Sanne Bakker', 'message' => 'Zonder afzender',
    ], $lisaCookie);
    check('niet-anoniem zonder afzender geweigerd', (int) (fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] ?? 0) === $countBefore);

    // 17. Kaartjes aanpassen
    $editPage = request('/index.php?view=edit&id=' . $c6, [], $lisaCookie);
    check('aanpassen-formulier toont kaartje', $editPage['status'] === 200 && str_contains($editPage['body'], 'Nog een roos'));
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_update', 'card_id' => (string) $c6,
        'product' => 'lolly', 'recipient' => 'Sanne Bakker',
        'message' => 'Aangepaste tekst', 'anonymous' => '1',
    ], $lisaCookie);
    check('kaartje aanpassen slaagt', $r['status'] === 303);
    $updated = fetch_one('SELECT product, message, anonymous FROM cards WHERE id = :id', [':id' => $c6]);
    check('aanpassingen opgeslagen', $updated['product'] === 'lolly'
        && $updated['message'] === 'Aangepaste tekst' && (int) $updated['anonymous'] === 1);
    check('productwijziging boekt beide voorraadstanden correct terug en af',
        SettingsRepository::stock() === ['roos' => 50, 'lolly' => 48]);
    SettingsRepository::save_stock('0', '48');
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_update', 'card_id' => (string) $c6,
        'product' => 'roos', 'recipient' => 'Sanne Bakker', 'message' => 'Voorraad rollback',
    ], $lisaCookie);
    check('productwijziging bij voorraadtekort rolt volledig terug', $r['status'] === 303
        && fetch_one('SELECT product, message FROM cards WHERE id = :id', [':id' => $c6])['product'] === 'lolly'
        && SettingsRepository::stock() === ['roos' => 0, 'lolly' => 48]);
    SettingsRepository::save_stock('50', '48');
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_update', 'card_id' => (string) $c6,
        'product' => 'roos', 'recipient' => 'lisa de vries', 'message' => 'Zelf',
    ], $lisaCookie);
    check('aanpassen naar eigen naam geweigerd', $r['status'] === 303
        && fetch_one('SELECT recipient FROM cards WHERE id = :id', [':id' => $c6])['recipient'] === 'Sanne Bakker');
    check('aanpassen van verborgen kaartje geweigerd', request('/index.php?view=edit&id=' . $c1, [], $lisaCookie)['status'] === 403);
    $r = request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_update', 'card_id' => (string) $c1,
        'product' => 'roos', 'recipient' => 'Iemand Anders', 'message' => 'gehackt',
    ], $lisaCookie);
    check('POST aanpassen op verborgen kaartje geweigerd', $r['status'] === 403
        && fetch_one('SELECT recipient FROM cards WHERE id = :id', [':id' => $c1])['recipient'] === 'Lisa de Vries');

    // 18. Kaartjes tegenhouden en vrijgeven
    $r = request('/index.php', ['csrf' => $csrfLisa, 'action' => 'hold_set', 'card_id' => (string) $c4, 'held' => '1'], $lisaCookie);
    check('kaartje tegenhouden slaagt', $r['status'] === 303);
    check('tegenhouden boekt product terug op voorraad', SettingsRepository::stock() === ['roos' => 51, 'lolly' => 48]);
    $activeOverview = request('/index.php?view=overview', [], $lisaCookie)['body'];
    check('tegengehouden kaartje uit bezorgoverzicht', !str_contains(
        $activeOverview,
        '&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;'
    ));
    $heldView = request('/index.php?view=overview&status=held', [], $lisaCookie);
    check('tegengehouden kaartje zichtbaar in eigen tab', $heldView['status'] === 200
        && str_contains($heldView['body'], 'Tegengehouden')
        && str_contains($heldView['body'], '&lt;script&gt;'));
    request('/index.php', ['csrf' => $csrfLisa, 'action' => 'delivery_set', 'card_id' => (string) $c4, 'done' => '1'], $lisaCookie);
    check('tegengehouden kaartje kan niet worden bezorgd', fetch_one('SELECT delivered_at FROM cards WHERE id = :id', [':id' => $c4])['delivered_at'] === null);
    check('tegenhouden van verborgen kaartje geweigerd', request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'hold_set', 'card_id' => (string) $c1, 'held' => '1',
    ], $lisaCookie)['status'] === 403);
    request('/index.php', ['csrf' => $csrfLisa, 'action' => 'hold_set', 'card_id' => (string) $c4, 'held' => '0'], $lisaCookie);
    check('vrijgeven zet tegenhouden ongedaan', fetch_one('SELECT held_at FROM cards WHERE id = :id', [':id' => $c4])['held_at'] === null);
    check('vrijgeven boekt product opnieuw af', SettingsRepository::stock() === ['roos' => 50, 'lolly' => 48]);
    request('/index.php', ['csrf' => $csrfLisa, 'action' => 'delivery_set', 'card_id' => (string) $c4, 'done' => '1'], $lisaCookie);
    check('vrijgegeven kaartje is weer bezorgbaar', fetch_one('SELECT delivered_at FROM cards WHERE id = :id', [':id' => $c4])['delivered_at'] !== null);

    // 19. Kaartjes verwijderen
    $r = request('/index.php', ['csrf' => $csrfLisa, 'action' => 'card_delete', 'card_id' => (string) $c1], $lisaCookie);
    check('verwijderen van verborgen kaartje geweigerd', $r['status'] === 403
        && fetch_one('SELECT id FROM cards WHERE id = :id', [':id' => $c1]) !== null);
    $r = request('/index.php', ['csrf' => $csrfLisa, 'action' => 'card_delete', 'card_id' => (string) $anonId], $lisaCookie);
    check('kaartje verwijderen slaagt', $r['status'] === 303
        && fetch_one('SELECT id FROM cards WHERE id = :id', [':id' => $anonId]) === null);
    check('verwijderen boekt actief product terug op voorraad', SettingsRepository::stock() === ['roos' => 50, 'lolly' => 49]);

    // 20. Printbare kaartjes (alleen beheerder, zelfde privacyregels)
    check('verkoper kan niet afdrukken', request('/index.php?view=print', [], $lisaCookie)['status'] === 403);
    $csrfAdmin = csrf_from($accountsPage['body']);
    // Kaartje gericht aan de beheerder zelf, rechtstreeks in DB geplaatst.
    query(
        'INSERT INTO cards (product, recipient, recipient_key, message, entered_by, entered_at)
         VALUES (\'roos\', :recipient, :key, :message, :by, :now)',
        [
            ':recipient' => 'Eva Baas', ':key' => normalize_name('Eva Baas'),
            ':message' => 'Geheim voor Eva', ':by' => $lisaId, ':now' => gmdate('Y-m-d H:i:s'),
        ]
    );
    $evaCardId = (int) db()->lastInsertRowID();
    // Anoniem kaartje en tegengehouden kaartje voor de printcontrole.
    request('/index.php', [
        'csrf' => $csrfLisa, 'action' => 'card_create', 'product' => 'roos',
        'recipient' => 'Sanne Bakker', 'anonymous' => '1', 'message' => 'Anonieme print',
    ], $lisaCookie);
    request('/index.php', ['csrf' => $csrfAdmin, 'action' => 'hold_set', 'card_id' => (string) $c6, 'held' => '1'], $adminCookie);
    $printPage = request('/index.php?view=print', [], $adminCookie);
    check('beheerder kan afdrukken', $printPage['status'] === 200 && str_contains($printPage['body'], 'Sanne Bakker'));
    check('afdruk toont geen kaartjes aan beheerder zelf', !str_contains($printPage['body'], 'Geheim voor Eva'));
    check('afdruk toont geen tegengehouden kaartje', !str_contains($printPage['body'], 'Aangepaste tekst'));
    check('afdruk toont geen afzender', !str_contains($printPage['body'], 'GEHEIMAFZENDER999'));
    check('afdruk toont Anoniem-badge', str_contains($printPage['body'], 'print-anon')
        && str_contains($printPage['body'], 'Anonieme print'));
    check('beheerder kan eigen kaartje niet verwijderen via ID', request('/index.php', [
        'csrf' => $csrfAdmin, 'action' => 'card_delete', 'card_id' => (string) $evaCardId,
    ], $adminCookie)['status'] === 403);

    // 21. CSRF op nieuwe acties
    check('CSRF op aanpassen geweigerd', request('/index.php', [
        'action' => 'card_update', 'card_id' => (string) $c6, 'product' => 'roos', 'recipient' => 'X', 'message' => 'Y',
    ], $lisaCookie)['status'] === 403);
    check('CSRF op verwijderen geweigerd', request('/index.php', [
        'action' => 'card_delete', 'card_id' => (string) $c6,
    ], $lisaCookie)['status'] === 403);
    check('CSRF op tegenhouden geweigerd', request('/index.php', [
        'action' => 'hold_set', 'card_id' => (string) $c6, 'held' => '1',
    ], $lisaCookie)['status'] === 403);
    $stockBeforeInvalidPost = SettingsRepository::stock();
    check('CSRF op voorraadinstellen geweigerd', request('/index.php', [
        'action' => 'stock_save', 'rose_stock' => '10', 'lolly_stock' => '10',
    ], $adminCookie)['status'] === 403
        && SettingsRepository::stock() === $stockBeforeInvalidPost);

    // 15. Uitloggen
    $r = request('/index.php', ['csrf' => $csrfLisa, 'action' => 'logout'], $lisaCookie);
    check('uitloggen slaagt', $r['status'] === 303);
    $r = request('/index.php?view=entry', [], $lisaCookie);
    check('sessie na uitloggen ongeldig', $r['status'] === 303 && str_contains($r['headers']['location'] ?? '', 'view=login'));

    $financePage = request('/index.php?view=finance', [], $adminCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($financePage['body']),
        'action' => 'data_wipe',
        'confirmation' => 'wissen',
    ], $adminCookie);
    check('gegevens wissen vereist juiste bevestiging', $r['status'] === 303
        && (int) fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] > 0);
    $financePage = request('/index.php?view=finance', [], $adminCookie);
    $r = request('/index.php', [
        'csrf' => csrf_from($financePage['body']),
        'action' => 'data_wipe',
        'confirmation' => 'WISSEN',
    ], $adminCookie);
    check('actiegegevens wissen laat beheerders en alleen beheerders over', $r['status'] === 303
        && (int) fetch_one("SELECT COUNT(*) AS n FROM users WHERE role = 'admin'")['n'] === 2
        && (int) fetch_one("SELECT COUNT(*) AS n FROM users WHERE role = 'seller'")['n'] === 0
        && (int) fetch_one('SELECT COUNT(*) AS n FROM cards')['n'] === 0
        && (int) fetch_one('SELECT COUNT(*) AS n FROM invitations')['n'] === 0
        && SettingsRepository::stock() === ['roos' => null, 'lolly' => null]);
} catch (Throwable $e) {
    $failures[] = 'Onverwachte uitzondering: ' . $e->getMessage();
}

proc_terminate($server);
proc_close($server);
array_map('unlink', glob($tmp . '/*') ?: []);
@rmdir($tmp);

echo "$passes tests geslaagd\n";
if ($failures !== []) {
    echo count($failures) . " tests MISLUKT:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "Alle tests geslaagd.\n";

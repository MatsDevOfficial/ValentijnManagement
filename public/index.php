<?php
declare(strict_types=1);

define('VALENTIJN_APP', true);
require_once __DIR__ . '/../src/bootstrap.php';

function render_page(string $view, string $title, ?array $user, string $activeView, array $data = []): void
{
    extract($data, EXTR_SKIP);
    ob_start();
    include __DIR__ . '/../views/' . $view . '.php';
    $content = ob_get_clean();
    include __DIR__ . '/../views/layout.php';
    exit;
}

function overview_url(string $status = 'all', string $search = ''): string
{
    $params = ['view' => 'overview', 'status' => $status];
    if ($search !== '') {
        $params['q'] = $search;
    }
    return 'index.php?' . http_build_query($params);
}

$user = Auth::user();

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        // CSRF-controle vóór elke statuswijzigende actie.
        if (!csrf_valid($_POST['csrf'] ?? null)) {
            http_response_code(403);
            exit('Ongeldig beveiligingstoken (CSRF). Vernieuw de pagina en probeer het opnieuw.');
        }

        $action = (string) ($_POST['action'] ?? '');
        $backTo = 'index.php?view=login';

        switch ($action) {
            case 'login':
                $first = (string) ($_POST['first_name'] ?? '');
                $last = (string) ($_POST['last_name'] ?? '');
                $password = (string) ($_POST['password'] ?? '');
                if (Auth::login($first, $last, $password)) {
                    clear_old();
                    flash('success', 'Welkom, ' . $first . ' ' . $last . '.');
                    redirect('index.php?view=entry');
                }
                $_SESSION['old'] = ['first_name' => $first, 'last_name' => $last];
                flash('error', 'Onjuiste voornaam, achternaam of wachtwoord, of het account is niet actief.');
                redirect('index.php?view=login');

            case 'logout':
                Auth::logout();
                flash('success', 'Je bent uitgelogd.');
                redirect('index.php?view=login');

            case 'card_create':
                $user = Auth::require_user();
                $backTo = 'index.php?view=entry';
                $product = (string) ($_POST['product'] ?? '');
                $recipient = (string) ($_POST['recipient'] ?? '');
                $sender = (string) ($_POST['sender'] ?? '');
                $message = (string) ($_POST['message'] ?? '');
                $anonymous = ($_POST['anonymous'] ?? '') === '1';
                // Bewaar nooit de afzender in de sessie of bij een foutmelding.
                $_SESSION['old'] = [
                    'product' => in_array($product, ['roos', 'lolly'], true) ? $product : 'roos',
                    'recipient' => mb_substr($recipient, 0, 100),
                    'message' => mb_substr($message, 0, 500),
                    'anonymous' => $anonymous,
                ];
                CardRepository::create((int) $user['id'], $product, $recipient, $sender, $message, $anonymous);
                clear_old();
                flash('success', 'Kaartje ingevoerd. De afzender is niet opgeslagen en wordt niet meer getoond.');
                redirect('index.php?view=entry');

            case 'card_update':
                $user = Auth::require_user();
                $cardId = filter_var($_POST['card_id'] ?? null, FILTER_VALIDATE_INT);
                if ($cardId === false || $cardId <= 0) {
                    http_response_code(400);
                    exit('Ongeldig kaartje.');
                }
                $backTo = 'index.php?view=edit&id=' . $cardId;
                if (!CardRepository::can_see((int) $user['id'], $cardId)) {
                    http_response_code(403);
                    exit('Kaartje niet gevonden of niet zichtbaar.');
                }
                $product = (string) ($_POST['product'] ?? '');
                $recipient = (string) ($_POST['recipient'] ?? '');
                $message = (string) ($_POST['message'] ?? '');
                $anonymous = ($_POST['anonymous'] ?? '') === '1';
                $_SESSION['old_edit'] = [
                    'product' => in_array($product, ['roos', 'lolly'], true) ? $product : 'roos',
                    'recipient' => mb_substr($recipient, 0, 100),
                    'message' => mb_substr($message, 0, 500),
                    'anonymous' => $anonymous,
                ];
                CardRepository::update((int) $user['id'], $cardId, $product, $recipient, $message, $anonymous);
                clear_old('old_edit');
                flash('success', 'Kaartje bijgewerkt.');
                redirect('index.php?view=overview');

            case 'card_delete':
                $user = Auth::require_user();
                $cardId = filter_var($_POST['card_id'] ?? null, FILTER_VALIDATE_INT);
                if ($cardId === false || $cardId <= 0) {
                    http_response_code(400);
                    exit('Ongeldig kaartje.');
                }
                $backTo = 'index.php?view=overview';
                if (!CardRepository::can_see((int) $user['id'], $cardId)) {
                    http_response_code(403);
                    exit('Kaartje niet gevonden of niet zichtbaar.');
                }
                CardRepository::delete((int) $user['id'], $cardId);
                flash('success', 'Kaartje verwijderd.');
                redirect('index.php?view=overview');

            case 'hold_set':
                $user = Auth::require_user();
                $status = normalize_status($_POST['status'] ?? 'all');
                $search = mb_substr(trim((string) ($_POST['q'] ?? '')), 0, 100);
                $backTo = overview_url($status, $search);
                $cardId = filter_var($_POST['card_id'] ?? null, FILTER_VALIDATE_INT);
                if ($cardId === false || $cardId <= 0) {
                    http_response_code(400);
                    exit('Ongeldig kaartje.');
                }
                if (!CardRepository::can_see((int) $user['id'], $cardId)) {
                    http_response_code(403);
                    exit('Kaartje niet gevonden of niet zichtbaar.');
                }
                CardRepository::set_hold((int) $user['id'], $cardId, ($_POST['held'] ?? '') === '1');
                flash('success', ($_POST['held'] ?? '') === '1' ? 'Kaartje tegengehouden.' : 'Kaartje vrijgegeven.');
                redirect($backTo);

            case 'delivery_set':
                $user = Auth::require_user();
                $status = normalize_status($_GET['status'] ?? ($_POST['status'] ?? 'all'));
                $search = mb_substr(trim((string) ($_POST['q'] ?? '')), 0, 100);
                $backTo = overview_url($status, $search);
                $cardId = filter_var($_POST['card_id'] ?? null, FILTER_VALIDATE_INT);
                if ($cardId === false || $cardId <= 0) {
                    http_response_code(400);
                    exit('Ongeldig kaartje.');
                }
                if (!CardRepository::can_see((int) $user['id'], $cardId)) {
                    http_response_code(403);
                    exit('Kaartje niet gevonden of niet zichtbaar.');
                }
                CardRepository::set_delivery((int) $user['id'], $cardId, isset($_POST['done']) && $_POST['done'] === '1');
                flash('success', 'Bezorgstatus bijgewerkt.');
                redirect($backTo);

            case 'account_create':
                $user = Auth::require_admin();
                $backTo = 'index.php?view=accounts';
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');
                if ($password !== $confirm) {
                    throw new ValidationException('De twee wachtwoorden komen niet overeen.');
                }
                UserRepository::create(
                    (string) ($_POST['first_name'] ?? ''),
                    (string) ($_POST['last_name'] ?? ''),
                    (string) ($_POST['role'] ?? 'seller'),
                    $password
                );
                flash('success', 'Account aangemaakt.');
                redirect($backTo);

            case 'account_active':
                $user = Auth::require_admin();
                $backTo = 'index.php?view=accounts';
                $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
                $active = ($_POST['active'] ?? '') === '1';
                if ($id === false || $id <= 0) {
                    throw new ValidationException('Ongeldig account.');
                }
                if ($id === (int) $user['id']) {
                    throw new ValidationException('Je kunt je eigen account niet deactiveren.');
                }
                UserRepository::set_active($id, $active);
                flash('success', $active ? 'Account geactiveerd.' : 'Account gedeactiveerd.');
                redirect($backTo);

            case 'account_password':
                $user = Auth::require_admin();
                $backTo = 'index.php?view=accounts';
                $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');
                if ($id === false || $id <= 0) {
                    throw new ValidationException('Ongeldig account.');
                }
                if ($password !== $confirm) {
                    throw new ValidationException('De twee wachtwoorden komen niet overeen.');
                }
                UserRepository::set_password($id, $password);
                flash('success', 'Wachtwoord bijgewerkt.');
                redirect($backTo);

            default:
                http_response_code(400);
                exit('Onbekende actie.');
        }
    }

    // GET-weergaven
    $view = (string) ($_GET['view'] ?? ($user === null ? 'login' : 'entry'));

    if ($view === 'login') {
        if ($user !== null) {
            redirect('index.php?view=entry');
        }
        render_page('login', 'Inloggen', null, 'login', ['old' => take_old()]);
    }

    $user = Auth::require_user();

    switch ($view) {
        case 'entry':
            render_page('entry', 'Kaartje invoeren', $user, 'entry', ['old' => take_old()]);
            break;

        case 'overview':
            $status = normalize_status($_GET['status'] ?? 'all');
            $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
            render_page('overview', 'Bezorgoverzicht', $user, 'overview', [
                'cards' => CardRepository::visible_cards((int) $user['id'], $status, $search),
                'stats' => CardRepository::stats((int) $user['id']),
                'status' => $status,
                'search' => $search,
            ]);
            break;

        case 'edit':
            $cardId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
            if ($cardId === false || $cardId <= 0) {
                http_response_code(400);
                exit('Ongeldig kaartje.');
            }
            $card = CardRepository::find_visible((int) $user['id'], $cardId);
            if ($card === null) {
                http_response_code(403);
                exit('Kaartje niet gevonden of niet zichtbaar.');
            }
            render_page('edit', 'Kaartje aanpassen', $user, 'overview', [
                'card' => $card,
                'old' => take_old('old_edit'),
            ]);
            break;

        case 'print':
            $user = Auth::require_admin();
            $status = normalize_status($_GET['status'] ?? 'all');
            if ($status === 'held') {
                $status = 'all';
            }
            $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
            render_page('print', 'Printbare kaartjes', $user, 'print', [
                'cards' => CardRepository::visible_cards((int) $user['id'], $status, $search),
                'status' => $status,
                'search' => $search,
            ]);
            break;

        case 'accounts':
            $user = Auth::require_admin();
            render_page('accounts', 'Accounts', $user, 'accounts', [
                'users' => UserRepository::list_all(),
                'currentUser' => $user,
            ]);
            break;

        default:
            http_response_code(404);
            exit('Pagina niet gevonden.');
    }
} catch (ValidationException $e) {
    flash('error', $e->getMessage());
    redirect($backTo ?? 'index.php?view=login');
} catch (Throwable $e) {
    error_log('Valentijn fout: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    exit('Er is een technische fout opgetreden. Probeer het later opnieuw.');
}

function normalize_status(mixed $value): string
{
    return in_array($value, ['all', 'open', 'delivered', 'held'], true) ? $value : 'all';
}

function clear_old(string $key = 'old'): void
{
    unset($_SESSION[$key]);
}

function take_old(string $key = 'old'): array
{
    $old = $_SESSION[$key] ?? [];
    unset($_SESSION[$key]);
    return is_array($old) ? $old : [];
}

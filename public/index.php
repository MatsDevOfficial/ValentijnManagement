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

            case 'seller_register':
                $token = (string) ($_POST['token'] ?? '');
                $backTo = 'index.php?view=register&token=' . rawurlencode($token);
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');
                if ($password !== $confirm) {
                    throw new ValidationException('De twee wachtwoorden komen niet overeen.');
                }
                InvitationRepository::register(
                    $token,
                    (string) ($_POST['first_name'] ?? ''),
                    (string) ($_POST['last_name'] ?? ''),
                    (string) ($_POST['class_name'] ?? ''),
                    $password
                );
                flash('success', 'Je aanvraag is verstuurd. Een beheerder moet je account eerst goedkeuren.');
                redirect('index.php?view=login');

            case 'card_create':
                $user = Auth::require_user();
                $backTo = 'index.php?view=entry';
                $product = (string) ($_POST['product'] ?? '');
                $recipient = (string) ($_POST['recipient'] ?? '');
                $sender = (string) ($_POST['sender'] ?? '');
                $recipientClass = (string) ($_POST['recipient_class'] ?? '');
                $message = (string) ($_POST['message'] ?? '');
                $anonymous = ($_POST['anonymous'] ?? '') === '1';
                // Bewaar nooit de afzender in de sessie of bij een foutmelding.
                $_SESSION['old'] = [
                    'product' => in_array($product, ['roos', 'lolly'], true) ? $product : 'roos',
                    'recipient' => mb_substr($recipient, 0, 100),
                    'recipient_class' => mb_substr($recipientClass, 0, 60),
                    'message' => mb_substr($message, 0, 500),
                    'anonymous' => $anonymous,
                ];
                CardRepository::create(
                    (int) $user['id'],
                    $product,
                    $recipient,
                    $sender,
                    $message,
                    $anonymous,
                    $recipientClass
                );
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
                $recipientClass = (string) ($_POST['recipient_class'] ?? '');
                $message = (string) ($_POST['message'] ?? '');
                $anonymous = ($_POST['anonymous'] ?? '') === '1';
                $_SESSION['old_edit'] = [
                    'product' => in_array($product, ['roos', 'lolly'], true) ? $product : 'roos',
                    'recipient' => mb_substr($recipient, 0, 100),
                    'recipient_class' => mb_substr($recipientClass, 0, 60),
                    'message' => mb_substr($message, 0, 500),
                    'anonymous' => $anonymous,
                ];
                CardRepository::update(
                    (int) $user['id'],
                    $cardId,
                    $product,
                    $recipient,
                    $recipientClass,
                    $message,
                    $anonymous
                );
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
                    $password,
                    (string) ($_POST['class_name'] ?? '')
                );
                flash('success', 'Account aangemaakt.');
                redirect($backTo);

            case 'account_approve':
                $user = Auth::require_admin();
                $backTo = 'index.php?view=accounts';
                $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
                if ($id === false || $id <= 0) {
                    throw new ValidationException('Ongeldig account.');
                }
                UserRepository::set_approved($id, ($_POST['approved'] ?? '') === '1');
                flash('success', ($_POST['approved'] ?? '') === '1'
                    ? 'Verkopersaccount goedgekeurd.'
                    : 'Goedkeuring van het account ingetrokken.');
                redirect($backTo);

            case 'invitation_create':
                $user = Auth::require_admin();
                $backTo = 'index.php?view=accounts';
                $_SESSION['new_invitation_url'] = InvitationRepository::create((int) $user['id']);
                flash('success', 'Uitnodigingslink aangemaakt. Deel hem binnen 7 dagen; hij werkt maar één keer.');
                redirect($backTo);

            case 'invitation_revoke':
                Auth::require_admin();
                $backTo = 'index.php?view=accounts';
                $id = filter_var($_POST['invitation_id'] ?? null, FILTER_VALIDATE_INT);
                if ($id === false || $id <= 0) {
                    throw new ValidationException('Ongeldige uitnodiging.');
                }
                if (!InvitationRepository::revoke($id)) {
                    throw new ValidationException('Deze uitnodiging is al gebruikt, verlopen of ingetrokken.');
                }
                flash('success', 'Uitnodigingslink ingetrokken.');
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

            case 'password_change':
                $user = Auth::require_user();
                $backTo = 'index.php?view=password';
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');
                if ($password !== $confirm) {
                    throw new ValidationException('De twee nieuwe wachtwoorden komen niet overeen.');
                }
                UserRepository::change_password(
                    (int) $user['id'],
                    (string) ($_POST['current_password'] ?? ''),
                    $password
                );
                session_regenerate_id(true);
                flash('success', 'Je wachtwoord is gewijzigd.');
                redirect($backTo);

            case 'settings_save':
                Auth::require_admin();
                $backTo = 'index.php?view=finance';
                SettingsRepository::save_configuration(
                    (string) ($_POST['rose_price'] ?? ''),
                    (string) ($_POST['lolly_price'] ?? ''),
                    (string) ($_POST['order_deadline'] ?? '')
                );
                flash('success', 'Prijzen en sluitingstijd opgeslagen.');
                redirect($backTo);

            case 'stock_save':
                Auth::require_admin();
                $backTo = 'index.php?view=finance';
                $roseStock = $_POST['rose_stock'] ?? null;
                $lollyStock = $_POST['lolly_stock'] ?? null;
                if (!is_string($roseStock) || !is_string($lollyStock)) {
                    throw new ValidationException('Vul voor beide producten een geldige voorraad in.');
                }
                SettingsRepository::save_stock(
                    $roseStock,
                    $lollyStock
                );
                flash('success', 'Voorraadstanden opgeslagen.');
                redirect($backTo);

            case 'data_wipe':
                Auth::require_admin();
                $backTo = 'index.php?view=finance';
                if (($_POST['confirmation'] ?? '') !== 'WISSEN') {
                    throw new ValidationException('Typ WISSEN om de actiegegevens te verwijderen.');
                }
                SettingsRepository::wipe_action_data();
                flash('success', 'Kaartjes, verkopers, uitnodigingen en actie-instellingen zijn verwijderd. Beheerdersaccounts zijn behouden.');
                redirect('index.php?view=accounts');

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

    if ($view === 'register') {
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store, private');
        $token = (string) ($_GET['token'] ?? '');
        render_page('register', 'Account aanvragen', null, 'register', [
            'token' => $token,
            'invitationValid' => InvitationRepository::is_valid($token),
        ]);
    }

    $user = Auth::require_user();

    switch ($view) {
        case 'entry':
            render_page('entry', 'Kaartje invoeren', $user, 'entry', [
                'old' => take_old(),
                'stock' => SettingsRepository::stock(),
            ]);
            break;

        case 'overview':
            $status = normalize_status($_GET['status'] ?? 'all');
            $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
            render_page('overview', 'Bezorgoverzicht', $user, 'overview', [
                'cards' => CardRepository::visible_cards((int) $user['id'], $status, $search),
                'classes' => CardRepository::class_names((int) $user['id']),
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
                'invitations' => InvitationRepository::list_all(),
                'newInvitationUrl' => take_new_invitation_url(),
                'currentUser' => $user,
            ]);
            break;

        case 'finance':
            $user = Auth::require_admin();
            render_page('finance', 'Kas & actie-instellingen', $user, 'finance', [
                'prices' => SettingsRepository::prices(),
                'stock' => SettingsRepository::stock(),
                'sellerTotals' => SettingsRepository::cash_by_seller((int) $user['id']),
                'purchaseTotals' => SettingsRepository::purchase_totals((int) $user['id']),
                'deadlineInput' => SettingsRepository::deadline_input(),
                'deadline' => SettingsRepository::deadline(),
            ]);
            break;

        case 'class_print':
            $user = Auth::require_admin();
            $classParam = $_GET['class'] ?? null;
            if (!is_string($classParam)) {
                http_response_code(400);
                exit('Kies een klas.');
            }
            $className = mb_substr(trim($classParam), 0, 60);
            render_page('class_print', 'Bezorglijst ' . $className, $user, 'print', [
                'className' => $className,
                'cards' => CardRepository::visible_cards_by_class((int) $user['id'], $className),
            ]);
            break;

        case 'export':
            $user = Auth::require_admin();
            $cards = array_merge(
                CardRepository::visible_cards((int) $user['id'], 'all'),
                CardRepository::visible_cards((int) $user['id'], 'held')
            );
            usort($cards, static fn(array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="valentijnsactie.csv"');
            header('Cache-Control: no-store, private');
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('CSV-export kon niet worden geopend.');
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['ID', 'Product', 'Ontvanger', 'Klas', 'Bericht', 'Anoniem', 'Tegengehouden', 'Ingevoerd op', 'Bezorgd op'], ';', '"', '');
            foreach ($cards as $card) {
                $safeCell = static function (string $value): string {
                    return preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'" . $value : $value;
                };
                fputcsv($output, [
                    $card['id'],
                    $safeCell((string) $card['product']),
                    $safeCell((string) $card['recipient']),
                    $safeCell((string) $card['recipient_class']),
                    $safeCell((string) $card['message']),
                    (int) $card['anonymous'] === 1 ? 'Ja' : 'Nee',
                    $card['held_at'] !== null ? 'Ja' : 'Nee',
                    $safeCell((string) $card['entered_at']),
                    $safeCell((string) ($card['delivered_at'] ?? '')),
                ], ';', '"', '');
            }
            fclose($output);
            exit;

        case 'password':
            render_page('password', 'Wachtwoord wijzigen', $user, 'password');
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

function take_new_invitation_url(): ?string
{
    $url = $_SESSION['new_invitation_url'] ?? null;
    unset($_SESSION['new_invitation_url']);
    return is_string($url) ? $url : null;
}

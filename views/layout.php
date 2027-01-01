<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

$flash = consume_flash();
?>
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Valentijnsactie</title>
    <link rel="stylesheet" href="style.css">
    <script src="app.js" defer></script>
</head>
<body>
<header class="topbar">
    <div class="wrap topbar-inner">
        <a class="brand" href="index.php?view=entry">
            <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none"><path d="M16 28V15m0 8c-5.8 0-9.2-3.1-9.2-8.3 5.3 0 8.3 2.7 9.2 7.2m0-7.9c-3.6-2.1-4.1-5.4-1.6-9.1 4.3 2.5 5.2 5.8 2.6 9.4m-.2 10.1c1.1-4.5 4.2-6.9 9.2-6.7-.5 5.4-3.6 8.2-8.8 8.1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M16 5.2c-2.7-2.8-6.8-.2-5.4 3.2.9 2.2 5.4 5.4 5.4 5.4s4.5-3.2 5.4-5.4c1.4-3.4-2.7-6-5.4-3.2Z" fill="currentColor" opacity=".8"/></svg></span>
            <span>Valentijnsactie</span>
        </a>
        <?php if ($user !== null): ?>
            <nav aria-label="Hoofdnavigatie">
                <a class="<?= $activeView === 'entry' ? 'active' : '' ?>" href="index.php?view=entry">Kaartje invoeren</a>
                <a class="<?= $activeView === 'overview' ? 'active' : '' ?>" href="index.php?view=overview">Bezorgoverzicht</a>
                <a class="<?= $activeView === 'password' ? 'active' : '' ?>" href="index.php?view=password">Wachtwoord</a>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="<?= $activeView === 'print' ? 'active' : '' ?>" href="index.php?view=print">Afdrukken</a>
                    <a class="<?= $activeView === 'finance' ? 'active' : '' ?>" href="index.php?view=finance">Kas & instellingen</a>
                    <a class="<?= $activeView === 'accounts' ? 'active' : '' ?>" href="index.php?view=accounts">Accounts</a>
                <?php endif; ?>
            </nav>
            <div class="userbox">
                <span class="username"><?= e($user['first_name'] . ' ' . $user['last_name']) ?></span>
                <span class="badge"><?= $user['role'] === 'admin' ? 'Beheerder' : 'Verkoper' ?></span>
                <form method="post" action="index.php" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="logout">
                    <button class="linkbtn" type="submit">Uitloggen</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</header>

<main class="wrap">
    <?php if ($flash !== null): ?>
        <div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?= $content ?>
</main>

<footer class="wrap footer">
    Kaartjes aan jezelf blijven privé · afzendergegevens worden na invoer niet bewaard
</footer>
</body>
</html>

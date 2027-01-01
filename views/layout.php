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
        <a class="brand" href="index.php?view=entry"><span aria-hidden="true">🌹</span> Valentijnsactie</a>
        <?php if ($user !== null): ?>
            <nav aria-label="Hoofdnavigatie">
                <a class="<?= $activeView === 'entry' ? 'active' : '' ?>" href="index.php?view=entry">Kaartje invoeren</a>
                <a class="<?= $activeView === 'overview' ? 'active' : '' ?>" href="index.php?view=overview">Bezorgoverzicht</a>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="<?= $activeView === 'print' ? 'active' : '' ?>" href="index.php?view=print">Afdrukken</a>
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
    Privacy: kaartjes aan jezelf zijn nooit zichtbaar · de afzender wordt na invoer niet opgeslagen
</footer>
</body>
</html>

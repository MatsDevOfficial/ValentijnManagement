<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}
?>
<section class="card narrow auth-card">
    <h1>Inloggen</h1>
    <p class="muted">Log in met de voor- en achternaam van jouw account. Accounts worden aangemaakt door een beheerder.</p>
    <form method="post" action="index.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="login">
        <div class="grid two">
            <label>
                Voornaam
                <input type="text" name="first_name" autocomplete="given-name" required maxlength="60"
                       value="<?= e($old['first_name'] ?? '') ?>">
            </label>
            <label>
                Achternaam
                <input type="text" name="last_name" autocomplete="family-name" required maxlength="60"
                       value="<?= e($old['last_name'] ?? '') ?>">
            </label>
        </div>
        <label>
            Wachtwoord
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="btn primary" type="submit">Inloggen</button>
    </form>
</section>

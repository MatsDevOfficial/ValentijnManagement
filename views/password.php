<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}
?>
<section class="card narrow">
    <p class="eyebrow">Beveiliging</p>
    <h1>Wachtwoord wijzigen</h1>
    <p class="muted">Kies een nieuw wachtwoord van minimaal 8 tekens.</p>
    <form method="post" action="index.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password_change">
        <label>Huidig wachtwoord
            <input type="password" name="current_password" autocomplete="current-password" required>
        </label>
        <label>Nieuw wachtwoord
            <input type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="128">
        </label>
        <label>Herhaal nieuw wachtwoord
            <input type="password" name="password_confirm" autocomplete="new-password" required minlength="8" maxlength="128">
        </label>
        <button class="btn primary" type="submit">Wachtwoord wijzigen</button>
    </form>
</section>

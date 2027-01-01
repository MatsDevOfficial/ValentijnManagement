<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}
?>
<section class="card narrow auth-card">
    <p class="eyebrow">Verkopersaccount</p>
    <h1>Account aanvragen</h1>
    <?php if (!$invitationValid): ?>
        <p class="notice" role="alert">Deze uitnodigingslink is ongeldig, verlopen of al gebruikt. Vraag een beheerder om een nieuwe link.</p>
        <a class="btn" href="index.php?view=login">Naar inloggen</a>
    <?php else: ?>
        <p class="muted">Vul je eigen naam in. Je account werkt nadat een beheerder je aanvraag heeft goedgekeurd.</p>
        <form method="post" action="index.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="seller_register">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="grid two">
                <label>Voornaam
                    <input type="text" name="first_name" autocomplete="given-name" required maxlength="60">
                </label>
                <label>Achternaam
                    <input type="text" name="last_name" autocomplete="family-name" required maxlength="60">
                </label>
            </div>
            <label>Klas <span class="muted">(optioneel)</span>
                <input type="text" name="class_name" maxlength="60" autocomplete="off">
            </label>
            <label>Wachtwoord <span class="muted">(minimaal 8 tekens)</span>
                <input type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="128">
            </label>
            <label>Herhaal wachtwoord
                <input type="password" name="password_confirm" autocomplete="new-password" required minlength="8" maxlength="128">
            </label>
            <button class="btn primary" type="submit">Account aanvragen</button>
        </form>
    <?php endif; ?>
</section>

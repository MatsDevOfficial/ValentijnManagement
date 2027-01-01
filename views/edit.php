<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

$old = $old ?? [];
$product = $old['product'] ?? $card['product'];
$recipient = $old['recipient'] ?? $card['recipient'];
$recipientClass = $old['recipient_class'] ?? $card['recipient_class'];
$message = $old['message'] ?? $card['message'];
$anonymous = array_key_exists('anonymous', $old) ? (bool) $old['anonymous'] : ((int) $card['anonymous'] === 1);
?>
<section class="card narrow">
    <h1>Kaartje aanpassen</h1>
    <p class="muted">
        Ontvanger: <?= e($card['recipient']) ?> · Ingevoerd op <?= e($card['entered_at']) ?> UTC
        <?php if ($card['held_at'] !== null): ?>
            · <strong>Tegengehouden</strong>
        <?php endif; ?>
    </p>

    <div class="notice">
        De afzender is na het invoeren niet opgeslagen en kan hier niet worden aangepast of getoond.
        Een kaartje aan jezelf is niet toegestaan.
    </div>

    <form method="post" action="index.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="card_update">
        <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">

        <fieldset class="product-field">
            <legend>Product</legend>
            <label class="radio"><input type="radio" name="product" value="roos" <?= $product === 'roos' ? 'checked' : '' ?>> Roos</label>
            <label class="radio"><input type="radio" name="product" value="lolly" <?= $product === 'lolly' ? 'checked' : '' ?>> Lolly</label>
        </fieldset>

        <label>
            Aan (ontvanger)
            <input type="text" name="recipient" required maxlength="100" value="<?= e($recipient) ?>">
        </label>
        <label>
            Klas van de ontvanger <span class="muted">(optioneel)</span>
            <input type="text" name="recipient_class" maxlength="60" value="<?= e($recipientClass) ?>">
        </label>
        <label class="anon-check">
            <input type="checkbox" name="anonymous" value="1" <?= $anonymous ? 'checked' : '' ?>>
            <span>Anoniem (stuurder wil niet bekend zijn)</span>
        </label>
        <label>
            Bericht
            <textarea name="message" rows="4" maxlength="500"><?= e($message) ?></textarea>
        </label>

        <button class="btn primary" type="submit">Wijzigingen opslaan</button>
        <a class="btn" href="index.php?view=overview">Terug naar bezorgoverzicht</a>
    </form>
</section>

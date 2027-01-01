<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

$old = $old ?? [];
$product = $old['product'] ?? 'roos';
$anonymous = (bool) ($old['anonymous'] ?? false);
?>
<section class="card narrow">
    <h1>Kaartje invoeren</h1>
    <p class="muted">Typ het papieren kaartje van een stuurder over. Roos of lolly, aan wie, van wie en het bericht.</p>

    <div class="notice">
        <strong>Privacyregels</strong>
        <ul>
            <li>Een kaartje dat aan jouzelf gericht is, kan en mag je niet invoeren en is nooit zichtbaar.</li>
            <li>De naam van de afzender wordt na het invoeren <em>niet</em> opgeslagen en niet meer getoond. Zet de afzender daarom ook niet in het bericht.</li>
        </ul>
    </div>

    <form method="post" action="index.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="card_create">

        <fieldset class="product-field">
            <legend>Product</legend>
            <label class="radio"><input type="radio" name="product" value="roos" <?= $product === 'roos' ? 'checked' : '' ?>> 🌹 Roos</label>
            <label class="radio"><input type="radio" name="product" value="lolly" <?= $product === 'lolly' ? 'checked' : '' ?>> 🍭 Lolly</label>
        </fieldset>

        <label>
            Aan (ontvanger)
            <input type="text" name="recipient" required maxlength="100"
                   value="<?= e($old['recipient'] ?? '') ?>" placeholder="Voor- en achternaam">
        </label>
        <label class="anon-check">
            <input type="checkbox" name="anonymous" value="1" <?= $anonymous ? 'checked' : '' ?>>
            <span>Anoniem (stuurder wil niet bekend zijn)</span>
        </label>
        <label>
            Van (afzender)
            <input type="text" name="sender" maxlength="100" autocomplete="off"
                   placeholder="Niet nodig bij anoniem; wordt nooit opgeslagen">
        </label>
        <label>
            Bericht
            <textarea name="message" rows="4" maxlength="500"
                      placeholder="De tekst van het kaartje, zonder afzender"><?= e($old['message'] ?? '') ?></textarea>
        </label>

        <button class="btn primary" type="submit">Kaartje opslaan</button>
    </form>
</section>

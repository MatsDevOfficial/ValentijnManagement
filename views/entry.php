<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

$old = $old ?? [];
$product = $old['product'] ?? 'roos';
$anonymous = (bool) ($old['anonymous'] ?? false);
$prices = SettingsRepository::prices();
$deadline = SettingsRepository::deadline();
$pricingConfigured = SettingsRepository::pricing_configured();
?>
<section class="card narrow">
    <p class="eyebrow">Bestelling</p>
    <h1>Kaartje invoeren</h1>
    <p class="muted">Neem het ingevulde papieren kaartje zorgvuldig over.</p>

    <?php if (!SettingsRepository::orders_open()): ?>
        <div class="notice notice-closed">
            De sluitingstijd is verstreken<?= $deadline !== null ? ' op ' . e(date('d-m-Y H:i', $deadline)) . ' ' . e(date_default_timezone_get()) : '' ?>. Nieuwe kaartjes invoeren is niet meer mogelijk.
        </div>
    <?php elseif (!$pricingConfigured): ?>
        <div class="notice notice-closed">Een beheerder moet eerst de prijzen van rozen en lolly's instellen voordat je kaartjes kunt invoeren.</div>
    <?php else: ?>
        <div class="price-strip">
            <span>Roos: <strong><?= $prices['roos'] > 0 ? e(SettingsRepository::money($prices['roos'])) : 'prijs niet ingesteld' ?></strong></span>
            <span>Lolly: <strong><?= $prices['lolly'] > 0 ? e(SettingsRepository::money($prices['lolly'])) : 'prijs niet ingesteld' ?></strong></span>
            <?php if ($deadline !== null): ?><span>Sluiting: <strong><?= e(date('d-m-Y H:i', $deadline)) ?></strong></span><?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="notice">
        <strong>Privacyregels</strong>
        <ul>
            <li>Een kaartje dat aan jouzelf gericht is, mag je niet invoeren. Kaartjes aan jou blijven onzichtbaar.</li>
            <li>De naam van de afzender wordt na het invoeren <em>niet</em> opgeslagen en niet meer getoond. Zet de afzender daarom ook niet in het bericht.</li>
        </ul>
    </div>

    <form method="post" action="index.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="card_create">

        <fieldset class="product-field">
            <legend>Product</legend>
            <label class="radio"><input type="radio" name="product" value="roos" <?= $product === 'roos' ? 'checked' : '' ?>> Roos</label>
            <label class="radio"><input type="radio" name="product" value="lolly" <?= $product === 'lolly' ? 'checked' : '' ?>> Lolly</label>
        </fieldset>

        <label>
            Aan (ontvanger)
            <input type="text" name="recipient" required maxlength="100"
                   value="<?= e($old['recipient'] ?? '') ?>" placeholder="Voor- en achternaam">
        </label>
        <label>
            Klas van de ontvanger <span class="muted">(optioneel)</span>
            <input type="text" name="recipient_class" maxlength="60"
                   value="<?= e($old['recipient_class'] ?? '') ?>" placeholder="Bijvoorbeeld 2A">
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

        <button class="btn primary" type="submit" <?= !SettingsRepository::orders_open() || !$pricingConfigured ? 'disabled' : '' ?>>Kaartje opslaan</button>
    </form>
</section>

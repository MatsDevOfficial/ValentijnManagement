<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

$totalCash = array_sum(array_column($sellerTotals, 'amount_cents'));
?>
<section class="page-heading">
    <p class="eyebrow">Overzicht voor beheerders</p>
    <h1>Kas & actie-instellingen</h1>
    <p class="muted">Huidige inkomsten op basis van ingevoerde kaartjes, zonder tegengehouden orders.</p>
</section>

<section class="stats stats-finance">
    <div class="stat"><span class="stat-num"><?= e(SettingsRepository::money($totalCash)) ?></span><span>totaal in kas</span></div>
    <div class="stat"><span class="stat-num"><?= (int) $purchaseTotals['roos'] ?></span><span>rozen inkopen</span></div>
    <div class="stat"><span class="stat-num"><?= (int) $purchaseTotals['lolly'] ?></span><span>lolly's inkopen</span></div>
    <div class="stat"><span class="stat-num"><?= $stock['roos'] === null ? '—' : (int) $stock['roos'] ?></span><span>rozen op voorraad</span></div>
    <div class="stat"><span class="stat-num"><?= $stock['lolly'] === null ? '—' : (int) $stock['lolly'] ?></span><span>lolly's op voorraad</span></div>
</section>

<div class="finance-grid">
    <section class="card">
        <div class="section-heading">
            <div><p class="eyebrow">Inkomsten</p><h2>Kas per verkoper</h2></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Verkoper</th><th>Klas</th><th>Rozen</th><th>Lolly's</th><th>Kaartjes</th><th>Bedrag</th></tr></thead>
                <tbody>
                <?php foreach ($sellerTotals as $seller): ?>
                    <tr>
                        <td><?= e($seller['first_name'] . ' ' . $seller['last_name']) ?></td>
                        <td><?= e($seller['class_name'] !== '' ? $seller['class_name'] : '—') ?></td>
                        <td><?= (int) $seller['roses'] ?></td>
                        <td><?= (int) $seller['lollies'] ?></td>
                        <td><?= (int) $seller['total_cards'] ?></td>
                        <td><strong><?= e(SettingsRepository::money((int) $seller['amount_cents'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($sellerTotals === []): ?><tr><td colspan="6" class="muted">Nog geen goedgekeurde verkopers.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($sellerTotals !== []): ?>
                    <tfoot><tr><th colspan="5">Totaal</th><th><?= e(SettingsRepository::money($totalCash)) ?></th></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="section-heading">
            <div><p class="eyebrow">Inkoop</p><h2>Benodigdheden</h2></div>
        </div>
        <div class="purchase-list">
            <div class="purchase-item">
                <span>Rozen</span><strong><?= (int) $purchaseTotals['roos'] ?></strong>
            </div>
            <div class="purchase-item">
                <span>Lolly's</span><strong><?= (int) $purchaseTotals['lolly'] ?></strong>
            </div>
            <p class="muted">Tegen­gehouden kaartjes zijn niet meegerekend.</p>
        </div>
    </section>
</div>

<section class="card stock-card">
    <div class="section-heading">
        <div><p class="eyebrow">Beschikbaar voor nieuwe kaartjes</p><h2>Voorraad beheren</h2></div>
    </div>
    <p class="muted">Stel de huidige beschikbare voorraad in. Bij invoer wordt één product afgeboekt; tegenhouden of verwijderen boekt het terug. Een kaartje vrijgeven boekt het opnieuw af.</p>
    <?php if ($stock['roos'] === null || $stock['lolly'] === null): ?>
        <p class="notice">Stel beide voorraadstanden in voordat verkopers kaartjes kunnen invoeren. Bij bestaande acties is de voorraad niet automatisch afgeleid uit historische kaartjes.</p>
    <?php endif; ?>
    <form method="post" action="index.php" class="settings-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="stock_save">
        <div class="grid two">
            <label>Rozen beschikbaar
                <input type="number" name="rose_stock" min="0" max="999999" step="1" required value="<?= $stock['roos'] === null ? '' : (int) $stock['roos'] ?>" placeholder="Bijv. 120">
            </label>
            <label>Lolly's beschikbaar
                <input type="number" name="lolly_stock" min="0" max="999999" step="1" required value="<?= $stock['lolly'] === null ? '' : (int) $stock['lolly'] ?>" placeholder="Bijv. 200">
            </label>
        </div>
        <button class="btn primary" type="submit">Voorraad opslaan</button>
    </form>
</section>

<section class="card">
    <div class="section-heading">
        <div><p class="eyebrow">Actie regelen</p><h2>Prijzen & sluitingstijd</h2></div>
    </div>
    <form method="post" action="index.php" class="settings-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="settings_save">
        <div class="grid three">
            <label>Prijs per roos (€)
                <input type="number" name="rose_price" min="0.01" max="99999.99" step="0.01" required value="<?= $prices['roos'] > 0 ? e(number_format($prices['roos'] / 100, 2, '.', '')) : '' ?>" placeholder="Bijv. 2,50">
            </label>
            <label>Prijs per lolly (€)
                <input type="number" name="lolly_price" min="0.01" max="99999.99" step="0.01" required value="<?= $prices['lolly'] > 0 ? e(number_format($prices['lolly'] / 100, 2, '.', '')) : '' ?>" placeholder="Bijv. 1,00">
            </label>
            <label>Sluitingstijd
                <input type="datetime-local" name="order_deadline" value="<?= e($deadlineInput) ?>">
                <small class="field-help">Leeg laten om geen deadline in te stellen. Tijdzone: <?= e(date_default_timezone_get()) ?>.</small>
            </label>
        </div>
        <button class="btn primary" type="submit">Instellingen opslaan</button>
    </form>
</section>

<section class="card danger-zone">
    <div class="section-heading">
        <div><p class="eyebrow">Na de actie</p><h2>Actiegegevens wissen</h2></div>
    </div>
    <p>Hiermee verwijder je alle kaartjes en bezorgstatussen, uitnodigingslinks, verkopersaccounts en actie-instellingen. Beheerdersaccounts blijven behouden.</p>
    <form method="post" action="index.php" data-confirm="Definitief alle actiegegevens wissen? Dit kan niet ongedaan worden gemaakt.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="data_wipe">
        <label>Typ <strong>WISSEN</strong> ter bevestiging
            <input type="text" name="confirmation" required autocomplete="off" placeholder="WISSEN">
        </label>
        <button class="btn danger" type="submit">Alle actiegegevens wissen</button>
    </form>
</section>

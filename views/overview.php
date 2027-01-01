<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

$groups = [];
foreach ($cards as $card) {
    $key = $card['recipient_key'];
    if (!isset($groups[$key])) {
        $groups[$key] = ['recipient' => $card['recipient'], 'cards' => []];
    }
    $groups[$key]['cards'][] = $card;
}
$statusParam = $status === 'held' ? 'all' : $status;
?>
<section class="card">
    <h1>Bezorgoverzicht</h1>
    <p class="muted">Vink af wanneer een kaartje is bezorgd. Kaartjes aan jezelf staan hier niet tussen; de afzender wordt nooit getoond.</p>

    <div class="stats">
        <div class="stat"><span class="stat-num"><?= $stats['total'] ?></span><span>kaartjes</span></div>
        <div class="stat"><span class="stat-num"><?= $stats['open'] ?></span><span>te bezorgen</span></div>
        <div class="stat"><span class="stat-num"><?= $stats['delivered'] ?></span><span>bezorgd</span></div>
        <div class="stat"><span class="stat-num"><?= $stats['roses'] ?></span><span>rozen</span></div>
        <div class="stat"><span class="stat-num"><?= $stats['lollies'] ?></span><span>lolly's</span></div>
        <div class="stat"><span class="stat-num"><?= $stats['held'] ?></span><span>tegengehouden</span></div>
    </div>

    <div class="toolbar">
        <div class="tabs" role="navigation" aria-label="Filter op bezorgstatus">
            <?php foreach (['all' => 'Alle', 'open' => 'Te bezorgen', 'delivered' => 'Bezorgd', 'held' => 'Tegengehouden'] as $key => $label): ?>
                <a class="tab <?= $status === $key ? 'active' : '' ?>"
                   href="index.php?view=overview&status=<?= e($key) ?><?= $search !== '' ? '&q=' . rawurlencode($search) : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <form method="get" action="index.php" class="search">
            <input type="hidden" name="view" value="overview">
            <input type="hidden" name="status" value="<?= e($statusParam) ?>">
            <input type="search" name="q" maxlength="100" value="<?= e($search) ?>" placeholder="Zoek op ontvanger">
            <button class="btn" type="submit">Zoeken</button>
        </form>
    </div>

    <?php if ($groups === []): ?>
        <p class="empty">Geen kaartjes gevonden.</p>
    <?php else: ?>
        <?php foreach ($groups as $group): ?>
            <?php
                $openInGroup = count(array_filter($group['cards'], static fn(array $c): bool => $c['held_at'] === null && $c['delivered_at'] === null));
                $totalInGroup = count($group['cards']);
            ?>
            <div class="delivery-group">
                <h2><?= e($group['recipient']) ?>
                    <span class="group-meta"><?= $totalInGroup ?> <?= $totalInGroup === 1 ? 'kaartje' : 'kaartjes' ?><?= $openInGroup > 0 ? ' · ' . $openInGroup . ' te bezorgen' : '' ?></span>
                </h2>
                <ul class="card-list">
                    <?php foreach ($group['cards'] as $card): ?>
                        <?php
                            $done = $card['delivered_at'] !== null;
                            $held = $card['held_at'] !== null;
                        ?>
                        <li class="card-row <?= $done ? 'is-done' : '' ?> <?= $held ? 'is-held' : '' ?>">
                            <div class="card-main">
                                <span class="pill <?= $card['product'] === 'roos' ? 'pill-roos' : 'pill-lolly' ?>">
                                    <?= $card['product'] === 'roos' ? 'Roos' : 'Lolly' ?>
                                </span>
                                <?php if ((int) $card['anonymous'] === 1): ?>
                                    <span class="pill pill-anon">Anoniem</span>
                                <?php endif; ?>
                                <?php if ($held): ?>
                                    <span class="pill pill-held">Tegengehouden</span>
                                <?php endif; ?>
                                <?php if ($card['message'] !== ''): ?>
                                    <p class="message"><?= nl2br(e($card['message'])) ?></p>
                                <?php else: ?>
                                    <p class="message muted">Geen bericht</p>
                                <?php endif; ?>
                                <?php if ($card['recipient_class'] !== ''): ?>
                                    <p class="meta">Klas: <?= e($card['recipient_class']) ?></p>
                                <?php endif; ?>
                                <p class="meta">
                                    Ingevoerd op <?= e($card['entered_at']) ?> UTC
                                    <?php if ($done): ?>
                                        · Bezorgd op <?= e($card['delivered_at']) ?> UTC
                                        <?php if (!empty($card['delivered_by_name'])): ?>
                                            door <?= e($card['delivered_by_name']) ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($held): ?>
                                        · Tegengehouden op <?= e($card['held_at']) ?> UTC
                                        <?php if (!empty($card['held_by_name'])): ?>
                                            door <?= e($card['held_by_name']) ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </p>
                            </div>

                            <div class="card-controls">
                                <?php if (!$held): ?>
                                    <form method="post" action="index.php" class="delivery-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delivery_set">
                                        <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                                        <input type="hidden" name="status" value="<?= e($statusParam) ?>">
                                        <input type="hidden" name="q" value="<?= e($search) ?>">
                                        <label class="check">
                                            <input type="checkbox" name="done" value="1" data-autosubmit="1" <?= $done ? 'checked' : '' ?>>
                                            <span>Bezorgd</span>
                                        </label>
                                        <button class="btn small" type="submit">Opslaan</button>
                                    </form>
                                <?php endif; ?>

                                <div class="row-actions">
                                    <a class="btn small" href="index.php?view=edit&id=<?= (int) $card['id'] ?>">Aanpassen</a>
                                    <form method="post" action="index.php" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="hold_set">
                                        <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                                        <input type="hidden" name="held" value="<?= $held ? '0' : '1' ?>">
                                        <input type="hidden" name="status" value="<?= e($statusParam) ?>">
                                        <input type="hidden" name="q" value="<?= e($search) ?>">
                                        <button class="btn small" type="submit"><?= $held ? 'Vrijgeven' : 'Tegenhouden' ?></button>
                                    </form>
                                    <form method="post" action="index.php" class="inline" data-confirm="Dit kaartje echt verwijderen?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="card_delete">
                                        <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                                        <input type="hidden" name="status" value="<?= e($statusParam) ?>">
                                        <input type="hidden" name="q" value="<?= e($search) ?>">
                                        <button class="btn small danger" type="submit">Verwijderen</button>
                                    </form>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

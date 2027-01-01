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
?>
<section class="card class-print-page">
    <div class="no-print">
        <p class="eyebrow">Alleen voor beheerders</p>
        <h1>Bezorglijst · <?= $className === '' ? 'Geen klas ingevuld' : e($className) ?></h1>
        <p class="muted">Deze lijst bevat geen afzenders en geen berichten. Vink elk product af wanneer het is bezorgd.</p>
        <button class="btn primary" type="button" data-print="1">Bezorglijst afdrukken</button>
        <a class="btn" href="index.php?view=print">Terug naar afdrukken</a>
    </div>
    <div class="print-header only-print">
        <strong>Valentijnsactie · <?= $className === '' ? 'Geen klas ingevuld' : e($className) ?></strong>
        <span><?= count($cards) ?> producten</span>
    </div>
    <?php if ($groups === []): ?>
        <p class="empty">Geen actieve bezorgingen voor deze klas.</p>
    <?php else: ?>
        <div class="class-delivery-list">
        <?php foreach ($groups as $group): ?>
            <section class="class-recipient">
                <h2><?= e($group['recipient']) ?></h2>
                <ul>
                    <?php foreach ($group['cards'] as $card): ?>
                        <li><span class="delivery-box" aria-hidden="true"></span><span><?= $card['product'] === 'roos' ? 'Roos' : 'Lolly' ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

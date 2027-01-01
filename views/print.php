<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}
?>
<section class="card print-page">
    <div class="no-print">
        <h1>Printbare kaartjes</h1>
        <p class="muted">Alleen voor beheerders. Tegengehouden kaartjes en kaartjes aan jezelf worden niet afgedrukt. Afzendergegevens zijn nooit onderdeel van een kaartje.</p>
        <div class="toolbar">
            <div class="tabs" role="navigation" aria-label="Filter op bezorgstatus">
                <?php foreach (['all' => 'Alle', 'open' => 'Te bezorgen', 'delivered' => 'Bezorgd'] as $key => $label): ?>
                    <a class="tab <?= $status === $key ? 'active' : '' ?>"
                       href="index.php?view=print&status=<?= e($key) ?><?= $search !== '' ? '&q=' . rawurlencode($search) : '' ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
            <div class="class-print-links">
                <strong>Printbare bezorglijsten per klas</strong>
                <?php if ($classes === []): ?>
                    <span class="muted">Er zijn nog geen bezorgklassen ingevuld.</span>
                <?php else: ?>
                    <?php foreach ($classes as $class): ?>
                        <a class="btn small" href="index.php?view=class_print&amp;class=<?= rawurlencode($class) ?>">
                            <?= $class === '' ? 'Geen klas ingevuld' : e($class) ?>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="print-tools">
                <form method="get" action="index.php" class="search">
                    <input type="hidden" name="view" value="print">
                    <input type="hidden" name="status" value="<?= e($status) ?>">
                    <input type="search" name="q" maxlength="100" value="<?= e($search) ?>" placeholder="Zoek op ontvanger">
                    <button class="btn" type="submit">Zoeken</button>
                </form>
                <a class="btn" href="index.php?view=export">CSV exporteren</a>
                <button class="btn primary" type="button" data-print="1">Afdrukken</button>
            </div>
        </div>
    </div>

    <div class="print-header only-print">
        <strong>Valentijnsactie · bezorgkaartjes</strong>
        <span><?= count($cards) ?> kaartjes</span>
    </div>

    <?php if ($cards === []): ?>
        <p class="empty no-print">Geen kaartjes om af te drukken.</p>
    <?php else: ?>
        <div class="print-grid">
            <?php foreach ($cards as $card): ?>
                <article class="print-card">
                    <div class="print-card-top">
                        <span class="print-product"><?= $card['product'] === 'roos' ? 'Roos' : 'Lolly' ?></span>
                        <?php if ((int) $card['anonymous'] === 1): ?>
                            <span class="print-anon">Anoniem</span>
                        <?php endif; ?>
                    </div>
                    <p class="print-to">Aan: <strong><?= e($card['recipient']) ?></strong></p>
                    <?php if ($card['recipient_class'] !== ''): ?><p class="print-class"><?= e($card['recipient_class']) ?></p><?php endif; ?>
                    <div class="print-message"><?= nl2br(e($card['message'])) ?></div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

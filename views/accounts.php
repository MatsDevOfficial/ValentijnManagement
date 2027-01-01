<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}
?>
<section class="page-heading">
    <p class="eyebrow">Beheer</p>
    <h1>Accounts & uitnodigingen</h1>
    <p class="muted">Maak een link voor nieuwe verkopers. Aanmeldingen via een uitnodiging wachten op jouw goedkeuring.</p>
</section>

<section class="card">
    <div class="section-heading">
        <div>
            <p class="eyebrow">Beheerderstoegang</p>
            <h2>Nieuw account</h2>
        </div>
    </div>
    <p class="muted">Gebruik dit bijvoorbeeld om een tweede beheerder aan te maken.</p>
    <form method="post" action="index.php" class="account-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="account_create">
        <div class="grid three">
            <label>Voornaam
                <input type="text" name="first_name" required maxlength="60" autocomplete="given-name">
            </label>
            <label>Achternaam
                <input type="text" name="last_name" required maxlength="60" autocomplete="family-name">
            </label>
            <label>Rol
                <select name="role">
                    <option value="seller">Verkoper</option>
                    <option value="admin">Beheerder</option>
                </select>
            </label>
        </div>
        <div class="grid two">
            <label>Klas <span class="muted">(optioneel)</span>
                <input type="text" name="class_name" maxlength="60">
            </label>
            <label>Wachtwoord
                <input type="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password">
            </label>
        </div>
        <label>Herhaal wachtwoord
            <input type="password" name="password_confirm" required minlength="8" maxlength="128" autocomplete="new-password">
        </label>
        <button class="btn primary" type="submit">Account aanmaken</button>
    </form>
</section>

<section class="card">
    <div class="section-heading">
        <div>
            <p class="eyebrow">Toegang</p>
            <h2>Uitnodigingslink maken</h2>
        </div>
        <span class="section-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M10 13.5a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1.7 1.7M14 10.5a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 19.2l1.7-1.7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        </span>
    </div>
    <p class="muted">De link is eenmalig te gebruiken en verloopt na 7 dagen. Nieuwe aanmeldingen kunnen pas inloggen nadat je ze hebt goedgekeurd.</p>
    <form method="post" action="index.php" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="invitation_create">
        <button class="btn primary" type="submit">Nieuwe link maken</button>
    </form>

    <?php if ($newInvitationUrl !== null): ?>
        <div class="invite-created" role="status">
            <label for="invite-link">Nieuwe uitnodigingslink <span class="muted">— deel deze nu</span></label>
            <div class="invite-link-row">
                <input id="invite-link" type="text" readonly value="<?= e($newInvitationUrl) ?>" data-copy-value>
                <button class="btn" type="button" data-copy="invite-link">Link kopiëren</button>
            </div>
            <small>De link wordt één keer getoond; in de database wordt alleen een hash van het geheime token bewaard.</small>
        </div>
    <?php endif; ?>

    <h3 class="subheading">Uitgegeven links</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Status</th><th>Aangemaakt</th><th>Verloopt</th><th>Door</th><th>Actie</th></tr></thead>
            <tbody>
            <?php foreach ($invitations as $invitation): ?>
                <?php
                    $expired = (int) $invitation['expires_at'] < time();
                    $used = $invitation['used_at'] !== null;
                    $revoked = $invitation['revoked_at'] !== null;
                    $invitationStatus = $revoked ? 'Ingetrokken' : ($used ? 'Gebruikt' : ($expired ? 'Verlopen' : 'Open'));
                ?>
                <tr>
                    <td><span class="status-text <?= !$revoked && !$used && !$expired ? 'status-open' : '' ?>"><?= e($invitationStatus) ?></span></td>
                    <td><?= e(gmdate('d-m-Y H:i', (int) $invitation['created_at'])) ?> UTC</td>
                    <td><?= e(gmdate('d-m-Y H:i', (int) $invitation['expires_at'])) ?> UTC</td>
                    <td><?= e($invitation['created_by_name']) ?></td>
                    <td>
                        <?php if (!$revoked && !$used && !$expired): ?>
                            <form method="post" action="index.php" class="inline" data-confirm="Deze uitnodigingslink intrekken?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="invitation_revoke">
                                <input type="hidden" name="invitation_id" value="<?= (int) $invitation['id'] ?>">
                                <button class="btn small danger" type="submit">Intrekken</button>
                            </form>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($invitations === []): ?><tr><td colspan="5" class="muted">Nog geen uitnodigingen.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="section-heading">
        <div>
            <p class="eyebrow">Aanmeldingen</p>
            <h2>Verkopers goedkeuren</h2>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Naam</th><th>Klas</th><th>Status</th><th>Aangemaakt</th><th>Actie</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php if ($u['role'] !== 'seller') { continue; } ?>
                <tr class="<?= (int) $u['active'] === 0 ? 'inactive' : '' ?>">
                    <td><?= e($u['first_name'] . ' ' . $u['last_name']) ?></td>
                    <td><?= e($u['class_name'] !== '' ? $u['class_name'] : '—') ?></td>
                    <td>
                        <?php if ((int) $u['active'] !== 1): ?>
                            Inactief
                        <?php else: ?>
                            <?= (int) $u['approved'] === 1 ? 'Goedgekeurd' : 'Wacht op goedkeuring' ?>
                        <?php endif; ?>
                    </td>
                    <td><?= e($u['created_at']) ?> UTC</td>
                    <td class="actions">
                        <?php if ((int) $u['approved'] !== 1): ?>
                            <form method="post" action="index.php" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="account_approve">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="approved" value="1">
                                <button class="btn small primary" type="submit">Goedkeuren</button>
                            </form>
                        <?php else: ?>
                            <form method="post" action="index.php" class="inline" data-confirm="De goedkeuring van dit account intrekken?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="account_approve">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="approved" value="0">
                                <button class="btn small" type="submit">Goedkeuring intrekken</button>
                            </form>
                        <?php endif; ?>
                        <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                            <form method="post" action="index.php" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="account_active">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="active" value="<?= (int) $u['active'] === 1 ? '0' : '1' ?>">
                                <button class="btn small" type="submit"><?= (int) $u['active'] === 1 ? 'Deactiveren' : 'Activeren' ?></button>
                            </form>
                        <?php endif; ?>
                        <details>
                            <summary>Wachtwoord instellen</summary>
                            <form method="post" action="index.php" class="reset-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="account_password">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <label>Nieuw wachtwoord
                                    <input type="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password">
                                </label>
                                <label>Herhaal wachtwoord
                                    <input type="password" name="password_confirm" required minlength="8" maxlength="128" autocomplete="new-password">
                                </label>
                                <button class="btn small" type="submit">Opslaan</button>
                            </form>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

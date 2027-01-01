<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}
?>
<section class="card">
    <h1>Accounts</h1>
    <p class="muted">Alleen beheerders kunnen accounts aanmaken, deactiveren en wachtwoorden instellen.</p>

    <h2>Nieuw account</h2>
    <form method="post" action="index.php" class="account-form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="account_create">
        <div class="grid three">
            <label>Voornaam
                <input type="text" name="first_name" required maxlength="60" autocomplete="off">
            </label>
            <label>Achternaam
                <input type="text" name="last_name" required maxlength="60" autocomplete="off">
            </label>
            <label>Rol
                <select name="role">
                    <option value="seller">Verkoper</option>
                    <option value="admin">Beheerder</option>
                </select>
            </label>
        </div>
        <div class="grid two">
            <label>Wachtwoord (min. 8 tekens)
                <input type="password" name="password" required autocomplete="new-password">
            </label>
            <label>Bevestig wachtwoord
                <input type="password" name="password_confirm" required autocomplete="new-password">
            </label>
        </div>
        <button class="btn primary" type="submit">Account aanmaken</button>
    </form>

    <h2>Bestaande accounts</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Naam</th><th>Rol</th><th>Status</th><th>Aangemaakt</th><th>Acties</th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr class="<?= (int) $u['active'] === 0 ? 'inactive' : '' ?>">
                        <td><?= e($u['first_name'] . ' ' . $u['last_name']) ?></td>
                        <td><?= $u['role'] === 'admin' ? 'Beheerder' : 'Verkoper' ?></td>
                        <td><?= (int) $u['active'] === 1 ? 'Actief' : 'Inactief' ?></td>
                        <td><?= e($u['created_at']) ?> UTC</td>
                        <td class="actions">
                            <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                                <form method="post" action="index.php" class="inline" novalidate>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="account_active">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="active" value="<?= (int) $u['active'] === 1 ? '0' : '1' ?>">
                                    <button class="btn small" type="submit">
                                        <?= (int) $u['active'] === 1 ? 'Deactiveren' : 'Activeren' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <details>
                                <summary>Nieuw wachtwoord</summary>
                                <form method="post" action="index.php" class="reset-form" novalidate>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="account_password">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <label>Wachtwoord (min. 8 tekens)
                                        <input type="password" name="password" required autocomplete="new-password">
                                    </label>
                                    <label>Bevestig
                                        <input type="password" name="password_confirm" required autocomplete="new-password">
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

<section class="page-heading">
    <p class="eyebrow"><?= e(tr('PROFILI I MYSAFIRIT')) ?></p>
    <h1><?= e($guest['name']) ?></h1>
    <p class="muted"><?= e($guest['email']) ?> · <?= e(tr('Anëtar që nga')) ?> <?= e(date_al($guest['created_at'])) ?></p>
</section>

<section class="panel">
    <h2><?= e(tr('Preferencat për qëndrimin')) ?></h2>
    <p class="muted"><?= e(tr('Datat festive shfaqen vetëm me pëlqimin e mysafirit dhe gjatë qëndrimit përkatës.')) ?></p>
    <?php if ($celebrationInStay): ?>
        <p><strong><?= e(tr('Datë e veçantë gjatë qëndrimit:')) ?></strong> <?= e($preferences['birthday'] ?? $preferences['anniversary'] ?? '—') ?></p>
    <?php endif ?>
</section>

<section class="panel">
    <h2><?= e(tr('Qëndrimet dhe pagesat')) ?></h2>
    <?php if ($reservations === []): ?>
        <p><?= e(tr('Nuk ka rezervime.')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="responsive-table">
                <thead>
                    <tr>
                        <?php foreach (['Kodi', 'Dhoma', 'Datat', 'Statusi', 'Totali', 'Paguar', 'Vlerësimi', 'Fatura'] as $label): ?>
                            <th><?= e(tr($label)) ?></th>
                        <?php endforeach ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($reservations as $reservation): ?>
                    <?php $review = $reviews[(int) $reservation['id']] ?? null; ?>
                    <tr>
                        <td><a href="/reservations/<?= e($reservation['id']) ?>"><?= e($reservation['code']) ?></a></td>
                        <td><?= e($reservation['room_number']) ?> · <?= e($reservation['room_type_name']) ?></td>
                        <td><?= e(date_al($reservation['check_in'])) ?> – <?= e(date_al($reservation['check_out'])) ?></td>
                        <td><?= reservation_badge($reservation['status']) ?></td>
                        <td><?= e(money($reservation['invoice']['grand_total'])) ?></td>
                        <td><?= e(money($reservation['invoice']['paid_total'])) ?></td>
                        <td><?= $review === null ? '—' : e($review['rating']) . '/5' . ((int) $review['approved'] === 1 ? '' : ' · ' . e(tr('në pritje'))) ?></td>
                        <td><a class="button button--light" href="/reservations/<?= e($reservation['id']) ?>#reservation-invoice"><?= e(tr('Hap faturën')) ?></a></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>

<?php if ($canManageVip): ?>
    <section class="panel">
        <h2><?= e(tr('Statusi i mysafirit VIP')) ?></h2>
        <p>
            <?= e(tr('Statusi është i brendshëm dhe shihet vetëm nga stafi i autorizuar.')) ?>
            <?= (int) ($vipProfile['vip_status'] ?? 0) === 1 ? e(tr('Aktualisht VIP')) : e(tr('Aktualisht standard')) ?>
        </p>
        <form method="post" action="/admin/guests/<?= (int) $guest['id'] ?>/vip" class="form-grid">
            <?= csrf_field() ?>
            <label>
                <?= e(tr('Statusi')) ?>
                <select name="vip_status">
                    <option value="0"><?= e(tr('Hiq VIP')) ?></option>
                    <option value="1" <?= (int) ($vipProfile['vip_status'] ?? 0) === 1 ? 'selected' : '' ?>>VIP</option>
                </select>
            </label>
            <label>
                <?= e(tr('Kategoria/arsyeja')) ?>
                <input name="vip_reason" maxlength="250" value="<?= e($vipProfile['vip_reason'] ?? '') ?>" placeholder="<?= e(tr('p.sh. vizitor i shpeshtë')) ?>">
            </label>
            <button class="button"><?= e(tr('Ruaj statusin')) ?></button>
        </form>
    </section>
<?php endif ?>

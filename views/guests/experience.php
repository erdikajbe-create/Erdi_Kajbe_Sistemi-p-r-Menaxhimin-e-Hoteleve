<?php $e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
<section class="page-heading">
    <p class="eyebrow"><?= $e(tr('PËRGATITJA E QËNDRIMIT')) ?></p>
    <h1><?= $e(tr('VIP dhe përgatitja')) ?></h1>
    <p class="muted">
        <?= $e(tr($canManage
            ? 'Shfaq vetëm mysafirët VIP për 30 ditët e ardhshme dhe detyrat e përgatitjes.'
            : 'Shfaqen vetëm detyrat e caktuara për ju.')) ?>
    </p>
</section>

<section class="panel">
    <form method="get" class="filter-bar">
        <label><?= $e(tr('Nga')) ?><input type="date" name="from" value="<?= $e($from) ?>"></label>
        <label><?= $e(tr('Deri')) ?><input type="date" name="to" value="<?= $e($to) ?>"></label>
        <?php if ($canManage): ?>
            <label>
                <?= $e(tr('Kërko')) ?>
                <input name="q" maxlength="80" value="<?= $e($_GET['q'] ?? '') ?>" placeholder="<?= $e(tr('Mysafir, dhomë, kod')) ?>">
            </label>
        <?php endif ?>
        <label>
            <?= $e(tr('Statusi i detyrës')) ?>
            <select name="status">
                <option value=""><?= $e(tr('Të gjitha')) ?></option>
                <?php foreach (['pending' => 'Në pritje', 'completed' => 'Përfunduar', 'unavailable' => 'E pamundur'] as $key => $label): ?>
                    <option value="<?= $e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= $e(tr($label)) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <button class="button button--secondary"><?= $e(tr('Filtro')) ?></button>
    </form>
</section>

<?php if ($canManage): ?>
    <section class="panel">
        <h2><?= $e(tr('Rezervimet VIP që mbërrijnë')) ?></h2>
        <?php if (!$vipReservations): ?>
            <p class="muted"><?= $e(tr('Nuk ka rezervime VIP në këtë periudhë.')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="responsive-table">
                    <thead>
                        <tr>
                            <th><?= $e(tr('Mysafiri')) ?></th>
                            <th><?= $e(tr('Rezervimi / dhoma')) ?></th>
                            <th><?= $e(tr('Mbërritja')) ?></th>
                            <th>VIP</th>
                            <th><?= $e(tr('Lista përgatitore')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($vipReservations as $reservation): ?>
                        <tr>
                            <td><?= $e($reservation['first_name'] . ' ' . $reservation['last_name']) ?></td>
                            <td><a href="/reservations/<?= (int) $reservation['id'] ?>"><?= $e($reservation['code']) ?></a> · <?= $e($reservation['room_number']) ?></td>
                            <td><?= $e($reservation['check_in']) ?> · <?= $e(tr($reservation['status'])) ?></td>
                            <td>
                                <?= ((int) $reservation['is_vip'] === 1 || (int) $reservation['vip_status'] === 1) ? 'VIP' : '' ?>
                                <form method="post" action="/reservations/<?= (int) $reservation['id'] ?>/vip">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="is_vip" value="<?= (int) $reservation['is_vip'] === 1 ? '0' : '1' ?>">
                                    <input name="vip_reason" maxlength="250" value="<?= $e($reservation['vip_reason'] ?? '') ?>" placeholder="<?= $e(tr('Arsyeja VIP')) ?>">
                                    <button class="button button--light"><?= $e(tr((int) $reservation['is_vip'] === 1 ? 'Hiq shenjën' : 'Shëno rezervimin VIP')) ?></button>
                                </form>
                            </td>
                            <td><a class="button button--secondary" href="/reservations/<?= (int) $reservation['id'] ?>/preparation"><?= $e(tr('Hap listën')) ?></a></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </section>
<?php endif ?>

<section class="panel">
    <h2><?= $e(tr('Detyrat e përgatitjes')) ?></h2>
    <?php if (!$tasks): ?>
        <p class="muted"><?= $e(tr('Nuk ka detyra në këtë periudhë.')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="responsive-table">
                <thead>
                    <tr>
                        <th><?= $e(tr('Rezervimi')) ?></th>
                        <th><?= $e(tr('Detyra')) ?></th>
                        <th><?= $e(tr('Statusi')) ?></th>
                        <th><?= $e(tr('Përgjegjësi / afati')) ?></th>
                        <?php if ($canUpdate): ?><th><?= $e(tr('Përditëso')) ?></th><?php endif ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tasks as $task): ?>
                    <tr>
                        <td><?= $e($task['first_name'] . ' ' . $task['last_name']) ?> · <?= $e($task['code']) ?> · <?= $e($task['check_in']) ?></td>
                        <td>
                            <?= $e(tr($task['title'])) ?><br>
                            <small><?= $e($task['details'] ?? '') ?></small><br>
                            <small><?= $e(tr('Preferencë, jo shërbim i garantuar')) ?></small>
                        </td>
                        <td><?= $e(tr($task['status'])) ?></td>
                        <td><?= $e($task['assignee_name'] ?? tr('Pa caktuar')) ?> · <?= $e($task['due_at'] ?? tr('Pa afat')) ?></td>
                        <?php if ($canUpdate): ?>
                            <td>
                                <form method="post" action="/operations/guest-preparation/<?= (int) $task['id'] ?>">
                                    <?= csrf_field() ?>
                                    <label>
                                        <?= $e(tr('Statusi')) ?>
                                        <select name="status">
                                            <?php foreach (['pending' => 'Në pritje', 'completed' => 'Përfunduar', 'unavailable' => 'E pamundur'] as $key => $label): ?>
                                                <option value="<?= $e($key) ?>" <?= $task['status'] === $key ? 'selected' : '' ?>><?= $e(tr($label)) ?></option>
                                            <?php endforeach ?>
                                        </select>
                                    </label>
                                    <?php if ($canManage): ?>
                                        <label>
                                            <?= $e(tr('Përgjegjësi')) ?>
                                            <select name="assigned_to" required>
                                                <option value=""><?= $e(tr('Zgjidh përgjegjësin')) ?></option>
                                                <?php foreach ($staff as $member): ?>
                                                    <option value="<?= (int) $member['id'] ?>" <?= (int) ($task['assigned_to'] ?? 0) === (int) $member['id'] ? 'selected' : '' ?>>
                                                        <?= $e($member['name'] . ' · ' . $member['role']) ?>
                                                    </option>
                                                <?php endforeach ?>
                                            </select>
                                        </label>
                                        <label>
                                            <?= $e(tr('Afati')) ?>
                                            <input type="datetime-local" name="due_at" required value="<?= $e($task['due_at'] ? str_replace(' ', 'T', substr($task['due_at'], 0, 16)) : '') ?>">
                                        </label>
                                        <input name="staff_note" maxlength="500" value="<?= $e($task['staff_note'] ?? '') ?>" placeholder="<?= $e(tr('Shënim')) ?>">
                                    <?php endif ?>
                                    <button class="button button--light"><?= $e(tr('Ruaj')) ?></button>
                                </form>
                            </td>
                        <?php endif ?>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>

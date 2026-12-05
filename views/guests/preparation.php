<?php $e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
<section class="page-heading">
    <p class="eyebrow"><?= $e(tr('PËRGATITJA PARA MBËRRITJES')) ?></p>
    <h1><?= $e($reservation['first_name'] . ' ' . $reservation['last_name']) ?> · <?= $e($reservation['code']) ?></h1>
    <p class="muted">
        <?= $e(tr('Dhoma')) ?> <?= $e($reservation['room_number']) ?> ·
        <?= $e($reservation['check_in']) ?> – <?= $e($reservation['check_out']) ?>
        <?php if ($canManage && ((int) $reservation['is_vip'] === 1 || (int) $reservation['vip_status'] === 1)): ?>
            · VIP <?= $e($reservation['vip_reason'] ?? $reservation['profile_vip_reason'] ?? '') ?>
        <?php endif ?>
    </p>
</section>

<?php if ($canManage): ?>
    <section class="panel">
        <h2><?= $e(tr('Preferencat e ndara me stafin')) ?></h2>
        <?php if (!$preferences): ?>
            <p class="muted"><?= $e(tr('Nuk ka preferenca të ndara. Mysafiri kontrollon këtë pëlqim nga llogaria e vet.')) ?></p>
        <?php else: ?>
            <dl class="detail-list">
                <?php foreach ([
                    'food_preferences' => 'Ushqimi',
                    'allergies' => 'Alergjitë',
                    'pillow_type' => 'Jastëku',
                    'room_temperature' => 'Temperatura °C',
                    'housekeeping_preference' => 'Pastrimi',
                    'service_schedule' => 'Orari i shërbimit',
                    'other_preferences' => 'Kërkesa të tjera',
                ] as $key => $label): ?>
                    <?php if (!empty($preferences[$key])): ?>
                        <dt><?= $e(tr($label)) ?></dt>
                        <dd><?= $e($preferences[$key]) ?></dd>
                    <?php endif ?>
                <?php endforeach ?>
            </dl>
            <p class="muted"><?= $e(tr('Preferencat janë kërkesa dhe nuk përbëjnë premtim se hoteli mund t’i plotësojë.')) ?></p>
            <form method="post" action="/reservations/<?= (int) $reservation['id'] ?>/preparation/generate">
                <?= csrf_field() ?>
                <button class="button"><?= $e(tr('Krijo detyra nga preferencat aktuale')) ?></button>
            </form>
        <?php endif ?>
    </section>
<?php endif ?>

<section class="panel">
    <h2><?= $e(tr('Lista e përgatitjes')) ?></h2>
    <?php if (!$tasks): ?>
        <p class="muted"><?= $e(tr('Ende nuk ka detyra. Recepsioni mund t’i krijojë nga preferencat e ndara.')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="responsive-table">
                <thead>
                    <tr>
                        <th><?= $e(tr('Detyra / preferenca')) ?></th>
                        <th><?= $e(tr('Statusi')) ?></th>
                        <th><?= $e(tr('Përgjegjësi')) ?></th>
                        <th><?= $e(tr('Afati')) ?></th>
                        <?php if ($canUpdate): ?><th><?= $e(tr('Veprimi')) ?></th><?php endif ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tasks as $task): ?>
                    <tr>
                        <td>
                            <?= $e(tr($task['title'])) ?><br>
                            <?= $e($task['details'] ?? '') ?><br>
                            <small><?= $e(tr('Preferencë, jo shërbim i garantuar')) ?></small>
                        </td>
                        <td><?= $e(tr($task['status'])) ?></td>
                        <td><?= $e($task['assignee_name'] ?? tr('Pa caktuar')) ?></td>
                        <td><?= $e($task['due_at'] ?? tr('Pa afat')) ?></td>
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
                                    <button class="button button--secondary"><?= $e(tr('Ruaj')) ?></button>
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

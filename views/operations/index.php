<?php
/**
 * @var string $title
 * @var list<array<string, mixed>> $rooms
 * @var list<array<string, mixed>> $issues
 * @var list<array<string, mixed>> $history
 * @var list<array<string, mixed>> $staff
 * @var bool $canViewHousekeeping
 * @var bool $canManageHousekeeping
 * @var bool $canViewMaintenance
 * @var bool $canReportMaintenance
 * @var bool $canManageMaintenance
 */
$housekeepingLabels = [
    'needs_cleaning' => 'Duhet pastruar',
    'in_cleaning' => 'Në pastrim',
    'ready' => 'Gati',
];
$maintenanceLabels = [
    'open' => 'E hapur',
    'in_progress' => 'Në proces',
    'resolved' => 'E zgjidhur',
    'cancelled' => 'E anuluar',
];
$priorityLabels = ['low' => 'E ulët', 'normal' => 'Normale', 'high' => 'E lartë', 'urgent' => 'Urgjente'];
$counts = array_count_values(array_column($rooms, 'housekeeping_status'));
?>
<section class="page-heading">
    <p class="eyebrow">Operacionet</p>
    <div class="page-heading--split">
        <div><h1>Pastrimi dhe mirëmbajtja</h1><p>Menaxho gatishmërinë e dhomave dhe ndiq defektet e raportuara.</p><a class="button button--light" href="/operations/inventory">Inventari dhe sendet e gjetura</a></div>
        <span class="inventory-count"><?= count($rooms) ?> dhoma</span>
    </div>
</section>

<?php if ($canViewHousekeeping): ?>
<section class="operations-stats" aria-label="Përmbledhje e pastrimit">
    <?php foreach ($housekeepingLabels as $status => $label): ?>
        <article class="stat"><span><?= e($label) ?></span><strong><?= (int) ($counts[$status] ?? 0) ?></strong></article>
    <?php endforeach; ?>
</section>

<section class="panel">
    <h2>Gjendja e pastrimit sipas dhomës</h2>
    <div class="operations-room-grid">
        <?php foreach ($rooms as $room): ?>
            <?php $housekeepingStatus = (string) $room['housekeeping_status']; ?>
            <article class="room-card operations-room-card">
                <div class="room-card__heading">
                    <div><p class="eyebrow"><?= e($room['room_type_name']) ?></p><h3>Dhoma <?= e($room['number']) ?></h3></div>
                    <span class="status-badge status-badge--<?= e($housekeepingStatus) ?>"><?= e($housekeepingLabels[$housekeepingStatus] ?? $housekeepingStatus) ?></span>
                </div>
                <p>Statusi i dhomës: <?= e(match ($room['status']) {
                    'available' => 'E lirë',
                    'occupied' => 'E zënë',
                    'cleaning' => 'Në pastrim',
                    'maintenance' => 'Në mirëmbajtje',
                    default => (string) $room['status'],
                }) ?><?php if ($canViewMaintenance): ?> · Raportime aktive: <?= (int) $room['active_maintenance_count'] ?><?php endif; ?></p>
                <?php if ($room['status'] === 'occupied'): ?>
                    <p class="muted">Pastrimi përditësohet pas check-out-it.</p>
                <?php elseif ($canManageHousekeeping): ?>
                    <form method="post" action="/rooms/<?= e($room['id']) ?>/housekeeping" class="form-grid operations-status-form">
                        <?= csrf_field() ?>
                        <div>
                            <label for="housekeeping-<?= e($room['id']) ?>">Statusi i pastrimit</label>
                            <select id="housekeeping-<?= e($room['id']) ?>" name="status">
                                <?php foreach ($housekeepingLabels as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= $housekeepingStatus === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="button" type="submit">Përditëso</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if ($rooms === []): ?><p class="empty-state panel">Nuk ka dhoma të regjistruara.</p><?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($canReportMaintenance): ?>
<section class="panel">
    <h2>Raporto defekt</h2>
    <form method="post" action="/maintenance" class="form-grid">
        <?= csrf_field() ?>
        <div>
            <label for="maintenance-room">Dhoma</label>
            <select id="maintenance-room" name="room_id" required>
                <option value="">Zgjidh dhomën</option>
                <?php foreach ($rooms as $room): ?>
                    <option value="<?= e($room['id']) ?>">Dhoma <?= e($room['number']) ?> · <?= e($room['room_type_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="maintenance-priority">Urgjenca</label>
            <select id="maintenance-priority" name="priority" required>
                <?php foreach ($priorityLabels as $value => $label): ?><option value="<?= e($value) ?>" <?= $value === 'normal' ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="maintenance-assignee">Përgjegjësi</label>
            <select id="maintenance-assignee" name="assigned_to">
                <option value="">Pa caktim</option>
                <?php foreach ($staff as $member): ?>
                    <option value="<?= e($member['id']) ?>"><?= e($member['name']) ?> · <?= e(\HotelHub\Enums\UserRole::from($member['role'])->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-grid__wide">
            <label for="maintenance-description">Përshkrimi i problemit</label>
            <textarea id="maintenance-description" name="description" rows="3" maxlength="4000" required></textarea>
        </div>
        <button class="button" type="submit">Regjistro defektin</button>
    </form>
</section>
<?php endif; ?>

<?php if ($canViewMaintenance): ?>
<section class="panel">
    <h2>Raportimet e mirëmbajtjes</h2>
    <?php if ($issues === []): ?>
        <p class="empty-state">Nuk ka raportime të mirëmbajtjes.</p>
    <?php else: ?>
        <div class="operations-issue-list">
            <?php foreach ($issues as $issue): ?>
                <article class="operations-issue">
                    <div class="operations-issue__heading">
                        <div><p class="eyebrow">Dhoma <?= e($issue['room_number']) ?> · <?= e($priorityLabels[$issue['priority']] ?? $issue['priority']) ?></p><h3><?= e($maintenanceLabels[$issue['status']] ?? $issue['status']) ?></h3></div>
                        <small>Raportuar <?= e($issue['created_at']) ?><?= $issue['assignee_name'] ? ' · Përgjegjës: ' . e($issue['assignee_name']) : '' ?></small>
                    </div>
                    <p><?= nl2br(e($issue['description'])) ?></p>
                    <small>Raportoi: <?= e($issue['reporter_name'] ?? 'Përdorues i fshirë') ?></small>
                    <?php if ($canManageMaintenance && in_array($issue['status'], ['open', 'in_progress'], true)): ?>
                        <form method="post" action="/maintenance/<?= e($issue['id']) ?>/status" class="inline-form">
                            <?= csrf_field() ?>
                            <label for="maintenance-status-<?= e($issue['id']) ?>">Ndrysho statusin</label>
                            <select id="maintenance-status-<?= e($issue['id']) ?>" name="status">
                                <?php foreach (['open' => 'E hapur', 'in_progress' => 'Në proces', 'resolved' => 'E zgjidhur', 'cancelled' => 'E anuluar'] as $value => $label): ?>
                                    <?php if ($value !== $issue['status']): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <button class="button button--light" type="submit">Ruaj</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($canViewHousekeeping): ?>
<section class="panel">
    <h2>Historiku i pastrimit</h2>
    <?php if ($history === []): ?>
        <p class="empty-state">Ndryshimet e pastrimit do të shfaqen këtu.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Dhoma</th><th>Nga</th><th>Në</th><th>Arsyeja</th><th>Ndryshoi</th><th>Koha</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $entry): ?>
                        <tr>
                            <td><?= e($entry['room_number']) ?></td>
                            <td><?= e($housekeepingLabels[$entry['previous_status']] ?? $entry['previous_status']) ?></td>
                            <td><?= e($housekeepingLabels[$entry['new_status']] ?? $entry['new_status']) ?></td>
                            <td><?= e($entry['reason']) ?></td>
                            <td><?= e($entry['changed_by_name'] ?? 'Përdorues i fshirë') ?></td>
                            <td><?= e($entry['changed_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="panel">
    <h2>Detyrat e stafit</h2>
    <?php if ($canManageTasks): ?>
        <form method="post" action="/staff-tasks" class="form-grid">
            <?= csrf_field() ?>
            <div><label for="task-title">Detyra</label><input id="task-title" name="title" maxlength="120" required></div>
            <div><label for="task-type">Lloji</label><select id="task-type" name="task_type"><option value="housekeeping">Pastrimi</option><option value="maintenance">Mirëmbajtja</option><option value="custom">Tjetër</option></select></div>
            <div><label for="task-priority">Prioriteti</label><select id="task-priority" name="priority"><option value="normal">Normal</option><option value="high">I lartë</option><option value="urgent">Urgjent</option><option value="low">I ulët</option></select></div>
            <div><label for="task-room">Dhoma</label><select id="task-room" name="room_id"><option value="">Pa dhomë</option><?php foreach ($rooms as $room): ?><option value="<?= e($room['id']) ?>">Dhoma <?= e($room['number']) ?></option><?php endforeach; ?></select></div>
            <div><label for="task-assignee">Cakto te</label><select id="task-assignee" name="assigned_to"><option value="">Pa caktuar</option><?php foreach ($staff as $person): ?><option value="<?= e($person['id']) ?>"><?= e($person['name']) ?> · <?= e($person['role']) ?></option><?php endforeach; ?></select></div>
            <div><label for="task-due">Afati</label><input id="task-due" name="due_at" type="datetime-local"></div>
            <div class="form-grid__wide"><label for="task-details">Përshkrimi</label><textarea id="task-details" name="details" rows="2" maxlength="4000"></textarea></div>
            <button class="button" type="submit">Krijo detyrën</button>
        </form>
    <?php endif; ?>
    <?php if ($tasks === []): ?><p class="muted">Nuk ka detyra të caktuara.</p><?php else: ?>
        <div class="table-wrap"><table class="responsive-table"><thead><tr><th>Detyra</th><th>Dhoma</th><th>Punonjësi</th><th>Afati</th><th>Prioriteti</th><th>Statusi</th><th></th></tr></thead><tbody>
        <?php foreach ($tasks as $task): ?><tr><td><strong><?= e($task['title']) ?></strong><?php if ($task['details']): ?><br><span class="muted"><?= e($task['details']) ?></span><?php endif; ?></td><td><?= e($task['room_number'] ?? '—') ?></td><td><?= e($task['assignee_name'] ?? 'Pa caktuar') ?></td><td><?= e($task['due_at'] ?? '—') ?><?= $task['due_at'] !== null && $task['due_at'] < date('Y-m-d H:i:s') && !in_array($task['status'], ['done','cancelled'], true) ? ' · VONUAR' : '' ?></td><td><?= e($task['priority']) ?></td><td><?= e($task['status']) ?></td><td><?php if (in_array($task['status'], ['open','in_progress'], true)): ?><form method="post" action="/staff-tasks/<?= e($task['id']) ?>/status" class="inline-form"><?= csrf_field() ?><select name="status" aria-label="Statusi i detyrës"><option value="in_progress">Në proces</option><option value="done">Përfunduar</option></select><button class="button button--light" type="submit">Ruaj</button></form><?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Turnet</h2>
    <?php if ($canManageShifts): ?><form method="post" action="/staff-shifts" class="form-grid"><?= csrf_field() ?><div><label for="shift-user">Punonjësi</label><select id="shift-user" name="user_id" required><?php foreach ($staff as $person): ?><option value="<?= e($person['id']) ?>"><?= e($person['name']) ?> · <?= e($person['role']) ?></option><?php endforeach; ?></select></div><div><label for="shift-start">Fillimi</label><input id="shift-start" name="starts_at" type="datetime-local" required></div><div><label for="shift-end">Mbarimi</label><input id="shift-end" name="ends_at" type="datetime-local" required></div><div><label for="shift-notes">Shënime</label><input id="shift-notes" name="notes" maxlength="500"></div><button class="button" type="submit">Planifiko turnin</button></form><?php endif; ?>
    <?php if ($shifts === []): ?><p class="muted">Nuk ka turne të planifikuara.</p><?php else: ?><div class="table-wrap"><table class="responsive-table"><thead><tr><th>Punonjësi</th><th>Roli</th><th>Fillimi</th><th>Mbarimi</th><th>Shënime</th></tr></thead><tbody><?php foreach ($shifts as $shift): ?><tr><td><?= e($shift['staff_name']) ?></td><td><?= e($shift['role']) ?></td><td><?= e($shift['starts_at']) ?></td><td><?= e($shift['ends_at']) ?></td><td><?= e($shift['notes'] ?? '—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>

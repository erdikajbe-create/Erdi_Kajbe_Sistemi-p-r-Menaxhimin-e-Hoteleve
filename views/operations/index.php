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
        <article class="stat"><span><?= e(tr($label)) ?></span><strong><?= (int) ($counts[$status] ?? 0) ?></strong></article>
    <?php endforeach; ?>
</section>

<section class="panel">
    <h2>Gjendja e pastrimit sipas dhomës</h2>
    <form method="get" action="/operations" class="filter-bar">
        <label for="room-search"><?= e(tr('Kërko dhomën')) ?><input id="room-search" name="room_search" value="<?= e($housekeepingFilters['search'] ?? '') ?>" maxlength="30" placeholder="<?= e(tr('Numri i dhomës')) ?>"></label>
        <label for="housekeeping-status-filter"><?= e(tr('Statusi')) ?><select id="housekeeping-status-filter" name="housekeeping_status"><option value=""><?= e(tr('Të gjitha')) ?></option><?php foreach ($housekeepingLabels as $status => $label): ?><option value="<?= e($status) ?>" <?= ($housekeepingFilters['housekeeping_status'] ?? '') === $status ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></label>
        <label for="housekeeping-floor-filter"><?= e(tr('Kati')) ?><input id="housekeeping-floor-filter" name="floor" type="number" min="0" max="200" value="<?= e($housekeepingFilters['floor'] ?? '') ?>"></label>
        <label class="checkbox-label"><input type="checkbox" name="arrivals_today" value="1" <?= ($housekeepingFilters['arrivals_today'] ?? '') === '1' ? 'checked' : '' ?>> <?= e(tr('Vetëm dhomat me mbërritje sot')) ?></label>
        <button class="button button--secondary" type="submit"><?= e(tr('Filtro')) ?></button>
        <a class="button button--light" href="/operations"><?= e(tr('Pastro filtrat')) ?></a>
    </form>
    <div class="operations-room-grid">
        <?php foreach ($rooms as $room): ?>
            <?php $housekeepingStatus = (string) $room['housekeeping_status']; ?>
            <article class="room-card operations-room-card">
                <div class="room-card__heading">
                    <div><p class="eyebrow"><?= e($room['room_type_name']) ?></p><h3>Dhoma <?= e($room['number']) ?></h3></div>
                    <span class="status-badge status-badge--<?= e($housekeepingStatus) ?>"><?= e($housekeepingLabels[$housekeepingStatus] ?? $housekeepingStatus) ?></span>
                    <?php if ((int) ($room['arrival_today'] ?? 0) === 1): ?><span class="status-badge status-badge--pending"><?= e(tr('Mbërritje sot')) ?></span><?php endif; ?>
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
                <?php foreach ($priorityLabels as $value => $label): ?><option value="<?= e($value) ?>" <?= $value === 'normal' ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="maintenance-assignee">Përgjegjësi</label>
            <select id="maintenance-assignee" name="assigned_to">
                <option value="">Pa caktim</option>
                <?php foreach ($maintenanceStaff as $member): ?>
                    <option value="<?= e($member['id']) ?>"><?= e($member['name']) ?> · <?= e(\HotelHub\Enums\UserRole::from($member['role'])->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="hidden" name="blocks_room" value="0"><label class="checkbox-label"><input type="checkbox" name="blocks_room" value="1" checked> <?= e(tr('Dhoma bllokohet per rezervim')) ?></label>
        <?php if ($canConfigureMaintenance): ?><div><label for="maintenance-due"><?= e(tr('Afati opsional; nese lihet bosh caktohet sipas urgjences')) ?></label><input id="maintenance-due" name="due_at" type="datetime-local"></div><?php endif; ?>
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
    <div class="operations-stats" aria-label="Permbledhje e mirembajtjes">
        <article class="stat"><span><?= e(tr('Raportime aktive')) ?></span><strong><?= e($maintenanceMetrics['open']) ?></strong></article>
        <article class="stat"><span><?= e(tr('VONUAR')) ?></span><strong><?= e($maintenanceMetrics['overdue']) ?></strong></article>
        <article class="stat"><span><?= e(tr('Urgjente')) ?></span><strong><?= e($maintenanceMetrics['urgent']) ?></strong></article>
        <article class="stat"><span><?= e(tr('Mesatarja e zgjidhjes')) ?></span><strong><?= $maintenanceMetrics['avg_resolution_minutes'] === null ? '—' : e(round($maintenanceMetrics['avg_resolution_minutes'] / 60, 1) . ' h') ?></strong></article>
        <article class="stat"><span><?= e(tr('Dhoma jo gati')) ?></span><strong><?= e(count($notReadyRooms)) ?></strong></article>
    </div>
    <p class="filter-bar"><a class="button button--secondary" href="/operations?priority=urgent#maintenance"><?= e(tr('Shiko raportimet urgjente')) ?></a><a class="button button--secondary" href="/operations?overdue=1#maintenance"><?= e(tr('Shiko raportimet e vonuara')) ?></a></p>
    <p class="muted"><?= e(tr('Afatet fillestare: urgjente 2 ore, e larte 8 ore, normale 24 ore, e ulet 72 ore. Mesatarja llogaritet nga raportimi deri te zgjidhja.')) ?></p>
    <?php if ($notReadyRooms !== []): ?><p><strong><?= e(tr('Dhoma jo gati')) ?>:</strong> <?php foreach ($notReadyRooms as $notReady): ?><span class="status-badge status-badge--<?= e($notReady['status']) ?>"><?= e($notReady['number']) ?></span> <?php endforeach; ?></p><?php endif; ?>
    <form method="get" action="/operations" class="form-grid" id="maintenance">
        <div><label for="filter-room"><?= e(tr('Dhoma')) ?></label><select id="filter-room" name="room_id"><option value=""><?= e(tr('Te gjitha')) ?></option><?php foreach ($rooms as $room): ?><option value="<?= e($room['id']) ?>" <?= (string) ($maintenanceFilters['room_id'] ?? '') === (string) $room['id'] ? 'selected' : '' ?>><?= e($room['number']) ?></option><?php endforeach; ?></select></div>
        <div><label for="filter-status"><?= e(tr('Statusi')) ?></label><select id="filter-status" name="status"><option value=""><?= e(tr('Te gjitha')) ?></option><?php foreach (['open' => 'E hapur', 'in_progress' => 'Ne proces', 'resolved' => 'E zgjidhur', 'cancelled' => 'E anuluar'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($maintenanceFilters['status'] ?? '') === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></div>
        <div><label for="filter-priority"><?= e(tr('Perparesia')) ?></label><select id="filter-priority" name="priority"><option value=""><?= e(tr('Te gjitha')) ?></option><?php foreach (['urgent' => 'Urgjente', 'high' => 'E larte', 'normal' => 'Normale', 'low' => 'E ulet'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($maintenanceFilters['priority'] ?? '') === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></div>
        <div><label for="filter-assignee"><?= e(tr('Punonjesi')) ?></label><select id="filter-assignee" name="assigned_to"><option value=""><?= e(tr('Te gjitha')) ?></option><?php foreach ($maintenanceStaff as $person): ?><option value="<?= e($person['id']) ?>" <?= (string) ($maintenanceFilters['assigned_to'] ?? '') === (string) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select></div>
        <div><label for="filter-from"><?= e(tr('Nga data')) ?></label><input id="filter-from" type="date" name="from" value="<?= e($maintenanceFilters['from'] ?? '') ?>"></div><div><label for="filter-to"><?= e(tr('Deri me')) ?></label><input id="filter-to" type="date" name="to" value="<?= e($maintenanceFilters['to'] ?? '') ?>"></div>
        <label class="checkbox-label"><input type="checkbox" name="overdue" value="1" <?= ($maintenanceFilters['overdue'] ?? '') === '1' ? 'checked' : '' ?>> <?= e(tr('Vetem te vonuarat')) ?></label><button class="button" type="submit"><?= e(tr('Filtro')) ?></button>
    </form>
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
                    <small><?= e(tr('Afati')) ?>: <?= e($issue['due_at'] ?? '—') ?><?= (int) $issue['is_overdue'] === 1 ? ' · ' . e(tr('VONUAR')) : '' ?></small>
                    <?php if ((int) $issue['blocks_room'] === 1): ?><small> · <?= e(tr('Dhoma bllokohet per rezervim')) ?></small><?php endif; ?>
                    <?php if ($issue['technician_notes']): ?><p><strong><?= e(tr('Shenime teknike')) ?>:</strong> <?= nl2br(e($issue['technician_notes'])) ?></p><?php endif; ?>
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
                            <label for="maintenance-notes-<?= e($issue['id']) ?>"><?= e(tr('Shenime teknike')) ?></label><textarea id="maintenance-notes-<?= e($issue['id']) ?>" name="technician_notes" rows="2" maxlength="4000"><?= e($issue['technician_notes'] ?? '') ?></textarea>
                            <button class="button button--light" type="submit"><?= e(tr('Ruaj')) ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canConfigureMaintenance && in_array($issue['status'], ['open', 'in_progress'], true)): ?>
                    <details><summary><?= e(tr('Ndrysho prioritetin, afatin ose pergjegjesin')) ?></summary>
                        <form method="post" action="/maintenance/<?= e($issue['id']) ?>/update" class="form-grid"><?= csrf_field() ?>
                            <div><label><?= e(tr('Perparesia')) ?><select name="priority"><?php foreach ($priorityLabels as $value => $label): ?><option value="<?= e($value) ?>" <?= $issue['priority'] === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></label></div>
                            <div><label><?= e(tr('Afati')) ?><input type="datetime-local" name="due_at" value="<?= e($issue['due_at'] ? date('Y-m-d\\TH:i', strtotime($issue['due_at'])) : '') ?>" required></label></div>
                            <div><label><?= e(tr('Punonjesi')) ?><select name="assigned_to"><option value=""><?= e(tr('Pa caktim')) ?></option><?php foreach ($maintenanceStaff as $person): ?><option value="<?= e($person['id']) ?>" <?= (string) $issue['assigned_to'] === (string) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select></label></div>
                            <input type="hidden" name="blocks_room" value="0"><label class="checkbox-label"><input type="checkbox" name="blocks_room" value="1" <?= (int) $issue['blocks_room'] === 1 ? 'checked' : '' ?>> <?= e(tr('Dhoma bllokohet per rezervim')) ?></label><button class="button" type="submit"><?= e(tr('Ruaj')) ?></button>
                        </form>
                    </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($canViewMaintenance): ?>
<section class="panel">
    <h2><?= e(tr('Historiku i mirembajtjes')) ?></h2>
    <?php if ($maintenanceHistory === []): ?><p class="muted"><?= e(tr('Ende nuk ka ndryshime ne historik.')) ?></p><?php else: ?>
    <div class="table-wrap"><table class="responsive-table"><thead><tr><th><?= e(tr('Dhoma')) ?></th><th><?= e(tr('Veprimi')) ?></th><th><?= e(tr('Statusi')) ?></th><th><?= e(tr('Ndryshoi')) ?></th><th><?= e(tr('Koha')) ?></th><th><?= e(tr('Detajet')) ?></th></tr></thead><tbody>
    <?php foreach ($maintenanceHistory as $entry): ?><tr><td><?= e($entry['room_number']) ?></td><td><?= e(tr($entry['event_type'])) ?></td><td><?= e(tr($maintenanceLabels[$entry['new_status']] ?? $entry['new_status'])) ?></td><td><?= e($entry['actor_name'] ?? '—') ?></td><td><?= e($entry['changed_at']) ?></td><td><?php if ($entry['details']): ?><code><?= e($entry['details']) ?></code><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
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

<?php require __DIR__ . '/event-space-operations.php'; ?>

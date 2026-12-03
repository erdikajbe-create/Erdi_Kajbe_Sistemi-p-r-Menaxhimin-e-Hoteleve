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
        <div><h1>Pastrimi dhe mirëmbajtja</h1><p>Menaxho gatishmërinë e dhomave dhe ndiq defektet e raportuara.</p></div>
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

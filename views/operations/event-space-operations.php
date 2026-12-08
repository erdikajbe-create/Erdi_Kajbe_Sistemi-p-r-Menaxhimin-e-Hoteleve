<?php
$eventSpaces = $eventSpaces ?? [];
$eventSpaceHousekeepingHistory = $eventSpaceHousekeepingHistory ?? [];
$eventSpaceDefects = $eventSpaceDefects ?? [];
$eventSpaceDefectMetrics = $eventSpaceDefectMetrics ?? ['summary' => [], 'by_space' => [], 'by_category' => [], 'by_priority' => [], 'by_status' => []];
$eventSpaceDefectHistory = $eventSpaceDefectHistory ?? [];
$eventSpaceDefectFilters = $eventSpaceDefectFilters ?? [];
$eventSpaceMaintenanceStaff = $eventSpaceMaintenanceStaff ?? [];
$eventSpaceBookings = $eventSpaceBookings ?? [];
$eventHousekeepingCounts = array_count_values(array_column($eventSpaces, 'housekeeping_status'));
$eventDefectCategories = [
    'audio_visual' => 'Audio/video', 'electrical' => 'Elektrike', 'hvac' => 'Ngrohje dhe ventilim',
    'plumbing' => 'Hidraulikë', 'furniture' => 'Mobilie', 'structural' => 'Strukturë',
    'cleaning_damage' => 'Dëmtim gjatë pastrimit', 'other' => 'Tjetër',
];
$eventDefectStatuses = ['open' => 'E hapur', 'in_progress' => 'Në proces', 'resolved' => 'E zgjidhur', 'cancelled' => 'E anuluar'];
$eventDefectPriorities = ['urgent' => 'Urgjente', 'high' => 'E lartë', 'normal' => 'Normale', 'low' => 'E ulët'];
?>

<?php if ($canViewEventHousekeeping): ?>
<section class="panel event-space-ops" id="event-space-housekeeping">
    <div class="section-heading"><div><p class="eyebrow"><?= e(tr('PASTRIMI I SALLAVE')) ?></p><h2><?= e(tr('Sallat e eventeve — pastrimi')) ?></h2><p class="muted"><?= e(tr('Gjendja, eventi i radhës dhe koha e pastrimit për secilën sallë.')) ?></p></div></div>
    <div class="operations-stats">
        <article class="stat"><span><?= e(tr('Gati')) ?></span><strong><?= (int) ($eventHousekeepingCounts['ready'] ?? 0) ?></strong></article>
        <article class="stat"><span><?= e(tr('Në pastrim')) ?></span><strong><?= (int) ($eventHousekeepingCounts['in_cleaning'] ?? 0) ?></strong></article>
        <article class="stat"><span><?= e(tr('Duhet pastruar')) ?></span><strong><?= (int) ($eventHousekeepingCounts['needs_cleaning'] ?? 0) ?></strong></article>
    </div>
    <?php if ($eventSpaces === []): ?><p class="empty-state"><?= e(tr('Nuk ka salla të regjistruara.')) ?></p><?php else: ?>
    <div class="event-space-ops__grid">
        <?php foreach ($eventSpaces as $space): $status = (string) $space['housekeeping_status']; ?>
        <article class="event-space-ops__card">
            <div class="event-space-ops__card-head"><div><p class="eyebrow"><?= e($space['code']) ?></p><h3><?= e($space['name']) ?></h3></div><span class="status-badge status-badge--<?= e($status) ?>"><?= e(tr(match ($status) { 'ready' => 'Gati', 'in_cleaning' => 'Në pastrim', default => 'Duhet pastruar' })) ?></span></div>
            <p class="muted"><?= e($space['min_capacity']) ?>–<?= e($space['max_capacity']) ?> <?= e(tr('persona')) ?> · <?= (int) $space['cleanup_minutes'] ?> <?= e(tr('minuta pastrim')) ?></p>
            <?php if ($space['current_event'] !== null): ?><p class="event-space-ops__event"><strong><?= e(tr('Aktualisht')) ?>:</strong> <?= e($space['current_event']['code']) ?> · <?= e($space['current_event']['title']) ?></p>
            <?php elseif ($space['next_event'] !== null): ?><p class="event-space-ops__event"><strong><?= e($status === 'ready' ? tr('Gati për eventin e radhës') : tr('Eventi i radhës')) ?>:</strong> <?= e($space['next_event']['code']) ?> · <?= e($space['next_event']['title']) ?> <small><?= e(date('d.m.Y H:i', strtotime($space['next_event']['starts_at']))) ?></small></p>
            <?php else: ?><p class="muted"><?= e(tr('Nuk ka event të planifikuar.')) ?></p><?php endif; ?>
            <?php if ($canManageEventHousekeeping && $status !== 'ready'): $nextHousekeeping = $status === 'needs_cleaning' ? 'in_cleaning' : 'ready'; ?>
                <form method="post" action="/operations/event-spaces/<?= e($space['id']) ?>/housekeeping" class="event-space-ops__action"><?= csrf_field() ?><input type="hidden" name="status" value="<?= e($nextHousekeeping) ?>"><label><span><?= e(tr('Arsyeja e ndryshimit')) ?></span><input name="reason" maxlength="180" value="<?= e($nextHousekeeping === 'ready' ? 'Pastrimi u përfundua' : 'Filloi pastrimi') ?>" required></label><button class="button" type="submit"><?= e(tr($nextHousekeeping === 'ready' ? 'Shëno gati' : 'Nis pastrimin')) ?></button></form>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <details class="event-space-ops__history"><summary><?= e(tr('Historiku i pastrimit të sallave')) ?></summary>
        <?php if ($eventSpaceHousekeepingHistory === []): ?><p class="muted"><?= e(tr('Nuk ka ende historik.')) ?></p><?php else: ?>
        <div class="table-wrap"><table class="responsive-table"><thead><tr><th><?= e(tr('Salla')) ?></th><th><?= e(tr('Nga statusi')) ?></th><th><?= e(tr('Në statusin')) ?></th><th><?= e(tr('Arsyeja')) ?></th><th><?= e(tr('Ndryshoi')) ?></th><th><?= e(tr('Data')) ?></th></tr></thead><tbody>
            <?php foreach ($eventSpaceHousekeepingHistory as $entry): ?><tr><td><?= e($entry['space_name']) ?></td><td><?= e(tr($entry['previous_status'])) ?></td><td><?= e(tr($entry['new_status'])) ?></td><td><?= e($entry['reason']) ?></td><td><?= e($entry['actor_name'] ?? '—') ?></td><td><?= e($entry['changed_at']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </details>
</section>
<?php endif; ?>

<?php if ($canViewEventDefects): $eventDefectSummary = $eventSpaceDefectMetrics['summary'] ?? []; ?>
<section class="panel event-space-ops" id="event-space-defects">
    <div class="section-heading"><div><p class="eyebrow"><?= e(tr('MIRËMBAJTJA E SALLAVE')) ?></p><h2><?= e(tr('Defektet e sallave të eventeve')) ?></h2><p class="muted"><?= e(tr('Raportim dhe ndjekje e defekteve pa bllokuar rezervimet ekzistuese.')) ?></p></div><a class="button button--light" href="/operations/event-space-defects.csv?<?= e(http_build_query($eventSpaceDefectFilters)) ?>"><?= e(tr('Eksporto CSV')) ?></a></div>
    <div class="operations-stats">
        <article class="stat"><span><?= e(tr('Defekte aktive')) ?></span><strong><?= (int) ($eventDefectSummary['active'] ?? 0) ?></strong></article>
        <article class="stat"><span><?= e(tr('Urgjente')) ?></span><strong><?= (int) ($eventDefectSummary['urgent'] ?? 0) ?></strong></article>
        <article class="stat"><span><?= e(tr('Mbi SLA — 48 orë')) ?></span><strong><?= (int) ($eventDefectSummary['over_sla'] ?? 0) ?></strong></article>
        <article class="stat"><span><?= e(tr('Mesatarja e zgjidhjes')) ?></span><strong><?= ($eventDefectSummary['avg_resolution_minutes'] ?? null) === null ? '—' : e(number_format((float) $eventDefectSummary['avg_resolution_minutes'] / 60, 1) . ' h') ?></strong></article>
    </div>
    <div class="event-space-ops__reports">
        <?php foreach ([['by_space', 'Defekte sipas sallës'], ['by_category', 'Sipas kategorisë'], ['by_priority', 'Sipas prioritetit'], ['by_status', 'Sipas statusit']] as [$key, $label]): ?>
        <div class="event-space-ops__report"><h3><?= e(tr($label)) ?></h3><ul><?php foreach (($eventSpaceDefectMetrics[$key] ?? []) as $item): ?><li><span><?= e(tr($eventDefectCategories[$item['category']] ?? $eventDefectPriorities[$item['priority']] ?? $eventDefectStatuses[$item['status']] ?? $item['name'] ?? '')) ?></span><strong><?= (int) $item['count'] ?></strong></li><?php endforeach; ?><?php if (($eventSpaceDefectMetrics[$key] ?? []) === []): ?><li class="muted"><?= e(tr('Nuk ka të dhëna.')) ?></li><?php endif; ?></ul></div>
        <?php endforeach; ?>
    </div>
    <form method="get" action="/operations" class="form-grid event-space-ops__filters">
        <div><label for="event-defect-space"><?= e(tr('Salla')) ?></label><select id="event-defect-space" name="space_id"><option value=""><?= e(tr('Të gjitha sallat')) ?></option><?php foreach ($eventSpaces as $space): ?><option value="<?= e($space['id']) ?>" <?= (string) ($eventSpaceDefectFilters['space_id'] ?? '') === (string) $space['id'] ? 'selected' : '' ?>><?= e($space['name']) ?></option><?php endforeach; ?></select></div>
        <div><label for="event-defect-status"><?= e(tr('Statusi')) ?></label><select id="event-defect-status" name="status"><option value=""><?= e(tr('Të gjitha')) ?></option><?php foreach ($eventDefectStatuses as $value => $label): ?><option value="<?= e($value) ?>" <?= ($eventSpaceDefectFilters['status'] ?? '') === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></div>
        <div><label for="event-defect-priority"><?= e(tr('Prioriteti')) ?></label><select id="event-defect-priority" name="priority"><option value=""><?= e(tr('Të gjitha')) ?></option><?php foreach ($eventDefectPriorities as $value => $label): ?><option value="<?= e($value) ?>" <?= ($eventSpaceDefectFilters['priority'] ?? '') === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></div>
        <div><label for="event-defect-category"><?= e(tr('Kategoria')) ?></label><select id="event-defect-category" name="category"><option value=""><?= e(tr('Të gjitha')) ?></option><?php foreach ($eventDefectCategories as $value => $label): ?><option value="<?= e($value) ?>" <?= ($eventSpaceDefectFilters['category'] ?? '') === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></div>
        <label class="checkbox-label"><input type="checkbox" name="over_sla" value="1" <?= ($eventSpaceDefectFilters['over_sla'] ?? '') === '1' ? 'checked' : '' ?>> <?= e(tr('Vetëm mbi SLA')) ?></label><button class="button" type="submit"><?= e(tr('Filtro')) ?></button>
    </form>
    <?php if ($canReportEventDefects): ?>
    <details class="event-space-ops__report-form"><summary><?= e(tr('Raporto defekt në sallë')) ?></summary>
        <form method="post" action="/operations/event-space-defects" class="form-grid"><?= csrf_field() ?>
            <div><label for="event-defect-create-space"><?= e(tr('Salla')) ?></label><select id="event-defect-create-space" name="space_id" required><?php foreach ($eventSpaces as $space): ?><option value="<?= e($space['id']) ?>"><?= e($space['code'] . ' · ' . $space['name']) ?></option><?php endforeach; ?></select></div>
            <div><label for="event-defect-create-event"><?= e(tr('Eventi (opsional)')) ?></label><select id="event-defect-create-event" name="event_booking_id"><option value=""><?= e(tr('Pa event të lidhur')) ?></option><?php foreach ($eventSpaceBookings as $booking): ?><option value="<?= e($booking['id']) ?>"><?= e($booking['code'] . ' · ' . $booking['title'] . ' — ' . $booking['space_name']) ?></option><?php endforeach; ?></select></div>
            <div><label for="event-defect-create-category"><?= e(tr('Kategoria')) ?></label><select id="event-defect-create-category" name="category" required><?php foreach ($eventDefectCategories as $value => $label): ?><option value="<?= e($value) ?>"><?= e(tr($label)) ?></option><?php endforeach; ?></select></div>
            <div><label for="event-defect-create-priority"><?= e(tr('Prioriteti')) ?></label><select id="event-defect-create-priority" name="priority" required><?php foreach ($eventDefectPriorities as $value => $label): ?><option value="<?= e($value) ?>"><?= e(tr($label)) ?></option><?php endforeach; ?></select></div>
            <div><label for="event-defect-create-assignee"><?= e(tr('Cakto te')) ?></label><select id="event-defect-create-assignee" name="assigned_to"><option value=""><?= e(tr('Pa caktim')) ?></option><?php foreach ($eventSpaceMaintenanceStaff as $member): ?><option value="<?= e($member['id']) ?>"><?= e($member['name']) ?></option><?php endforeach; ?></select></div>
            <div class="form-grid__wide"><label for="event-defect-create-description"><?= e(tr('Përshkrimi i defektit')) ?></label><textarea id="event-defect-create-description" name="description" maxlength="4000" rows="3" required></textarea></div>
            <button class="button" type="submit"><?= e(tr('Regjistro defektin')) ?></button>
        </form>
    </details><?php endif; ?>
    <?php if ($eventSpaceDefects === []): ?><p class="empty-state"><?= e(tr('Nuk ka defekte sipas filtrave të zgjedhur.')) ?></p><?php else: ?>
    <div class="event-space-ops__defects">
        <?php foreach ($eventSpaceDefects as $defect): ?>
        <article class="event-space-ops__defect"><div class="event-space-ops__card-head"><div><p class="eyebrow"><?= e($defect['space_name']) ?> · <?= e(tr($eventDefectCategories[$defect['category']] ?? $defect['category'])) ?></p><h3><?= e($eventDefectPriorities[$defect['priority']] ?? $defect['priority']) ?> · <?= e(tr($eventDefectStatuses[$defect['status']] ?? $defect['status'])) ?></h3></div><span class="status-badge status-badge--<?= e($defect['priority']) ?>"><?= e(tr($eventDefectPriorities[$defect['priority']] ?? $defect['priority'])) ?></span></div>
            <p><?= nl2br(e($defect['description'])) ?></p><p class="muted"><?= e(tr('Raportoi')) ?>: <?= e($defect['reporter_name'] ?? '—') ?> · <?= e(tr('Caktuar te')) ?>: <?= e($defect['assignee_name'] ?? tr('Pa caktim')) ?> · <?= e($defect['created_at']) ?><?php if ($defect['event_code']): ?> · <?= e(tr('Eventi')) ?> <?= e($defect['event_code']) ?><?php endif; ?><?php if ((int) $defect['is_over_sla']): ?> · <strong><?= e(tr('Mbi SLA 48 orë')) ?></strong><?php endif; ?></p>
            <?php if ($canManageEventDefects && in_array($defect['status'], ['open','in_progress'], true)): ?>
            <form method="post" action="/operations/event-space-defects/<?= e($defect['id']) ?>" class="form-grid event-space-ops__action"><?= csrf_field() ?><div><label><?= e(tr('Statusi')) ?><select name="status"><?php foreach ($eventDefectStatuses as $value => $label): ?><option value="<?= e($value) ?>" <?= $defect['status'] === $value ? 'selected' : '' ?>><?= e(tr($label)) ?></option><?php endforeach; ?></select></label></div><div><label><?= e(tr('Cakto te')) ?><select name="assigned_to"><option value=""><?= e(tr('Pa caktim')) ?></option><?php foreach ($eventSpaceMaintenanceStaff as $member): ?><option value="<?= e($member['id']) ?>" <?= (string) $defect['assigned_to'] === (string) $member['id'] ? 'selected' : '' ?>><?= e($member['name']) ?></option><?php endforeach; ?></select></label></div><button class="button button--secondary" type="submit"><?= e(tr('Ruaj ndryshimet')) ?></button></form>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </div><?php endif; ?>
    <details class="event-space-ops__history"><summary><?= e(tr('Historiku i defekteve')) ?></summary>
        <?php if ($eventSpaceDefectHistory === []): ?><p class="muted"><?= e(tr('Nuk ka ende historik.')) ?></p><?php else: ?><div class="table-wrap"><table class="responsive-table"><thead><tr><th><?= e(tr('Salla')) ?></th><th><?= e(tr('Veprimi')) ?></th><th><?= e(tr('Statusi i ri')) ?></th><th><?= e(tr('Ndryshoi')) ?></th><th><?= e(tr('Data')) ?></th></tr></thead><tbody><?php foreach ($eventSpaceDefectHistory as $entry): ?><tr><td><?= e($entry['space_name']) ?></td><td><?= e(tr($entry['event_type'])) ?></td><td><?= e($entry['new_status'] ? tr($eventDefectStatuses[$entry['new_status']] ?? $entry['new_status']) : '—') ?></td><td><?= e($entry['actor_name'] ?? '—') ?></td><td><?= e($entry['changed_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </details>
</section>
<?php endif; ?>

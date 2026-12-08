<?php
$summary = $report['summary'];
$statusLabels = ['inquiry' => 'Kërkesë', 'offered' => 'Ofertë', 'pending' => 'Në pritje', 'confirmed' => 'E konfirmuar', 'in_progress' => 'Në proces', 'completed' => 'E përfunduar', 'cancelled' => 'E anuluar'];
$maxSpaceRevenue = max(array_map(static fn (array $row): float => (float) $row['revenue'], $report['spaces']) ?: [0]);
?>
<section class="page-heading page-heading--split">
    <div><p class="eyebrow"><?= e(tr('ANALITIKA E EVENTEVE')) ?></p><h1><?= e(tr('Raporti financiar i eventeve')) ?></h1><p class="muted"><?= e(tr('Përmbledhje e të ardhurave, arkëtimeve, kostove dhe zënies së sallave.')) ?></p></div>
    <div class="page-heading__actions"><a class="button button--light" href="/admin/reports/events.csv?<?= e(http_build_query($filters)) ?>"><?= e(tr('Eksporto CSV')) ?></a><a class="button" href="/admin/reports/events/print?<?= e(http_build_query($filters)) ?>" target="_blank" rel="noopener"><?= e(tr('Versioni për printim')) ?></a></div>
</section>

<section class="panel event-report-filter"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('FILTRO RAPORTIN')) ?></p><h2><?= e(tr('Periudha dhe lloji i eventit')) ?></h2></div><p class="muted"><?= e(tr('Gjeneruar më')) ?> <?= e($generatedAt) ?></p></div>
    <form method="get" action="/admin/reports/events" class="form-grid">
        <div><label for="event-report-from"><?= e(tr('Nga data')) ?></label><input id="event-report-from" type="date" name="from" value="<?= e($filters['from']) ?>" required></div>
        <div><label for="event-report-to"><?= e(tr('Deri më')) ?></label><input id="event-report-to" type="date" name="to" value="<?= e($filters['to']) ?>" required></div>
        <div><label for="event-report-space"><?= e(tr('Salla')) ?></label><select id="event-report-space" name="space_id"><option value=""><?= e(tr('Të gjitha sallat')) ?></option><?php foreach ($spaces as $space): ?><option value="<?= e($space['id']) ?>" <?= (string) ($filters['space_id'] ?? '') === (string) $space['id'] ? 'selected' : '' ?>><?= e($space['name']) ?></option><?php endforeach; ?></select></div>
        <div><label for="event-report-status"><?= e(tr('Statusi')) ?></label><select id="event-report-status" name="status"><option value=""><?= e(tr('Të gjitha')) ?></option><?php foreach ($statuses as $status): ?><option value="<?= e($status) ?>" <?= ($filters['status'] ?? '') === $status ? 'selected' : '' ?>><?= e(tr($statusLabels[$status] ?? $status)) ?></option><?php endforeach; ?></select></div>
        <div><label for="event-report-type"><?= e(tr('Lloji i eventit')) ?></label><select id="event-report-type" name="event_type"><option value=""><?= e(tr('Të gjitha')) ?></option><?php foreach ($eventTypes as $type): ?><option value="<?= e($type) ?>" <?= ($filters['event_type'] ?? '') === $type ? 'selected' : '' ?>><?= e($type) ?></option><?php endforeach; ?></select></div>
        <button class="button" type="submit"><?= e(tr('Përditëso')) ?></button>
    </form>
</section>

<section class="stat-grid event-report-stats" aria-label="<?= e(tr('Përmbledhja')) ?>">
    <article class="stat"><p class="stat__label"><?= e(tr('Të ardhura totale')) ?></p><p class="stat__value"><?= e(money($summary['revenue'])) ?></p><p class="stat__hint"><?= e(tr('Valuta')) ?>: EUR</p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Të arkëtuara')) ?></p><p class="stat__value"><?= e(money($summary['collected'])) ?></p><p class="stat__hint"><?= e(tr('Avanse')) ?>: <?= e(money($summary['advance_amount'])) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Të papaguara / borxh')) ?></p><p class="stat__value"><?= e(money($summary['open_balance'])) ?></p><p class="stat__hint"><?= e($summary['overdue_installment_count']) ?> <?= e(tr('këste të vonuara')) ?> · <?= e(money($summary['overdue_installment_amount'])) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Kosto')) ?></p><p class="stat__value"><?= e(money($summary['cost_total'])) ?></p><p class="stat__hint"><?= e(tr('Fitimi neto')) ?>: <?= e(money($summary['net_profit'])) ?></p></article>
</section>

<div class="event-report-grid">
    <section class="panel"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('ZËNIA')) ?></p><h2><?= e(tr('Zënia e sallave')) ?></h2></div><strong class="event-report-occupancy"><?= e($summary['occupancy_percent']) ?>%</strong></div><div class="meter"><span style="width:<?= e($summary['occupancy_percent']) ?>%"></span></div><p class="muted"><?= e($summary['used_hours']) ?> <?= e(tr('orë të zëna')) ?> / <?= e($summary['available_hours']) ?> <?= e(tr('orë të mundshme')) ?></p></section>
    <section class="panel"><p class="eyebrow"><?= e(tr('STATUSI I EVENTEVE')) ?></p><h2><?= e(tr('Eventet sipas statusit')) ?></h2><div class="event-report-statuses"><?php foreach ($statusLabels as $key => $label): ?><div><span><?= e(tr($label)) ?></span><strong><?= (int) ($report['statuses'][$key] ?? 0) ?></strong></div><?php endforeach; ?><div><span><?= e(tr('Anulime')) ?></span><strong><?= (int) $summary['cancellations'] ?></strong></div><div><span><?= e(tr('Evente gjithsej')) ?></span><strong><?= (int) $summary['event_count'] ?></strong></div></div></section>
</div>

<div class="event-report-grid">
    <section class="panel"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('SALLAT')) ?></p><h2><?= e(tr('Të ardhurat sipas sallës')) ?></h2></div><span class="report-unit">EUR</span></div>
        <?php if ($report['spaces'] === []): ?><p class="muted"><?= e(tr('Nuk ka të dhëna.')) ?></p><?php else: ?><ul class="event-report-bars"><?php foreach ($report['spaces'] as $row): $width = $maxSpaceRevenue > 0 ? max(2, round((float) $row['revenue'] / $maxSpaceRevenue * 100)) : 0; ?><li><div><strong><?= e($row['space_name']) ?></strong><span><?= e($row['event_count']) ?> <?= e(tr('evente')) ?></span></div><span class="event-report-bars__track"><span style="width:<?= e($width) ?>%"></span></span><strong><?= e(money($row['revenue'])) ?></strong><small><?= e(tr('Arkëtuara')) ?> <?= e(money($row['collected'])) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    <section class="panel"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('PERIUDHA')) ?></p><h2><?= e(tr('Të ardhurat sipas muajit')) ?></h2></div><span class="report-unit">EUR</span></div>
        <?php if ($report['months'] === []): ?><p class="muted"><?= e(tr('Nuk ka të dhëna.')) ?></p><?php else: ?><ul class="event-report-bars"><?php foreach ($report['months'] as $row): $width = $maxMonthRevenue > 0 ? max(2, round((float) $row['revenue'] / $maxMonthRevenue * 100)) : 0; ?><li><div><strong><?= e($row['month']) ?></strong><span><?= e($row['event_count']) ?> <?= e(tr('evente')) ?></span></div><span class="event-report-bars__track"><span style="width:<?= e($width) ?>%"></span></span><strong><?= e(money($row['revenue'])) ?></strong></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>

<section class="panel event-report-table"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('MË TË ARDHURAT')) ?></p><h2><?= e(tr('Eventet me të ardhurat më të larta')) ?></h2></div></div>
    <?php if ($report['top_events'] === []): ?><p class="muted"><?= e(tr('Nuk ka të dhëna.')) ?></p><?php else: ?><div class="table-wrap"><table class="responsive-table"><thead><tr><th><?= e(tr('Kodi')) ?></th><th><?= e(tr('Eventi')) ?></th><th><?= e(tr('Salla')) ?></th><th><?= e(tr('Statusi')) ?></th><th><?= e(tr('Data')) ?></th><th><?= e(tr('Gjithsej')) ?></th><th><?= e(tr('Arkëtuara')) ?></th></tr></thead><tbody><?php foreach ($report['top_events'] as $event): ?><tr><td><a href="/admin/events?id=<?= (int) $event['id'] ?>"><?= e($event['code']) ?></a></td><td><?= e($event['title']) ?></td><td><?= e($event['space_name']) ?></td><td><?= e(tr($statusLabels[$event['status']] ?? $event['status'])) ?></td><td><?= e($event['starts_at']) ?></td><td><?= e(money($event['total_amount'])) ?></td><td><?= e(money($event['collected'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>

<section class="panel event-report-table"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('BILANCET')) ?></p><h2><?= e(tr('Evente me balancë të hapur')) ?></h2></div></div>
    <?php if ($report['open_balances'] === []): ?><p class="muted"><?= e(tr('Nuk ka evente me bilanc të hapur.')) ?></p><?php else: ?><div class="table-wrap"><table class="responsive-table"><thead><tr><th><?= e(tr('Kodi')) ?></th><th><?= e(tr('Eventi')) ?></th><th><?= e(tr('Salla')) ?></th><th><?= e(tr('Data')) ?></th><th><?= e(tr('Gjithsej')) ?></th><th><?= e(tr('Arkëtuara')) ?></th><th><?= e(tr('Bilanci')) ?></th><th></th></tr></thead><tbody><?php foreach ($report['open_balances'] as $event): ?><tr><td><?= e($event['code']) ?></td><td><?= e($event['title']) ?></td><td><?= e($event['space_name']) ?></td><td><?= e($event['starts_at']) ?></td><td><?= e(money($event['total_amount'])) ?></td><td><?= e(money($event['collected'])) ?></td><td><strong><?= e(money($event['balance'])) ?></strong></td><td><a class="button button--secondary" href="/admin/events?id=<?= (int) $event['id'] ?>#payments"><?= e(tr('Hap eventin')) ?></a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>

<?php
$summary = $report['summary'];
$statusLabels = ['inquiry' => 'Kërkesë', 'offered' => 'Ofertë', 'pending' => 'Në pritje', 'confirmed' => 'E konfirmuar', 'in_progress' => 'Në proces', 'completed' => 'E përfunduar', 'cancelled' => 'E anuluar'];
$maxSpaceRevenue = max(array_map(static fn (array $row): float => (float) $row['revenue'], $report['spaces']) ?: [0]);
?>
<?php if ($print): ?>
<!doctype html>
<html lang="<?= e(\HotelHub\Core\Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(tr($title)) ?></title>
    <link rel="stylesheet" href="/css/event-report.css">
</head>
<body class="event-print">
    <button id="event-print" type="button"><?= e(tr('Printo')) ?></button>
    <script src="/js/event-print.js" defer></script>
    <h1><?= e(tr($title)) ?></h1>
    <p><?= e($filters['from']) ?> – <?= e($filters['to']) ?> · EUR</p>
    <?php foreach ($spaces as $space): ?>
        <?php if ((int) $space['id'] === $filters['space_id']): ?><p><?= e($space['name']) ?></p><?php endif; ?>
    <?php endforeach; ?>
    <?php if ($filters['status']): ?><p><?= e(tr($statusLabels[$filters['status']])) ?></p><?php endif; ?>
    <?php if ($filters['event_type']): ?><p><?= e(tr($filters['event_type'])) ?></p><?php endif; ?>
<?php else: ?>
<link rel="stylesheet" href="/css/event-report.css">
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

<?php endif; ?>

<section class="stat-grid event-report-stats" aria-label="<?= e(tr('Përmbledhja')) ?>">
    <article class="stat"><p class="stat__label"><?= e(tr('Të ardhura totale')) ?></p><p class="stat__value"><?= e(money($summary['revenue'])) ?></p><p class="stat__hint"><?= e(tr('Valuta')) ?>: EUR</p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Të arkëtuara')) ?></p><p class="stat__value"><?= e(money($summary['collected'])) ?></p><p class="stat__hint"><?= e(tr('Avanse')) ?>: <?= e(money($summary['advance_amount'])) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Të papaguara / borxh')) ?></p><p class="stat__value"><?= e(money($summary['open_balance'])) ?></p><p class="stat__hint"><?= e($summary['overdue_installment_count']) ?> <?= e(tr('këste të vonuara')) ?> · <?= e(money($summary['overdue_installment_amount'])) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Kosto')) ?></p><p class="stat__value"><?= e(money($summary['cost_total'])) ?></p><p class="stat__hint"><?= e(tr('Fitimi neto')) ?>: <?= e(money($summary['net_profit'])) ?></p></article>
</section>

<div class="event-report-grid">
    <section class="panel"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('ZËNIA')) ?></p><h2><?= e(tr('Zënia e sallave')) ?></h2></div><strong class="event-report-occupancy"><?= e($summary['occupancy_percent']) ?>%</strong></div><progress max="100" value="<?= e($summary['occupancy_percent']) ?>" aria-hidden="true"></progress><p class="muted"><?= e($summary['used_hours']) ?> <?= e(tr('orë të zëna')) ?> / <?= e($summary['available_hours']) ?> <?= e(tr('orë të mundshme')) ?></p></section>
    <section class="panel"><p class="eyebrow"><?= e(tr('STATUSI I EVENTEVE')) ?></p><h2><?= e(tr('Eventet sipas statusit')) ?></h2><div class="event-report-statuses"><?php foreach ($statusLabels as $key => $label): ?><div><span><?= e(tr($label)) ?></span><strong><?= (int) ($report['statuses'][$key] ?? 0) ?></strong></div><?php endforeach; ?><div><span><?= e(tr('Evente gjithsej')) ?></span><strong><?= (int) $summary['event_count'] ?></strong></div></div></section>
</div>

<div class="event-report-grid">
    <section class="panel"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('SALLAT')) ?></p><h2><?= e(tr('Të ardhurat sipas sallës')) ?></h2></div><span class="report-unit">EUR</span></div>
        <?php if ($report['spaces'] === []): ?><p class="muted"><?= e(tr('Nuk ka të dhëna.')) ?></p><?php else: ?><ul class="event-report-bars"><?php foreach ($report['spaces'] as $row): $width = $maxSpaceRevenue > 0 ? max(0, round((float) $row['revenue'] / $maxSpaceRevenue * 100)) : 0; ?><li><div><strong><?= e($row['space_name']) ?></strong><span><?= e($row['event_count']) ?> <?= e(tr('evente')) ?></span></div><progress max="100" value="<?= e($width) ?>" aria-hidden="true"></progress><strong><?= e(money($row['revenue'])) ?></strong><small><?= e(tr('Arkëtuara')) ?> <?= e(money($row['collected'])) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    <section class="panel"><div class="section-heading"><div><p class="eyebrow"><?= e(tr('PERIUDHA')) ?></p><h2><?= e(tr('Të ardhurat sipas muajit')) ?></h2></div><span class="report-unit">EUR</span></div>
        <?php if ($report['months'] === []): ?><p class="muted"><?= e(tr('Nuk ka të dhëna.')) ?></p><?php else: ?><ul class="event-report-bars"><?php foreach ($report['months'] as $row): $width = $maxMonthRevenue > 0 ? max(0, round((float) $row['revenue'] / $maxMonthRevenue * 100)) : 0; ?><li><div><strong><?= e($row['month']) ?></strong><span><?= e($row['event_count']) ?> <?= e(tr('evente')) ?></span></div><progress max="100" value="<?= e($width) ?>" aria-hidden="true"></progress><strong><?= e(money($row['revenue'])) ?></strong></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>

<?php foreach (['top_events', 'open_balances'] as $section):
    $open = $section === 'open_balances';
    $columns = ['code' => 'Kodi', 'title' => 'Eventi', 'space_name' => 'Salla'];
    if (!$open) $columns['status'] = 'Statusi';
    $columns += ['starts_at' => 'Data', 'total_amount' => 'Gjithsej', 'collected' => 'Arkëtuara'];
    if ($open) $columns['balance'] = 'Bilanci';
?>
<section class="panel event-report-table">
    <div class="section-heading">
        <div>
            <p class="eyebrow"><?= e(tr($open ? 'BILANCET' : 'TË ARDHURAT')) ?></p>
            <h2><?= e(tr($open ? 'Evente me bilanc të hapur' : 'Eventet me të ardhurat më të larta')) ?></h2>
        </div>
    </div>
    <?php if (!$report[$section]): ?>
        <p class="muted"><?= e(tr($open ? 'Nuk ka evente me bilanc të hapur.' : 'Nuk ka të dhëna.')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="responsive-table">
                <thead><tr>
                    <?php foreach ($columns as $label): ?><th scope="col"><?= e(tr($label)) ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($report[$section] as $event): ?>
                    <tr>
                    <?php foreach ($columns as $field => $label): ?>
                        <td data-label="<?= e(tr($label)) ?>">
                            <?php if ($field === 'code' && !$print): ?>
                                <a href="/admin/events?id=<?= (int) $event['id'] ?><?= $open ? '#payments' : '' ?>"><?= e($event['code']) ?></a>
                            <?php else: ?>
                                <?= e(match ($field) {
                                    'status' => tr($statusLabels[$event['status']] ?? $event['status']),
                                    'total_amount', 'collected', 'balance' => money($event[$field]),
                                    default => $event[$field],
                                }) ?>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endforeach; ?>
<?php if ($print): ?></body></html><?php endif; ?>

<?php
$occupancy = $stats['total_rooms'] > 0 ? (int) round($stats['occupied_rooms'] / $stats['total_rooms'] * 100) : 0;
$maxRevenue = max(array_map(static fn (array $row): float => (float) $row['revenue'], $revenue) ?: [0]);
$unoccupiedRooms = max(0, $stats['total_rooms'] - $stats['occupied_rooms']);
?>
<section class="page-heading page-heading--split">
    <div><p class="eyebrow"><?= e(tr('Pasqyra e ditës')) ?></p><h1><?= e(tr('Dashboard')) ?></h1><p class="muted"><?= e(date_al($today)) ?></p></div>
    <a class="button" href="/reservations/create">+ <?= e(tr('Rezervim i ri')) ?></a>
</section>

<section class="dashboard-shortcuts" aria-label="<?= e(tr('Veprime të shpejta')) ?>">
    <a href="/reservations?status=pending"><span>◷</span><strong><?= e($stats['pending_reservations']) ?> <?= e(tr('kërkesa në pritje')) ?></strong><small><?= e(tr('Shiko rezervimet në pritje')) ?> →</small></a>
    <a href="/rooms"><span>▦</span><strong><?= e(tr('Gjendja e dhomave')) ?></strong><small><?= e(tr('Menaxho pastrimin dhe mirëmbajtjen')) ?> →</small></a>
    <a href="/availability"><span>⌕</span><strong><?= e(tr('Kontrollo datat')) ?></strong><small><?= e(tr('Gjej dhoma të lira për mysafirët')) ?> →</small></a>
</section>

<section class="stat-grid">
    <article class="stat"><p class="stat__label"><?= e(tr('Dhoma të zëna')) ?></p><p class="stat__value"><?= e($stats['occupied_rooms']) ?><span>/<?= e($stats['total_rooms']) ?></span></p><div class="meter" role="img" aria-label="<?= e($occupancy) ?>%"><span style="width: <?= e($occupancy) ?>%"></span></div><p class="stat__hint"><?= e($occupancy) ?>% <?= e(tr('zënie')) ?><?= $stats['maintenance_rooms'] ? ' · ' . e($stats['maintenance_rooms']) . ' ' . e(tr('në mirëmbajtje')) : '' ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Mbërritje sot')) ?></p><p class="stat__value"><?= e($stats['arrivals_today']) ?></p><p class="stat__hint"><?= e($stats['pending_reservations']) ?> <?= e(tr('rezervime presin konfirmim')) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Largime sot')) ?></p><p class="stat__value"><?= e($stats['departures_today']) ?></p><p class="stat__hint <?= $stats['overdue_departures'] ? 'stat__hint--warn' : '' ?>"><?= $stats['overdue_departures'] ? e($stats['overdue_departures']) . ' ' . e(tr('me vonesë pa check-out')) : e(tr('Asnjë vonesë')) ?></p></article>
    <?php if ($isAdmin): ?><article class="stat"><p class="stat__label"><?= e(tr('Të ardhurat e muajit')) ?></p><p class="stat__value stat__value--money"><?= e(money($stats['month_revenue'])) ?></p><p class="stat__hint"><?= e(tr('Nga pagesat e regjistruara')) ?></p></article><?php endif; ?>
</section>

<?php if ($isAdmin): ?><section class="panel dashboard-occupancy-panel">
    <div class="section-heading"><div><p class="eyebrow"><?= e(tr('ANALITIKA E HOTELIT')) ?></p><h2><?= e(tr('Zënia e dhomave')) ?></h2></div><span class="muted"><?= e($stats['total_rooms']) ?> <?= e(tr('dhoma gjithsej')) ?></span></div>
    <div class="dashboard-occupancy">
        <div class="occupancy-donut" role="img" aria-label="<?= e(tr('Të zëna')) ?> <?= e($stats['occupied_rooms']) ?>, <?= e(tr('Jo të zëna')) ?> <?= e($unoccupiedRooms) ?>" style="--occupancy: <?= e($occupancy) ?>%"><span><?= e($occupancy) ?>%</span></div>
        <ul class="occupancy-legend"><li><span class="occupancy-legend__swatch occupancy-legend__swatch--occupied"></span><span><?= e(tr('Të zëna')) ?></span><strong><?= e($stats['occupied_rooms']) ?></strong></li><li><span class="occupancy-legend__swatch occupancy-legend__swatch--other"></span><span><?= e(tr('Jo të zëna')) ?></span><strong><?= e($unoccupiedRooms) ?></strong></li></ul>
        <p class="muted occupancy-note"><?= e(tr('Grafiku krahason dhomat me mysafirë të regjistruar me totalin e dhomave.')) ?></p>
    </div>
</section><?php endif; ?>

<div class="detail-layout">
    <section class="panel"><h2><?= e(tr('Mbërritjet e sotme')) ?></h2>
        <?php if ($arrivals === []): ?><p class="muted"><?= e(tr('Nuk ka mbërritje sot.')) ?></p>
        <?php else: ?><ul class="stay-list"><?php foreach ($arrivals as $stay):
            $action = $stay['status'] === 'pending' ? 'Konfirmo rezervimin' : (($stay['check_in'] <= $today && $stay['check_out'] > $today && $stay['room_status'] === 'available' && $stay['housekeeping_status'] === 'ready') ? 'Përfundo check-in' : 'Hap rezervimin'); ?>
            <li class="stay-list__row"><a href="/reservations/<?= e($stay['id']) ?>"><strong><?= e($stay['room_number']) ?></strong> <?= e($stay['first_name'] . ' ' . $stay['last_name']) ?></a><?= reservation_badge($stay['status']) ?><a class="button button--light stay-quick-action" href="/reservations/<?= e($stay['id']) ?>"><?= e(tr($action)) ?></a></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    <section class="panel"><h2><?= e(tr('Largimet e sotme')) ?></h2>
        <?php if ($departures === []): ?><p class="muted"><?= e(tr('Nuk ka largime sot.')) ?></p>
        <?php else: ?><ul class="stay-list"><?php foreach ($departures as $stay): ?>
            <li class="stay-list__row"><a href="/reservations/<?= e($stay['id']) ?>"><strong><?= e($stay['room_number']) ?></strong> <?= e($stay['first_name'] . ' ' . $stay['last_name']) ?></a><?php if ($stay['check_out'] < $today): ?><span class="status-badge status-badge--cancelled"><?= e(tr('Vonesë që nga')) ?> <?= e(date_al($stay['check_out'])) ?></span><?php else: ?><?= reservation_badge($stay['status']) ?><?php endif; ?><a class="button button--light stay-quick-action" href="/reservations/<?= e($stay['id']) ?>"><?= e(tr('Përfundo check-out')) ?></a></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>

<?php if ($isAdmin): ?><section class="panel"><h2><?= e(tr('Të ardhurat (6 muajt e fundit)')) ?></h2>
    <?php if ($revenue === []): ?><p class="muted"><?= e(tr('Ende pa pagesa.')) ?></p>
    <?php else: ?><ul class="bar-list"><?php foreach ($revenue as $row): ?><li><span class="bar-list__label"><?= e(date('m.Y', strtotime($row['month'] . '-01'))) ?></span><span class="bar-list__bar"><span style="width: <?= e($maxRevenue > 0 ? round((float) $row['revenue'] / $maxRevenue * 100) : 0) ?>%"></span></span><span class="bar-list__value"><?= e(money($row['revenue'])) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
</section><?php endif; ?>

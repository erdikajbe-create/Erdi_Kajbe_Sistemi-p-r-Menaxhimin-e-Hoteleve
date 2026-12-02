<?php
/** @var array{reservations:int,pending:int,cancelled:int,revenue:string,occupied_nights:int,room_nights:int} $summary */
?><section class="page-heading page-heading--split">
    <div><p class="eyebrow">ANALITIKA E HOTELIT</p><h1>Raportet</h1><p class="muted">Pagesat bazohen në shumat e regjistruara realisht.</p></div>
    <div class="page-heading__actions"><a class="button button--light" href="/admin/reports.csv?<?= e(http_build_query(['from' => $from, 'to' => $to])) ?>">Eksporto Excel (CSV)</a><a class="button" href="/admin/reports.pdf?<?= e(http_build_query(['from' => $from, 'to' => $to])) ?>">Shkarko PDF</a></div>
</section>
<section class="panel report-filter"><form method="get" action="/admin/reports" class="form-grid"><div><label for="report-from">Nga data</label><input id="report-from" name="from" type="date" value="<?= e($from) ?>" required></div><div><label for="report-to">Deri më</label><input id="report-to" name="to" type="date" value="<?= e($to) ?>" required></div><button class="button" type="submit">Përditëso</button></form></section>
<section class="stat-grid report-stats">
    <article class="stat"><p class="stat__label">Rezervime të nisura në periudhë</p><p class="stat__value"><?= e($summary['reservations']) ?></p><p class="stat__hint"><?= e($summary['pending']) ?> në pritje · <?= e($summary['cancelled']) ?> të anuluara</p></article>
    <article class="stat"><p class="stat__label">Pagesa të pranuara</p><p class="stat__value stat__value--money"><?= e(money($summary['revenue'])) ?></p><p class="stat__hint">Përfshin pagesa të pjesshme</p></article>
    <article class="stat"><p class="stat__label">Zënia e dhomave</p><p class="stat__value"><?= e($occupancy) ?><span>%</span></p><div class="meter"><span style="width:<?= e($occupancy) ?>%"></span></div><p class="stat__hint"><?= e($summary['occupied_nights']) ?> nga <?= e($summary['room_nights']) ?> netë të mundshme</p></article>
</section>
<section class="panel report-chart"><h2>Pagesat sipas muajit</h2><?php if ($months === []): ?><p class="muted">Nuk ka pagesa të regjistruara në këtë periudhë.</p><?php else: ?><ul class="bar-list"><?php foreach ($months as $month): ?><li><span class="bar-list__label"><?= e($month['month']) ?></span><span class="bar-list__bar"><span style="width:<?= e($maxRevenue > 0 ? max(2, round((float) $month['amount'] / $maxRevenue * 100)) : 0) ?>%"></span></span><span class="bar-list__value"><?= e(money($month['amount'])) ?></span></li><?php endforeach; ?></ul><?php endif; ?></section>

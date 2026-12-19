<?php
/** @var array<string, mixed> $summary */
$statusLabels = [
    'pending' => 'Në pritje', 'confirmed' => 'E konfirmuar', 'checked_in' => 'Në hotel',
    'checked_out' => 'E përfunduar', 'cancelled' => 'E anuluar', 'no_show' => 'Nuk u paraqit',
];
$paymentLabels = [
    'cash' => 'Para në dorë', 'card' => 'Kartë', 'bank_transfer' => 'Transfer bankar',
    'stripe' => 'Stripe', 'gift_voucher' => 'Kupon dhuratë',
];
$occupancyMeter = max(0, min(100, (float) $occupancy));
$statusChartItems = array_map(static fn (array $row): array => [
    'label' => tr($statusLabels[$row['status']] ?? $row['status']), 'value' => (int) $row['count'], 'formatted' => (string) $row['count'],
], $statuses);
$paymentChartItems = array_map(static fn (array $row): array => [
    'label' => tr($paymentLabels[$row['method']] ?? $row['method']), 'value' => (float) $row['amount'], 'formatted' => money($row['amount']),
], $paymentMethods);
$serviceChartItems = array_map(static fn (array $row): array => [
    'label' => (string) $row['name'], 'value' => (int) $row['quantity'], 'formatted' => (string) $row['quantity'],
], $services);
?>
<section class="page-heading page-heading--split report-heading">
    <div>
        <p class="eyebrow"><?= e(tr('ANALITIKA E HOTELIT')) ?></p>
        <h1><?= e(tr('Raportet')) ?></h1>
        <p class="muted"><?= e(tr('Raportet bazohen në pagesat dhe rezervimet e regjistruara.')) ?></p>
    </div>
    <div class="page-heading__actions report-exports">
        <?php if (\HotelHub\Core\Auth::can('events.financial')): ?>
            <a class="button button--light" href="/admin/reports/events?<?= e(http_build_query(['from' => $from, 'to' => $to])) ?>"><?= e(tr('Raporti financiar i eventeve')) ?></a>
        <?php endif; ?>
        <a class="button button--light" href="/admin/reports.csv?<?= e(http_build_query(['from' => $from, 'to' => $to])) ?>"><?= e(tr('Eksporto Excel (CSV)')) ?></a>
        <a class="button" href="/admin/reports.pdf?<?= e(http_build_query(['from' => $from, 'to' => $to])) ?>"><?= e(tr('Shkarko PDF')) ?></a>
    </div>
</section>

<section class="panel report-filter">
    <div class="section-heading">
        <div><p class="eyebrow"><?= e(tr('PERIUDHA E RAPORTIT')) ?></p><h2><?= e(tr('Zgjidh periudhën')) ?></h2></div>
        <p class="report-generated"><span><?= e(tr('Gjeneruar më')) ?></span><strong><?= e($generatedAt) ?></strong><small><?= e(tr('Valuta')) ?>: EUR</small></p>
    </div>
    <form method="get" action="/admin/reports" class="form-grid report-filter__form">
        <div><label for="report-from"><?= e(tr('Nga data')) ?></label><input id="report-from" name="from" type="date" value="<?= e($from) ?>" required></div>
        <div><label for="report-to"><?= e(tr('Deri më')) ?></label><input id="report-to" name="to" type="date" value="<?= e($to) ?>" required></div>
        <button class="button" type="submit"><?= e(tr('Përditëso')) ?></button>
    </form>
</section>

<section class="stat-grid report-stats" aria-label="<?= e(tr('Përmbledhja')) ?>">
    <article class="stat"><p class="stat__label"><?= e(tr('Rezervime gjithsej')) ?></p><p class="stat__value"><?= e($summary['reservations']) ?></p><p class="stat__hint"><?= e($summary['pending']) ?> <?= e(tr('në pritje')) ?> · <?= e($summary['cancelled']) ?> <?= e(tr('të anuluara')) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Të ardhura të pranuara')) ?></p><p class="stat__value stat__value--money"><?= e(money($summary['revenue'])) ?></p><p class="stat__hint"><?= e(tr('Valuta')) ?>: EUR</p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Pagesa gjithsej')) ?></p><p class="stat__value"><?= e($summary['payment_count']) ?></p><p class="stat__hint"><?= e(tr('Pagesa të regjistruara në periudhë')) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Zënia e dhomave')) ?></p><p class="stat__value"><?= e($occupancy) ?><span>%</span></p><div class="meter"><span style="width:<?= e($occupancyMeter) ?>%"></span></div><p class="stat__hint"><?= e($summary['occupied_nights']) ?> / <?= e($summary['room_nights']) ?> <?= e(tr('netë dhome')) ?></p></article>
</section>

<section class="panel report-table-panel">
    <div class="section-heading"><div><p class="eyebrow"><?= e(tr('ARKËTIMET')) ?></p><h2><?= e(tr('Bilancet e papaguara')) ?></h2><p class="muted"><?= e(tr('Rezervime aktive me bilanc pozitiv; bilanci llogaritet nga fatura ekzistuese.')) ?></p><small class="muted"><?= e(tr('Shfaqen deri në 50 rezervime; përmbledhja përfshin të gjitha bilancet e hapura.')) ?></small></div></div>
    <section class="operations-stats" aria-label="<?= e(tr('Bilancet e hapura')) ?>">
        <article class="stat"><span><?= e(tr('Rezervime me bilanc')) ?></span><strong><?= (int) $receivables['summary']['count'] ?></strong></article>
        <article class="stat"><span><?= e(tr('Shuma e mbetur')) ?></span><strong><?= e(money($receivables['summary']['total'])) ?></strong></article>
        <article class="stat"><span><?= e(tr('Të vonuara pas check-out')) ?></span><strong><?= (int) $receivables['summary']['overdue_count'] ?></strong><small><?= e(money($receivables['summary']['overdue_total'])) ?></small></article>
    </section>
    <div class="report-grid"><article class="stat"><span><?= e(tr('1–7 ditë pas check-out')) ?></span><strong><?= (int) $receivables['summary']['age_1_7_count'] ?></strong><small><?= e(money($receivables['summary']['age_1_7_total'])) ?></small></article><article class="stat"><span><?= e(tr('8–30 ditë pas check-out')) ?></span><strong><?= (int) $receivables['summary']['age_8_30_count'] ?></strong><small><?= e(money($receivables['summary']['age_8_30_total'])) ?></small></article><article class="stat"><span><?= e(tr('Mbi 30 ditë pas check-out')) ?></span><strong><?= (int) $receivables['summary']['age_30_plus_count'] ?></strong><small><?= e(money($receivables['summary']['age_30_plus_total'])) ?></small></article></div>
    <?php if ($receivables['rows'] === []): ?><p class="empty-state"><?= e(tr('Nuk ka bilance të papaguara për rezervimet aktive.')) ?></p><?php else: ?>
        <div class="table-wrap"><table class="responsive-table"><thead><tr><th><?= e(tr('Rezervimi')) ?></th><th><?= e(tr('Mysafiri')) ?></th><th><?= e(tr('Dhoma')) ?></th><th><?= e(tr('Check-out')) ?></th><th><?= e(tr('Bilanci')) ?></th><th></th></tr></thead><tbody>
        <?php foreach ($receivables['rows'] as $item): ?><tr><td><code><?= e($item['code']) ?></code><?php if ((int) $item['is_overdue'] === 1): ?><br><span class="status-badge status-badge--overdue"><?= e(tr('E vonuar')) ?></span><?php endif; ?></td><td><?= e($item['guest_name']) ?></td><td><?= e($item['room_number']) ?></td><td><?= e($item['check_out']) ?></td><td><strong><?= e(money($item['balance'])) ?></strong></td><td><a class="button button--secondary" href="/reservations/<?= (int) $item['reservation_id'] ?>"><?= e(tr('Hap faturën')) ?></a></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>

<section class="panel report-chart">
    <div class="section-heading"><div><p class="eyebrow"><?= e(tr('TË ARDHURAT')) ?></p><h2><?= e(tr('Të ardhurat sipas muajit')) ?></h2></div><span class="report-unit">EUR</span></div>
    <?php if ($months === []): ?>
        <p class="muted"><?= e(tr('Nuk ka pagesa të regjistruara në këtë periudhë.')) ?></p>
    <?php else: ?>
        <ul class="bar-list">
            <?php foreach ($months as $month): ?>
                <li><span class="bar-list__label"><?= e($month['month']) ?></span><span class="bar-list__bar"><span style="width:<?= e($maxRevenue > 0 ? max(2, round((float) $month['amount'] / $maxRevenue * 100)) : 0) ?>%"></span></span><span class="bar-list__value"><?= e(money($month['amount'])) ?></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<div class="report-grid">
    <section class="panel report-table-panel">
        <div class="section-heading"><div><p class="eyebrow"><?= e(tr('REZERVIMET')) ?></p><h2><?= e(tr('Rezervimet sipas statusit')) ?></h2></div></div>
        <?php if ($statuses !== []): $chartItems = $statusChartItems; $chartLabel = tr('Rezervimet sipas statusit'); require __DIR__ . '/../partials/bar-chart.php'; endif; ?>
        <?php if ($statuses === []): ?>
            <p class="muted"><?= e(tr('Nuk ka rezervime në këtë periudhë.')) ?></p>
        <?php else: ?>
            <div class="table-wrap"><table class="responsive-table">
                <thead><tr><th scope="col"><?= e(tr('Statusi')) ?></th><th scope="col"><?= e(tr('Numri')) ?></th></tr></thead>
                <tbody><?php foreach ($statuses as $row): ?><tr><td data-label="<?= e(tr('Statusi')) ?>"><span class="status-badge status-badge--<?= e($row['status']) ?>"><?= e(tr($statusLabels[$row['status']] ?? $row['status'])) ?></span></td><td data-label="<?= e(tr('Numri')) ?>"><?= e($row['count']) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="panel report-table-panel">
        <div class="section-heading"><div><p class="eyebrow"><?= e(tr('ARKËTIMET')) ?></p><h2><?= e(tr('Pagesat sipas mënyrës')) ?></h2></div><span class="report-unit">EUR</span></div>
        <?php if ($paymentMethods !== []): $chartItems = $paymentChartItems; $chartLabel = tr('Pagesat sipas mënyrës'); require __DIR__ . '/../partials/bar-chart.php'; endif; ?>
        <?php if ($paymentMethods === []): ?>
            <p class="muted"><?= e(tr('Nuk ka pagesa të regjistruara në këtë periudhë.')) ?></p>
        <?php else: ?>
            <div class="table-wrap"><table class="responsive-table">
                <thead><tr><th scope="col"><?= e(tr('Mënyra e pagesës')) ?></th><th scope="col"><?= e(tr('Shuma')) ?></th><th scope="col"><?= e(tr('Numri i pagesave')) ?></th></tr></thead>
                <tbody><?php foreach ($paymentMethods as $row): ?><tr><td data-label="<?= e(tr('Mënyra e pagesës')) ?>"><?= e(tr($paymentLabels[$row['method']] ?? $row['method'])) ?></td><td data-label="<?= e(tr('Shuma')) ?>"><?= e(money($row['amount'])) ?></td><td data-label="<?= e(tr('Numri i pagesave')) ?>"><?= e($row['count']) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="panel report-table-panel report-table-panel--wide">
        <div class="section-heading"><div><p class="eyebrow"><?= e(tr('SHËRBIMET')) ?></p><h2><?= e(tr('Shërbimet më të përdorura')) ?></h2><p class="muted"><?= e(tr('Sipas datës kur shërbimi u shtua në faturë.')) ?></p></div><span class="report-unit">EUR</span></div>
        <?php if ($services !== []): $chartItems = $serviceChartItems; $chartLabel = tr('Shërbimet më të përdorura'); require __DIR__ . '/../partials/bar-chart.php'; endif; ?>
        <?php if ($services === []): ?>
            <p class="muted"><?= e(tr('Nuk ka shërbime të regjistruara në këtë periudhë.')) ?></p>
        <?php else: ?>
            <div class="table-wrap"><table class="responsive-table">
                <thead><tr><th scope="col"><?= e(tr('Shërbimi')) ?></th><th scope="col"><?= e(tr('Sasia')) ?></th><th scope="col"><?= e(tr('Të ardhura')) ?></th><th scope="col"><?= e(tr('Rreshta fature')) ?></th></tr></thead>
                <tbody><?php foreach ($services as $row): ?><tr><td data-label="<?= e(tr('Shërbimi')) ?>"><strong><?= e($row['name']) ?></strong></td><td data-label="<?= e(tr('Sasia')) ?>"><?= e($row['quantity']) ?></td><td data-label="<?= e(tr('Të ardhura')) ?>"><?= e(money($row['revenue'])) ?></td><td data-label="<?= e(tr('Rreshta fature')) ?>"><?= e($row['line_items']) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
</div>

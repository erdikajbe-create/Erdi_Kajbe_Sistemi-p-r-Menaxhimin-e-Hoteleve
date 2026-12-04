<?php
/** @var array $booking */
?>
<!doctype html>
<html lang="<?= e(\HotelHub\Core\Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <style>
        body{font:16px/1.5 Arial,sans-serif;color:#222;max-width:850px;margin:2rem auto;padding:0 1rem}header{border-bottom:2px solid #a77b42;margin-bottom:2rem}h1{margin:.2rem 0}.muted{color:#666}.grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}.box{border:1px solid #ddd;padding:1rem;border-radius:8px}dt{font-weight:bold}dd{margin:0 0 .8rem}table{width:100%;border-collapse:collapse}td,th{border-bottom:1px solid #ddd;text-align:left;padding:.55rem}.actions{margin-bottom:1rem}@media print{.actions{display:none}body{margin:0;max-width:none}}
    </style>
</head>
<body>
<div class="actions"><button onclick="window.print()">Print / Save PDF</button></div>
<header><p>HOTELHUB · <?= e(tr('Konfirmimi i eventit')) ?></p><h1><?= e($booking['title']) ?></h1><p><?= e(tr('Kodi i eventit')) ?>: <strong><?= e($booking['code']) ?></strong></p></header>
<div class="grid">
    <section class="box"><h2><?= e(tr('Detajet')) ?></h2><dl>
        <dt><?= e(tr('Salla')) ?></dt><dd><?= e($booking['space_name']) ?></dd>
        <dt><?= e(tr('Fillimi')) ?></dt><dd><?= e(date_al($booking['starts_at'], true)) ?></dd>
        <dt><?= e(tr('Mbarimi')) ?></dt><dd><?= e(date_al($booking['ends_at'], true)) ?></dd>
        <dt><?= e(tr('Pjesëmarrësit')) ?></dt><dd><?= e($booking['attendees']) ?></dd>
        <dt><?= e(tr('Konfigurimi i sallës')) ?></dt><dd><?= e($booking['layout_snapshot'] ?? '—') ?></dd>
        <dt><?= e(tr('Statusi')) ?></dt><dd><?= e(tr($booking['status'])) ?></dd>
    </dl></section>
    <section class="box"><h2><?= e(tr('Organizatori')) ?></h2><dl>
        <dt><?= e(tr('Emri')) ?></dt><dd><?= e($booking['organizer_name']) ?></dd>
        <?php if (!empty($booking['organization'])): ?><dt><?= e(tr('Kompania / organizata')) ?></dt><dd><?= e($booking['organization']) ?></dd><?php endif; ?>
        <?php if (!empty($booking['organizer_email'])): ?><dt>Email</dt><dd><?= e($booking['organizer_email']) ?></dd><?php endif; ?>
        <?php if (!empty($booking['organizer_phone'])): ?><dt><?= e(tr('Telefoni')) ?></dt><dd><?= e($booking['organizer_phone']) ?></dd><?php endif; ?>
    </dl></section>
</div>
<?php if ($canFinancial): ?><section><h2><?= e(tr('Përmbledhja financiare')) ?></h2><table><tr><th><?= e(tr('Nëntotali')) ?></th><td><?= e(money($booking['subtotal'])) ?></td></tr><tr><th><?= e(tr('Taksa')) ?></th><td><?= e(money($booking['tax_amount'])) ?></td></tr><tr><th><?= e(tr('Totali')) ?></th><td><?= e(money($booking['total_amount'])) ?></td></tr><tr><th><?= e(tr('Bilanci i mbetur')) ?></th><td><?= e(money(max(0,(float)$booking['total_amount']-array_sum(array_map(static fn(array $p):float=>(float)$p['amount'],$booking['payments']))))) ?></td></tr></table></section><?php endif; ?>
<p class="muted"><?= e(tr('Dokument i krijuar nga HotelHub')) ?> · <?= e(date_al(date('Y-m-d H:i:s'), true)) ?></p>
</body></html>

<?php
/** @var array $booking */
$paid = '0.00';
foreach ($booking['payments'] as $payment) {
    $paid = bcadd($paid, (string) $payment['amount'], 2);
}
$total = (string) $booking['total_amount'];
$hasPrice = \HotelHub\Core\Money::compare($total, '0') > 0;
$balance = $hasPrice && bccomp($total, $paid, 2) > 0 ? bcsub($total, $paid, 2) : '0.00';
?>
<!doctype html>
<html lang="<?= e(\HotelHub\Core\Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <style>
        :root{color-scheme:light;--ink:#20313c;--muted:#65747b;--gold:#ad8050;--line:#e4e8e8;--paper:#fff;--wash:#f5f6f4}
        *{box-sizing:border-box}body{margin:0;background:#eef1f0;color:var(--ink);font:14px/1.55 "DM Sans",Arial,sans-serif}
        .event-document{overflow-wrap:anywhere;width:min(900px,calc(100% - 2rem));margin:2rem auto;padding:clamp(1.25rem,4vw,3rem);background:var(--paper);border:1px solid #e4e6e3;border-radius:18px;box-shadow:0 20px 60px #1d303d14}
        .toolbar{display:flex;justify-content:flex-end;gap:.65rem;margin-bottom:1.4rem}.toolbar button{padding:.7rem 1rem;border:1px solid var(--gold);border-radius:9px;background:var(--ink);color:white;font:inherit;font-weight:700;cursor:pointer}
        .document-head{display:flex;justify-content:space-between;gap:2rem;padding-bottom:1.5rem;border-bottom:2px solid var(--gold)}
        .brand{display:flex;align-items:center;gap:.8rem}.brand-mark{display:grid;width:3.2rem;height:3.2rem;place-items:center;border:1px solid var(--gold);border-radius:50%;color:var(--gold);font:2rem Georgia,serif}.brand-name{display:grid}.brand-name strong{font:700 1.25rem Georgia,serif}.brand-name small{color:var(--gold);font-size:.62rem;font-weight:800;letter-spacing:.2em}
        .doc-meta{text-align:right}.eyebrow{margin:0 0 .35rem;color:var(--gold);font-size:.7rem;font-weight:800;letter-spacing:.18em}.doc-meta h1{margin:0;font:2rem Georgia,serif}.doc-meta p{margin:.25rem 0;color:var(--muted)}
        .event-title{margin:1.7rem 0 1.1rem}.event-title h2{margin:0;font-size:1.65rem}.event-title p{margin:.35rem 0;color:var(--muted)}
        .info-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}.card{padding:1.1rem 1.2rem;border:1px solid var(--line);border-radius:12px;background:#fff}.card h3{margin:0 0 .85rem;font-size:1rem}.details{display:grid;grid-template-columns:minmax(7rem,.7fr) 1.3fr;gap:.55rem .9rem;margin:0}.details dt{color:var(--muted);font-size:.82rem}.details dd{margin:0;font-weight:650;overflow-wrap:anywhere}
        .finance{margin-top:1.4rem}.finance h3{margin:0 0 .8rem;font-size:1.15rem}.finance-note{margin:0 0 .8rem;color:var(--muted);font-size:.82rem}
        table{width:100%;border-collapse:collapse}th,td{padding:.75rem .8rem;border-bottom:1px solid var(--line);text-align:left}thead th{color:#607079;background:var(--wash);font-size:.72rem;letter-spacing:.07em;text-transform:uppercase}td.amount,th.amount{width:1%;font-variant-numeric:tabular-nums;text-align:right;white-space:nowrap}.totals{width:min(100%,430px);margin:1rem 0 0 auto}.totals th,.totals td{padding:.5rem .7rem}.totals th{font-weight:550}.totals .grand-total th,.totals .grand-total td{border-top:2px solid var(--ink);font-size:1.08rem;font-weight:800}.totals .balance{color:#855c29;background:#fbf4e8;font-weight:800}
        .price-pending{padding:1rem;border:1px solid #e7c994;border-radius:10px;background:#fff8eb;color:#735221}.payment-heading{margin:1.5rem 0 .6rem;font-size:1rem}.footer{display:flex;justify-content:space-between;gap:1rem;margin-top:2rem;padding-top:1rem;border-top:1px solid var(--line);color:var(--muted);font-size:.75rem}.footer p{margin:0}
        @media(max-width:620px){.event-document{width:100%;margin:0;padding:1.1rem;border:0;border-radius:0}.document-head{flex-direction:column;gap:1rem}.doc-meta{text-align:left}.info-grid{grid-template-columns:1fr}.details{grid-template-columns:1fr;gap:.12rem}.details dd{margin-bottom:.5rem}th,td{padding:.55rem .4rem;font-size:.8rem}.toolbar{justify-content:stretch}.toolbar button{width:100%}.footer{flex-direction:column}}
        @media screen and (max-width:620px) {
            .event-payments, .event-payments tbody { display:block; }
            .event-payments thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); }
            .payment-row { display:grid; padding:.5rem 0; border-bottom:1px solid var(--line); }
            .payment-row td { display:grid; grid-template-columns: minmax(0,1fr) minmax(0,2fr); gap:.5rem; padding:.25rem 0; border:0; width:100%; text-align:right; }
            .payment-row td::before { content:attr(data-label); text-align:left; color:var(--muted); }
        }
        @page{size:A4;margin:16mm}@media print{body{background:white}.event-document{width:100%;margin:0;padding:0;border:0;border-radius:0;box-shadow:none}.toolbar{display:none}.document-head,.card,.finance,.totals tr,.payment-row{break-inside:avoid;-webkit-print-color-adjust:exact;print-color-adjust:exact}.info-grid{gap:.7rem}.card{padding:.8rem}.footer{margin-top:1rem}}
    </style>
</head>
<body>
<main class="event-document">
    <div class="toolbar"><button type="button" onclick="window.print()"><?= e(tr('Printo / Ruaj PDF')) ?></button></div>
    <header class="document-head">
        <div class="brand"><span class="brand-mark" aria-hidden="true">E</span><span class="brand-name"><strong>Hotel Erdi</strong><small>LUXURY STAY</small></span></div>
        <div class="doc-meta"><p class="eyebrow">HOTEL ERDI · <?= e(tr('EVENTET')) ?></p><h1><?= e(tr('Konfirmimi i eventit')) ?></h1><p><?= e(tr('Kodi i eventit')) ?>: <strong><?= e($booking['code']) ?></strong></p><p><?= e(tr('Data e lëshimit:')) ?> <?= e(date_al(date('Y-m-d'))) ?></p></div>
    </header>
    <section class="event-title"><h2><?= e($booking['title']) ?></h2><p><?= e($booking['event_type']) ?> · <?= e(tr($booking['status'])) ?></p></section>
    <div class="info-grid">
        <section class="card"><h3><?= e(tr('Detajet e eventit')) ?></h3><dl class="details">
            <dt><?= e(tr('Salla')) ?></dt><dd><?= e($booking['space_name']) ?></dd>
            <dt><?= e(tr('Fillimi')) ?></dt><dd><?= e(date_al($booking['starts_at'], true)) ?></dd>
            <dt><?= e(tr('Mbarimi')) ?></dt><dd><?= e(date_al($booking['ends_at'], true)) ?></dd>
            <dt><?= e(tr('Pjesëmarrësit')) ?></dt><dd><?= e($booking['attendees']) ?></dd>
            <dt><?= e(tr('Konfigurimi i sallës')) ?></dt><dd><?= e($booking['layout_snapshot'] ?: '—') ?></dd>
        </dl></section>
        <section class="card"><h3><?= e(tr('Organizatori')) ?></h3><dl class="details">
            <dt><?= e(tr('Emri')) ?></dt><dd><?= e($booking['organizer_name']) ?></dd>
            <?php if (!empty($booking['organization'])): ?><dt><?= e(tr('Kompania / organizata')) ?></dt><dd><?= e($booking['organization']) ?></dd><?php endif; ?>
            <?php if (!empty($booking['organizer_email'])): ?><dt>Email</dt><dd><?= e($booking['organizer_email']) ?></dd><?php endif; ?>
            <?php if (!empty($booking['organizer_phone'])): ?><dt><?= e(tr('Telefoni')) ?></dt><dd><?= e($booking['organizer_phone']) ?></dd><?php endif; ?>
        </dl></section>
    </div>
    <?php if ($canFinancial): ?>
        <section class="finance">
            <h3><?= e(tr('Përmbledhja financiare')) ?></h3>
            <?php if (!$hasPrice): ?>
                <p class="price-pending"><?= e(tr('Çmimi nuk është përcaktuar ende. Ky dokument është konfirmim eventi, jo faturë fiskale.')) ?></p>
            <?php else: ?>
                <p class="finance-note"><?= e(tr('Përmbledhje e ofertës së pranuar dhe pagesave të regjistruara.')) ?></p>
                <table><thead><tr><th><?= e(tr('Përshkrimi')) ?></th><th class="amount"><?= e(tr('Shuma')) ?></th></tr></thead><tbody>
                    <tr><td><?= e(tr('Shërbimet dhe hapësira sipas ofertës')) ?></td><td class="amount"><?= e(money($booking['subtotal'])) ?></td></tr>
                    <tr><td><?= e(tr('Taksa')) ?> (<?= e($booking['tax_percent']) ?>%)</td><td class="amount"><?= e(money($booking['tax_amount'])) ?></td></tr>
                </tbody></table>
                <table class="totals"><tbody>
                    <tr class="grand-total"><th><?= e(tr('Totali')) ?></th><td class="amount"><?= e(money($total)) ?></td></tr>
                    <tr><th><?= e(tr('Paguar')) ?></th><td class="amount"><?= e(money($paid)) ?></td></tr>
                    <tr class="balance"><th><?= e(tr('Bilanci i mbetur')) ?></th><td class="amount"><?= e(money($balance)) ?></td></tr>
                </tbody></table>
            <?php endif; ?>
            <?php if ($booking['payments'] !== []): ?><h4 class="payment-heading"><?= e(tr('Pagesat e regjistruara')) ?></h4><table class="event-payments"><thead><tr><th><?= e(tr('Data')) ?></th><th><?= e(tr('Metoda')) ?></th><th><?= e(tr('Referenca')) ?></th><th class="amount"><?= e(tr('Shuma')) ?></th></tr></thead><tbody>
                <?php foreach ($booking['payments'] as $payment): ?><tr class="payment-row">
                    <td data-label="<?= e(tr('Data')) ?>"><?= e(date_al($payment['paid_at'], true)) ?></td>
                    <td data-label="<?= e(tr('Metoda')) ?>"><?= e(tr(\HotelHub\Enums\PaymentMethod::tryFrom($payment['method'])?->label() ?? $payment['method'])) ?></td>
                    <td data-label="<?= e(tr('Referenca')) ?>"><?= e($payment['reference'] ?: '—') ?></td>
                    <td class="amount" data-label="<?= e(tr('Shuma')) ?>"><?= e(money($payment['amount'])) ?></td>
                </tr><?php endforeach; ?>
            </tbody></table><?php endif; ?>
            <p class="finance-note"><?= e(tr('Ky dokument është konfirmim dhe përmbledhje e pagesave; nuk zëvendëson faturën fiskale.')) ?></p>
        </section>
    <?php endif; ?>
    <footer class="footer"><p><?= e(tr('Dokument i krijuar nga HotelHub')) ?> · <?= e(date_al(date('Y-m-d H:i:s'), true)) ?></p><p><?= e(tr('Ju faleminderit që zgjodhët Hotel Erdi.')) ?></p></footer>
</main>
</body>
</html>

<?php
/**
 * @var string $title
 * @var list<array<string, mixed>> $entries
 */
?>
<section class="page-heading">
    <p class="eyebrow"><?= e(tr('Administrimi')) ?></p>
    <h1><?= e(tr('Regjistri i auditimit')) ?></h1>
    <p><?= e(tr('200 veprimet më të fundit në rezervime, pagesa, dhoma, mirëmbajtje dhe llogari stafi.')) ?></p>
</section>
<section class="panel">
    <?php if ($entries === []): ?>
        <p class="empty-state"><?= e(tr('Nuk ka ende veprime të regjistruara.')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="responsive-table">
                <thead><tr><th><?= e(tr('Koha')) ?></th><th><?= e(tr('Përdoruesi')) ?></th><th><?= e(tr('Veprimi')) ?></th><th><?= e(tr('Entiteti')) ?></th><th><?= e(tr('Para')) ?></th><th><?= e(tr('Pas')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($entries as $entry): ?>
                    <tr>
                        <td data-label="<?= e(tr('Koha')) ?>"><?= e($entry['occurred_at']) ?></td>
                        <td data-label="<?= e(tr('Përdoruesi')) ?>"><?= e($entry['actor_name'] ?? 'Sistem / përdorues i fshirë') ?></td>
                        <td data-label="<?= e(tr('Veprimi')) ?>"><?= e($entry['action']) ?></td>
                        <td data-label="<?= e(tr('Entiteti')) ?>"><?= e($entry['entity_type']) ?> #<?= e($entry['entity_id']) ?></td>
                        <td data-label="<?= e(tr('Para')) ?>"><code><?= e($entry['before_data'] ?? '—') ?></code></td>
                        <td data-label="<?= e(tr('Pas')) ?>"><code><?= e($entry['after_data'] ?? '—') ?></code></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

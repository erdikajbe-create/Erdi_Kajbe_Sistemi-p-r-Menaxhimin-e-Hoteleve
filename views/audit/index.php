<?php
/**
 * @var string $title
 * @var list<array<string, mixed>> $entries
 */
?>
<section class="page-heading">
    <p class="eyebrow">Administrimi</p>
    <h1>Regjistri i auditimit</h1>
    <p>200 veprimet më të fundit në rezervime, pagesa, dhoma, mirëmbajtje dhe llogari stafi.</p>
</section>
<section class="panel">
    <?php if ($entries === []): ?>
        <p class="empty-state">Nuk ka ende veprime të regjistruara.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="responsive-table">
                <thead><tr><th>Koha</th><th>Përdoruesi</th><th>Veprimi</th><th>Entiteti</th><th>Para</th><th>Pas</th></tr></thead>
                <tbody>
                <?php foreach ($entries as $entry): ?>
                    <tr>
                        <td data-label="Koha"><?= e($entry['occurred_at']) ?></td>
                        <td data-label="Përdoruesi"><?= e($entry['actor_name'] ?? 'Sistem / përdorues i fshirë') ?></td>
                        <td data-label="Veprimi"><?= e($entry['action']) ?></td>
                        <td data-label="Entiteti"><?= e($entry['entity_type']) ?> #<?= e($entry['entity_id']) ?></td>
                        <td data-label="Para"><code><?= e($entry['before_data'] ?? '—') ?></code></td>
                        <td data-label="Pas"><code><?= e($entry['after_data'] ?? '—') ?></code></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

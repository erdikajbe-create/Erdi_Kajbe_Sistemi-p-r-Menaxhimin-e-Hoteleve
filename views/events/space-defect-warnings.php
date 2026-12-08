<?php
$urgentEventDefects = $urgentEventDefects ?? [];
if ($urgentEventDefects !== []):
?>
<section class="flash flash--warning event-space-defect-warning" aria-live="polite">
    <strong><?= e(tr('Defekte urgjente të hapura në salla')) ?></strong>
    <ul><?php foreach ($spaces as $space): $count = (int) ($urgentEventDefects[(int) $space['id']] ?? 0); if ($count < 1) continue; ?><li><a href="#spaces"><?= e($space['name']) ?></a> · <?= e($count) ?> <?= e(tr('defekte urgjente')) ?></li><?php endforeach; ?></ul>
    <p><?= e(tr('Ky njoftim është informues dhe nuk bllokon rezervimet.')) ?></p>
</section>
<?php endif; ?>

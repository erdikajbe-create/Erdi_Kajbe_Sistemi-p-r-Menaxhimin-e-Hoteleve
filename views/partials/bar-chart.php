<?php
/** @var list<array{label:string,value:int|float,formatted:string}> $chartItems */
$chartMaximum = max(array_map(static fn (array $item): float => (float) $item['value'], $chartItems) ?: [0]);
?>
<ul class="bar-list data-chart" role="group" aria-label="<?= e($chartLabel) ?>">
    <?php foreach ($chartItems as $item): $chartWidth = $chartMaximum > 0 ? max(0, min(100, round((float) $item['value'] / $chartMaximum * 100, 1))) : 0; ?>
        <li>
            <span class="bar-list__label"><?= e($item['label']) ?></span>
            <span class="bar-list__bar" aria-hidden="true"><span style="width: <?= e($chartWidth) ?>%"></span></span>
            <span class="bar-list__value"><?= e($item['formatted']) ?></span>
        </li>
    <?php endforeach; ?>
</ul>

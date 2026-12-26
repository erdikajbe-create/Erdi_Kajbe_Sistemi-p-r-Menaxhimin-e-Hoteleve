<?php if ($page > 1 || $hasNext): ?>
<nav class="page-heading__actions" aria-label="<?= e(tr('Faqet')) ?>">
    <?php if ($page > 1): ?><a class="button button--light" href="?<?= e(http_build_query(['page' => $page - 1] + ($filters ?? []))) ?>">← <?= e(tr('Më parë')) ?></a><?php endif; ?>
    <span><?= e(tr('Faqja')) ?> <?= e($page) ?></span>
    <?php if ($hasNext): ?><a class="button button--light" href="?<?= e(http_build_query(['page' => $page + 1] + ($filters ?? []))) ?>"><?= e(tr('Vazhdo')) ?> →</a><?php endif; ?>
</nav>
<?php endif; ?>

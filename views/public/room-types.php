<?php
/** @var list<array<string, mixed>> $roomTypes */
?>
<section class="public-room-heading" data-fx="fade-up">
    <p class="eyebrow"><?= e(tr('QËNDRIMI JUAJ NË HOTEL ERDI')) ?></p>
    <h1><?= e(tr('Zgjidhni dhomën që ju përshtatet')) ?></h1>
    <p><?= e(tr('Shikoni llojet e dhomave, pajisjet dhe çmimet. Disponueshmërinë e konfirmoni sipas datave të qëndrimit.')) ?></p>
</section>

<?php if ($roomTypes === []): ?>
    <section class="panel empty-state"><h2><?= e(tr('Dhomat do të publikohen së shpejti.')) ?></h2><a class="button" href="/availability"><?= e(tr('Kontrollo disponueshmërinë')) ?></a></section>
<?php else: ?>
    <section class="public-room-grid" data-fx-grid aria-label="<?= e(tr('Llojet e dhomave')) ?>">
        <?php foreach ($roomTypes as $type): ?>
            <?php
            $displayName = \HotelHub\Core\Locale::current() === 'en' && trim((string) ($type['name_en'] ?? '')) !== ''
                ? trim((string) $type['name_en'])
                : $type['name'];
            $typeDescription = \HotelHub\Core\Locale::current() === 'en'
                ? trim((string) ($type['description_en'] ?? ''))
                : trim((string) ($type['description'] ?? ''));
            $capacityLabel = (int) $type['capacity'] === 1 ? tr('person') : tr('people');
            $amenityCount = count($type['amenities']);
            $amenityLabel = $amenityCount === 1 ? tr('pajisja') : tr('pajisje');
            if ($typeDescription === '') {
                $typeDescription = trim((string) ($type['description'] ?? ''));
            }
            ?>
            <article class="public-room-card" data-fx="fade-up">
                <a class="public-room-card__image-link" href="/room-types/<?= e($type['id']) ?>" aria-label="<?= e(tr('Shiko detajet')) ?>: <?= e($displayName) ?>">
                    <img src="<?= e(room_type_image_url($type['image_path'] ?? null, $type['name'] ?? null)) ?>" alt="<?= e($displayName) ?>" width="900" height="600" sizes="(max-width: 700px) 100vw, (max-width: 1100px) 50vw, 33vw" loading="lazy" decoding="async">
                </a>
                <div class="public-room-card__body">
                    <div class="public-room-card__heading"><h2><a href="/room-types/<?= e($type['id']) ?>"><?= e($displayName) ?></a></h2><strong><?= e(money($type['base_price'])) ?><small> / <?= e(tr('natë')) ?></small></strong></div>
                    <p><?= e($typeDescription !== '' ? $typeDescription : tr('Një hapësirë e rehatshme për qëndrimin tuaj.')) ?></p>
                    <p class="public-room-card__meta"><span><?= e(tr('Deri në')) ?> <?= e($type['capacity']) ?> <?= e($capacityLabel) ?></span><span><?= $amenityCount ?> <?= e($amenityLabel) ?></span></p>
                    <a class="button" href="/room-types/<?= e($type['id']) ?>"><?= e(tr('Shiko dhomën')) ?></a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

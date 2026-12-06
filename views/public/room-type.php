<?php
/** @var array<string, mixed> $roomType @var string $displayName @var string $description */
$roomTypeGallery = room_type_gallery_urls((string) $roomType['name']);
?>
<article class="public-room-detail">
    <?php $capacityLabel = (int) $roomType['capacity'] === 1 ? tr('person') : tr('people'); ?>
    <nav class="public-room-breadcrumb" data-fx="fade-up" aria-label="<?= e(tr('Navigimi')) ?>"><a href="/room-types"><?= e(tr('Të gjitha dhomat')) ?></a><span aria-hidden="true">/</span><span><?= e($displayName) ?></span></nav>
    <div class="public-room-detail__hero" data-fx="fade-up">
        <img src="<?= e(room_type_image_url($roomType['image_path'] ?? null, $roomType['name'] ?? null)) ?>" alt="<?= e($displayName) ?>" width="1400" height="900" sizes="(max-width: 900px) 100vw, 72rem" loading="eager" fetchpriority="high" decoding="async">
        <div class="public-room-detail__overlay"><p class="eyebrow"><?= e(tr('HOTEL ERDI')) ?></p><h1><?= e($displayName) ?></h1><p><?= e(tr('Nga')) ?> <strong><?= e(money($roomType['base_price'])) ?></strong> / <?= e(tr('natë')) ?></p></div>
    </div>
    <?php if (count($roomTypeGallery) > 1): ?>
        <section class="public-room-gallery" data-fx-grid aria-label="<?= e(tr('Galeria e dhomës')) ?>">
            <?php foreach (array_slice($roomTypeGallery, 1) as $index => $imageUrl): ?>
                <img src="<?= e($imageUrl) ?>" alt="<?= e($displayName) ?> — <?= e(tr('pamja')) ?> <?= $index + 2 ?>" width="900" height="600" loading="lazy" decoding="async">
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <div class="public-room-detail__content">
        <section class="public-room-detail__description"><p class="eyebrow"><?= e(tr('Hapësira juaj')) ?></p><h2><?= e(tr('Rehati për çdo qëndrim')) ?></h2><p><?= nl2br(e($description !== '' ? $description : tr('Një hapësirë e rehatshme dhe e përgatitur me kujdes për qëndrimin tuaj.'))) ?></p></section>
        <aside class="public-room-facts panel" data-fx="fade-up">
            <h2><?= e(tr('Detajet e dhomës')) ?></h2>
            <p><strong><?= e(tr('Kapaciteti')) ?></strong><span><?= e(tr('Deri në')) ?> <?= e($roomType['capacity']) ?> <?= e($capacityLabel) ?></span></p>
            <p><strong><?= e(tr('Çmimi për natë')) ?></strong><span><?= e(money($roomType['base_price'])) ?></span></p>
            <p class="muted"><?= e(tr('Çmimi përfundimtar mund të ndryshojë sipas datave, sezonit dhe rregullave aktive.')) ?></p>
            <a class="button button--gold" href="/availability?room_type_id=<?= e($roomType['id']) ?>"><?= e(tr('Kontrollo disponueshmërinë')) ?></a>
        </aside>
    </div>
    <section class="public-room-amenities" data-fx="fade-up"><p class="eyebrow"><?= e(tr('Përfshihet në dhomë')) ?></p><h2><?= e(tr('Pajisjet')) ?></h2>
        <?php if ($roomType['amenities'] === []): ?><p class="muted"><?= e(tr('Pajisjet do të përditësohen së shpejti.')) ?></p>
        <?php else: ?><ul><?php foreach ($roomType['amenities'] as $amenity): ?>
            <?php $amenityName = \HotelHub\Core\Locale::current() === 'en' && trim((string) ($amenity['name_en'] ?? '')) !== '' ? trim((string) $amenity['name_en']) : $amenity['name']; ?>
            <li><span aria-hidden="true">✓</span><?= e($amenityName) ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
</article>

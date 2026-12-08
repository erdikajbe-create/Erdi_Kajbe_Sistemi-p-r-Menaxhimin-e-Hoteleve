<?php
$hotelLocation = $hotelLocation ?? [];
$hotelName = (string) ($hotelLocation['name'] ?? 'Hotel Erdi');
$hotelAddress = (string) ($hotelLocation['address'] ?? 'Hotel Erdi, Komuna e Dragashit, Kosovë');
$hotelLatitude = (float) ($hotelLocation['lat'] ?? 42.0625);
$hotelLongitude = (float) ($hotelLocation['lng'] ?? 20.653333);
$hotelPhone = trim((string) ($hotelLocation['phone'] ?? ''));
$hotelPhoneHref = preg_replace('/[^0-9+]/', '', $hotelPhone) ?: '';
$hotelDirections = 'https://www.google.com/maps/dir/?' . http_build_query(['api' => 1, 'destination' => $hotelLatitude . ',' . $hotelLongitude]);
$mapCompact = $mapCompact ?? false;
?>
<section class="hotel-location<?= $mapCompact ? ' hotel-location--compact' : '' ?>" aria-label="<?= e(tr('Lokacioni')) ?>">
    <?php if (!$mapCompact): ?><div class="hotel-location__heading"><p class="eyebrow"><?= e(tr('NA GJENI NË PRISHTINË')) ?></p><h2><?= e(tr('Lokacioni')) ?></h2><p><?= e($hotelAddress) ?></p></div><?php endif; ?>
    <div class="hotel-location-map" data-hotel-map data-lat="<?= e($hotelLatitude) ?>" data-lng="<?= e($hotelLongitude) ?>" data-name="<?= e($hotelName) ?>" data-address="<?= e($hotelAddress) ?>" data-phone="<?= e($hotelPhone) ?>" data-directions="<?= e($hotelDirections) ?>" data-directions-label="<?= e(tr('Udhëzime')) ?>" data-call-label="<?= e(tr('Telefono')) ?>">
        <div class="hotel-location-map__canvas" data-hotel-map-canvas aria-label="<?= e(tr('Harta e lokacionit të hotelit')) ?>"></div>
        <div class="hotel-location-map__fallback" data-hotel-map-fallback>
            <span class="hotel-location-map__fallback-mark" aria-hidden="true">E</span>
            <div><strong><?= e($hotelName) ?></strong><p><?= e($hotelAddress) ?></p></div>
            <a href="<?= e($hotelDirections) ?>" target="_blank" rel="noopener noreferrer"><?= e(tr('Udhëzime')) ?> ↗</a>
            <?php if ($hotelPhoneHref !== ''): ?><a href="tel:<?= e($hotelPhoneHref) ?>"><?= e(tr('Telefono')) ?></a><?php endif; ?>
        </div>
    </div>
</section>

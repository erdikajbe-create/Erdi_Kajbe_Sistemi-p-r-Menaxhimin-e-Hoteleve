<?php
/**
 * @var string $title
 * @var string $today
 * @var array<int, int> $todayCounts
 * @var array<string, mixed>|null $selectedRoomType
 * @var int|null $selectedRoomTypeId
 * @var array{check_in: string, check_out: string, guests: string} $search
 */
?><section class="page-heading" data-fx="fade-up">
    <p class="eyebrow"><?= e(tr('Disponueshmëria')) ?></p>
    <h1><?= e(tr('Kërko dhoma të lira')) ?></h1>
    <p><?= e(tr('Zgjidh datat e qëndrimit dhe numrin e mysafirëve.')) ?></p>
    <?php if ($selectedRoomType !== null): ?>
        <?php $selectedName = \HotelHub\Core\Locale::current() === 'en' && trim((string) ($selectedRoomType['name_en'] ?? '')) !== '' ? $selectedRoomType['name_en'] : $selectedRoomType['name']; ?>
        <p class="availability-room-type"><?= e(tr('Lloji i dhomës')) ?>: <strong><?= e($selectedName) ?></strong></p>
    <?php endif; ?>
</section>

<section class="availability-room-types" id="room-types" aria-labelledby="availability-room-types-title">
    <div class="section-heading"><div><p class="eyebrow"><?= e(tr('QËNDRIMI NË HOTEL')) ?></p><h2 id="availability-room-types-title"><?= e(tr('Zgjidh llojin e dhomës')) ?></h2></div>
        <?php if ($selectedRoomType !== null): ?><p class="muted"><?= e(tr('Lloji i zgjedhur')) ?>: <strong><?= e($selectedName) ?></strong></p><?php endif; ?>
    </div>
    <?php if ($selectedRoomType !== null): ?><p class="muted"><a href="/availability#room-types"><?= e(tr('Ndrysho llojin')) ?></a></p><?php endif; ?>
    <div class="public-room-grid">
        <?php foreach ($roomTypes as $type): ?>
            <?php
            $typeName = \HotelHub\Core\Locale::current() === 'en' && trim((string) ($type['name_en'] ?? '')) !== '' ? $type['name_en'] : $type['name'];
            $typeUrl = '/availability?' . http_build_query(array_filter(['room_type_id' => (int) $type['id'], 'check_in' => $search['check_in'], 'check_out' => $search['check_out'], 'guests' => $search['guests']], static fn (mixed $value): bool => $value !== '' && $value !== null));
            ?>
            <article class="public-room-card <?= $selectedRoomTypeId === (int) $type['id'] ? 'is-selected' : '' ?>">
                <a class="public-room-card__image-link" href="<?= e($typeUrl) ?>"><img src="<?= e(room_type_image_url($type['image_path'] ?? null, $typeName)) ?>" alt="<?= e($typeName) ?>" loading="lazy" width="900" height="600"></a>
                <div class="public-room-card__body">
                    <div class="public-room-card__heading"><h3><?= e($typeName) ?></h3><?php if ($selectedRoomTypeId === (int) $type['id']): ?><strong><?= e(tr('I zgjedhur')) ?></strong><?php endif; ?></div>
                    <p><?= e(tr('Deri në')) ?> <?= e($type['capacity']) ?> <?= e((int) $type['capacity'] === 1 ? tr('mysafir') : tr('mysafirë')) ?></p>
                    <p class="public-room-card__meta"><span><?= e(tr('Nga')) ?> <?= e(money($type['base_price'])) ?> / <?= e(tr('natë')) ?></span><span><?= e($todayCounts[(int) $type['id']] ?? 0) ?> <?= e(tr('dhoma të lira sot')) ?></span></p>
                    <a class="button button--light" href="<?= e($typeUrl) ?>"><?= e(tr('Zgjidh këtë lloj')) ?></a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="panel" data-fx="fade-up" data-selected-room-type="<?= e($selectedRoomTypeId ?? '') ?>">
    <form class="form-grid" data-availability-form novalidate>
        <?php if ($selectedRoomTypeId !== null): ?><input type="hidden" name="room_type_id" value="<?= e($selectedRoomTypeId) ?>"><?php endif; ?>
        <div>
            <label for="check-in"><?= e(tr('Data e mbërritjes')) ?></label>
            <input id="check-in" name="check_in" type="date" min="<?= e($today) ?>" value="<?= e($search['check_in']) ?>" required>
            <small class="field-error" data-field-error="check_in"></small>
        </div>
        <div>
            <label for="check-out"><?= e(tr('Data e largimit')) ?></label>
            <input id="check-out" name="check_out" type="date" min="<?= e($today) ?>" value="<?= e($search['check_out']) ?>" required>
            <small class="field-error" data-field-error="check_out"></small>
        </div>
        <div>
            <label for="guests"><?= e(tr('Mysafirë')) ?></label>
            <select id="guests" name="guests" required><?php for ($count = 1; $count <= 6; $count++): ?><option value="<?= $count ?>" <?= (int) $search['guests'] === $count ? 'selected' : '' ?>><?= $count ?> <?= $count === 1 ? e(tr('mysafir')) : e(tr('mysafirë')) ?></option><?php endfor; ?></select>
            <small class="field-error" data-field-error="guests"></small>
        </div>
        <div class="availability-actions">
            <button class="button" type="submit" data-search-button><?= e(tr('Kërko')) ?></button>
        </div>
    </form>
</section>

<section class="availability-results" aria-live="polite" aria-atomic="true" data-results></section>
<button class="button button--light availability-retry" type="button" data-retry hidden><?= e(tr('Provo përsëri')) ?></button>

<section class="panel" data-waitlist-panel hidden>
    <h2><?= e(tr('Asnjë dhomë e lirë?')) ?></h2><p class="muted"><?= e(tr('Regjistrohuni në listën e pritjes. Nëse lirohet një dhomë për datat tuaja, do t’ju njoftojmë me email.')) ?></p>
    <?php if (\HotelHub\Core\Auth::user() === null): ?>
        <p><a class="button" href="/login"><?= e(tr('Kyçuni për t’u regjistruar në listën e pritjes')) ?></a></p>
    <?php else: ?>
        <form method="post" action="/waitlist" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="check_in" data-waitlist-checkin>
            <input type="hidden" name="check_out" data-waitlist-checkout>
            <input type="hidden" name="guests" data-waitlist-guests>
            <div><label for="waitlist-type"><?= e(tr('Lloji i preferuar')) ?></label><select id="waitlist-type" name="room_type_id"><option value=""><?= e(tr('Çfarëdo lloji')) ?></option><?php foreach ($roomTypes as $type): ?><?php $typeName = \HotelHub\Core\Locale::current() === 'en' && trim((string) ($type['name_en'] ?? '')) !== '' ? $type['name_en'] : $type['name']; ?><option value="<?= e($type['id']) ?>" <?= $selectedRoomTypeId === (int) $type['id'] ? 'selected' : '' ?>><?= e($typeName) ?></option><?php endforeach; ?></select></div>
            <button class="button" type="submit"><?= e(tr('Regjistrohu në listë')) ?></button>
        </form>
    <?php endif; ?>
</section>

<script src="/js/availability.js" defer></script>

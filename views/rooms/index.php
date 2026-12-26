<?php
/**
 * @var string $title
 * @var array<int, array<string, mixed>> $rooms
 * @var array<int, array<string, mixed>> $types
 * @var array<string, string> $errors
 * @var array<string, string|list<string>> $old
 * @var bool $isAdmin
 */
?><section class="page-heading">
    <p class="eyebrow"><?= e(tr('Menaxhimi')) ?></p>
    <div class="page-heading--split"><div><h1><?= e(tr('Dhomat')) ?></h1><p><?= e(tr('Gjendja operative e çdo dhome në hotel.')) ?></p></div><span class="inventory-count"><?= count($rooms) ?> <?= e(tr('dhoma gjithsej')) ?></span></div>
</section>

<section class="panel collection-toolbar" data-live-search data-items=".room-card">
    <div class="search-field"><span aria-hidden="true">⌕</span><label class="sr-only" for="room-search"><?= e(tr('Kërko dhoma')) ?></label><input id="room-search" type="search" data-search-input placeholder="Kërko sipas numrit, llojit ose katit…" autocomplete="off"></div>
    <label class="sr-only" for="room-status-filter"><?= e(tr('Filtro sipas statusit')) ?></label>
    <select id="room-status-filter" data-search-filter aria-label="Filtro dhomat sipas statusit">
        <option value=""><?= e(tr('Të gjitha gjendjet')) ?></option><option value="available"><?= e(tr('Të lira')) ?></option><option value="occupied"><?= e(tr('Të zëna')) ?></option><option value="cleaning"><?= e(tr('Në pastrim')) ?></option><option value="maintenance"><?= e(tr('Në mirëmbajtje')) ?></option>
    </select>
    <span class="search-count" data-search-count aria-live="polite"><?= count($rooms) ?> <?= e(tr('dhoma')) ?></span>
</section>

<?php if ($isAdmin): ?>
    <section class="panel">
        <h2><?= e(tr('Shto dhomë')) ?></h2>
        <form method="post" action="/rooms" class="form-grid">
            <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
            <div>
                <label for="room-number"><?= e(tr('Numri')) ?></label>
                <input id="room-number" name="number" maxlength="10" required value="<?= e($old['number'] ?? '') ?>">
                <?php if (isset($errors['number'])): ?><small class="field-error"><?= e($errors['number']) ?></small><?php endif; ?>
            </div>
            <div>
                <label for="room-type"><?= e(tr('Lloji')) ?></label>
                <select id="room-type" name="room_type_id" required>
                    <option value=""><?= e(tr('Zgjidh llojin')) ?></option>
                    <?php foreach ($types as $type): ?>
                        <option value="<?= e($type['id']) ?>" <?= (string) ($old['room_type_id'] ?? '') === (string) $type['id'] ? 'selected' : '' ?>>
                            <?= e($type['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['room_type_id'])): ?><small class="field-error"><?= e($errors['room_type_id']) ?></small><?php endif; ?>
            </div>
            <div>
                <label for="room-floor"><?= e(tr('Kati')) ?></label>
                <input id="room-floor" name="floor" type="number" min="-128" max="127" required value="<?= e($old['floor'] ?? '1') ?>">
                <?php if (isset($errors['floor'])): ?><small class="field-error"><?= e($errors['floor']) ?></small><?php endif; ?>
            </div>
            <button class="button" type="submit"><?= e(tr('Shto dhomë')) ?></button>
        </form>
    </section>
<?php endif; ?>

<section class="room-grid" data-search-results>
    <?php foreach ($rooms as $room): ?>
        <article class="room-card" data-search-item data-status="<?= e($room['status']) ?>" data-search-text="<?= e($room['number'] . ' ' . $room['room_type_name'] . ' ' . $room['floor'] . ' ' . $room['capacity']) ?>">
            <div class="room-card__heading">
                <div><p class="eyebrow"><?= e(tr('Dhoma')) ?></p><h2><?= e($room['number']) ?></h2></div>
                <span class="status-badge status-badge--<?= e($room['status']) ?>"><?= e(match ($room['status']) {
                    'available' => 'E lirë',
                    'occupied' => 'E zënë',
                    'cleaning' => 'Pastrim',
                    'maintenance' => 'Mirëmbajtje',
                    default => $room['status'],
                }) ?></span>
            </div>
            <p><?= e($room['room_type_name']) ?> · Kati <?= e($room['floor']) ?> · <?= e($room['capacity']) ?> <?= e(tr('persona')) ?></p>
            <?php if ($room['status'] === 'occupied'): ?>
                <p class="muted"><?= e(tr('Statusi ndryshon automatikisht me check-out.')) ?></p>
            <?php else: ?>
                <form method="post" action="/rooms/<?= e($room['id']) ?>/status" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
                    <label for="status-<?= e($room['id']) ?>"><?= e(tr('Statusi')) ?></label>
                    <select id="status-<?= e($room['id']) ?>" name="status">
                        <?php foreach (['available' => 'E lirë', 'cleaning' => 'Pastrim', 'maintenance' => 'Mirëmbajtje'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $room['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="button" type="submit"><?= e(tr('Ndrysho')) ?></button>
                </form>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <details class="edit-details">
                    <summary><?= e(tr('Ndrysho të dhënat')) ?></summary>
                    <form method="post" action="/rooms/<?= e($room['id']) ?>" class="form-grid">
                        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
                        <div>
                            <label for="number-<?= e($room['id']) ?>"><?= e(tr('Numri')) ?></label>
                            <input id="number-<?= e($room['id']) ?>" name="number" maxlength="10" required value="<?= e($room['number']) ?>">
                        </div>
                        <div>
                            <label for="type-<?= e($room['id']) ?>"><?= e(tr('Lloji')) ?></label>
                            <select id="type-<?= e($room['id']) ?>" name="room_type_id" required>
                                <?php foreach ($types as $type): ?>
                                    <option value="<?= e($type['id']) ?>" <?= (int) $room['room_type_id'] === (int) $type['id'] ? 'selected' : '' ?>>
                                        <?= e($type['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="floor-<?= e($room['id']) ?>"><?= e(tr('Kati')) ?></label>
                            <input id="floor-<?= e($room['id']) ?>" name="floor" type="number" min="-128" max="127" required value="<?= e($room['floor']) ?>">
                        </div>
                        <button class="button" type="submit"><?= e(tr('Ruaj')) ?></button>
                    </form>
                    <form method="post" action="/rooms/<?= e($room['id']) ?>/delete" class="inline-form">
                        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
                        <button class="button button--danger" type="submit" data-confirm="Ta fshijmë dhomën <?= e($room['number']) ?>? Kjo nuk mund të zhbëhet."><?= e(tr('Fshi dhomën')) ?></button>
                    </form>
                </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if ($rooms === []): ?><p class="empty-state panel"><?= e(tr('Nuk ka dhoma të regjistruara.')) ?></p><?php endif; ?>
    <?php if ($rooms !== []): ?><p class="empty-state panel" data-search-empty hidden><?= e(tr('Nuk u gjet asnjë dhomë me këto filtra.')) ?></p><?php endif; ?>
</section>

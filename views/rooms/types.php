<?php
/**
 * @var string $title
 * @var array<int, array<string, mixed>> $types
 * @var array<int, array<string, mixed>> $amenities
 * @var array<string, string> $errors
 * @var array<string, string|list<string>> $old
 * @var int|null $formType
 */
?><section class="page-heading">
    <p class="eyebrow"><?= e(tr('Administrimi')) ?></p>
    <h1><?= e(tr('Llojet e dhomave dhe pajisjet')) ?></h1>
</section>

<section class="panel">
    <h2><?= e(tr('Shto lloj dhome')) ?></h2>
    <form method="post" action="/admin/room-types" class="form-grid" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
        <div>
            <label for="name"><?= e(tr('Emri')) ?></label>
            <input id="name" name="name" maxlength="80" required value="<?= e($old['name'] ?? '') ?>">
            <?php if (isset($errors['name'])): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?>
        </div>
        <div>
            <label for="name-en">Name in English</label>
            <input id="name-en" name="name_en" maxlength="80" value="<?= e($old['name_en'] ?? '') ?>">
            <?php if (isset($errors['name_en'])): ?><small class="field-error"><?= e($errors['name_en']) ?></small><?php endif; ?>
        </div>
        <div>
            <label for="base_price"><?= e(tr('Çmimi për natë (€)')) ?></label>
            <input id="base_price" name="base_price" inputmode="decimal" required
                value="<?= e($old['base_price'] ?? '') ?>">
            <?php if (isset($errors['base_price'])): ?><small class="field-error"><?= e($errors['base_price']) ?></small><?php endif; ?>
        </div>
        <div>
            <label for="capacity"><?= e(tr('Kapaciteti')) ?></label>
            <input id="capacity" name="capacity" type="number" min="1" max="6" required
                value="<?= e($old['capacity'] ?? '1') ?>">
            <?php if (isset($errors['capacity'])): ?><small class="field-error"><?= e($errors['capacity']) ?></small><?php endif; ?>
        </div>
        <div class="form-grid__wide">
            <label for="description"><?= e(tr('Përshkrimi')) ?></label>
            <textarea id="description" name="description" rows="3"><?= e($old['description'] ?? '') ?></textarea>
            <?php if (isset($errors['description'])): ?><small class="field-error"><?= e($errors['description']) ?></small><?php endif; ?>
        </div>
        <div class="form-grid__wide">
            <label for="description-en">Description in English</label>
            <textarea id="description-en" name="description_en" rows="3"><?= e($old['description_en'] ?? '') ?></textarea>
            <?php if (isset($errors['description_en'])): ?><small class="field-error"><?= e($errors['description_en']) ?></small><?php endif; ?>
        </div>
        <div class="form-grid__wide">
            <label for="room-type-image"><?= e(tr('Fotografia (JPG, PNG ose WebP; deri 5 MB)')) ?></label>
            <input id="room-type-image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
            <?php if (isset($errors['image'])): ?><small class="field-error"><?= e($errors['image']) ?></small><?php endif; ?>
        </div>
        <fieldset class="form-grid__wide checkbox-group">
            <legend><?= e(tr('Pajisjet')) ?></legend>
            <?php foreach ($amenities as $amenity): ?>
                <label class="checkbox-label">
                    <input type="checkbox" name="amenities[]" value="<?= e($amenity['id']) ?>">
                    <?= e($amenity['name']) ?>
                </label>
            <?php endforeach; ?>
            <?php if (isset($errors['amenities'])): ?><small class="field-error"><?= e($errors['amenities']) ?></small><?php endif; ?>
        </fieldset>
        <button class="button" type="submit"><?= e(tr('Shto llojin')) ?></button>
    </form>
</section>

<section class="panel">
    <div class="section-heading"><div><p class="eyebrow">Inventari</p><h2>Llojet ekzistuese</h2></div><span class="inventory-count"><?= count($types) ?> <?= e(tr('gjithsej')) ?></span></div>
    <?php if ($types === []): ?><p><?= e(tr('Nuk ka ende lloje dhomash.')) ?></p><?php endif; ?>
    <?php if ($types !== []): ?>
    <div class="collection-toolbar collection-toolbar--embedded" data-live-search data-items=".room-type-item" data-count-singular="lloj dhome" data-count-plural="lloje dhomash">
        <div class="search-field"><span aria-hidden="true">⌕</span><label class="sr-only" for="room-type-search"><?= e(tr('Kërko lloje dhomash')) ?></label><input id="room-type-search" type="search" data-search-input placeholder="Kërko emrin, përshkrimin ose pajisjet…" autocomplete="off"></div>
        <span class="search-count" data-search-count aria-live="polite"><?= count($types) ?> lloje dhomash</span>
    </div>
    <?php endif; ?>
    <div class="management-list" data-search-results>
        <?php foreach ($types as $type): ?>
            <article class="management-item room-type-item" data-search-item data-search-text="<?= e($type['name'] . ' ' . $type['name_en'] . ' ' . $type['description'] . ' ' . $type['description_en'] . ' ' . $type['capacity'] . ' ' . $type['base_price'] . ' ' . implode(' ', array_column($type['amenities'], 'name')) . ' ' . implode(' ', array_column($type['amenities'], 'name_en'))) ?>">
                <form method="post" action="/admin/room-types/<?= e($type['id']) ?>" class="form-grid" enctype="multipart/form-data">
                    <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
                    <input type="hidden" name="id" value="<?= e($type['id']) ?>">
                    <div>
                        <label for="type-name-<?= e($type['id']) ?>"><?= e(tr('Emri')) ?></label>
                        <input id="type-name-<?= e($type['id']) ?>" name="name" maxlength="80" required
                            value="<?= e($formType === (int) $type['id'] ? ($old['name'] ?? $type['name']) : $type['name']) ?>">
                        <?php if ($formType === (int) $type['id'] && isset($errors['name'])): ?>
                            <small class="field-error"><?= e($errors['name']) ?></small>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="type-name-en-<?= e($type['id']) ?>">Name in English</label>
                        <input id="type-name-en-<?= e($type['id']) ?>" name="name_en" maxlength="80"
                            value="<?= e($formType === (int) $type['id'] ? ($old['name_en'] ?? $type['name_en']) : $type['name_en']) ?>">
                        <?php if ($formType === (int) $type['id'] && isset($errors['name_en'])): ?>
                            <small class="field-error"><?= e($errors['name_en']) ?></small>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="type-price-<?= e($type['id']) ?>"><?= e(tr('Çmimi (€)')) ?></label>
                        <input id="type-price-<?= e($type['id']) ?>" name="base_price" inputmode="decimal" required
                            value="<?= e($formType === (int) $type['id'] ? ($old['base_price'] ?? $type['base_price']) : $type['base_price']) ?>">
                        <?php if ($formType === (int) $type['id'] && isset($errors['base_price'])): ?>
                            <small class="field-error"><?= e($errors['base_price']) ?></small>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="type-capacity-<?= e($type['id']) ?>"><?= e(tr('Kapaciteti')) ?></label>
                        <input id="type-capacity-<?= e($type['id']) ?>" name="capacity" type="number" min="1" max="6" required
                            value="<?= e($formType === (int) $type['id'] ? ($old['capacity'] ?? $type['capacity']) : $type['capacity']) ?>">
                        <?php if ($formType === (int) $type['id'] && isset($errors['capacity'])): ?>
                            <small class="field-error"><?= e($errors['capacity']) ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="form-grid__wide">
                        <label for="type-description-<?= e($type['id']) ?>"><?= e(tr('Përshkrimi')) ?></label>
                        <textarea id="type-description-<?= e($type['id']) ?>" name="description" rows="2"><?= e($formType === (int) $type['id'] ? ($old['description'] ?? $type['description']) : $type['description']) ?></textarea>
                    </div>
                    <div class="form-grid__wide">
                        <label for="type-description-en-<?= e($type['id']) ?>">Description in English</label>
                        <textarea id="type-description-en-<?= e($type['id']) ?>" name="description_en" rows="2"><?= e($formType === (int) $type['id'] ? ($old['description_en'] ?? $type['description_en']) : $type['description_en']) ?></textarea>
                        <?php if ($formType === (int) $type['id'] && isset($errors['description_en'])): ?><small class="field-error"><?= e($errors['description_en']) ?></small><?php endif; ?>
                    </div>
                    <div class="form-grid__wide room-type-image-editor">
                        <img src="<?= e(room_type_image_url($type['image_path'] ?? null, $type['name'] ?? null)) ?>" alt="<?= e($type['name']) ?>" width="120" height="80" loading="lazy" decoding="async">
                        <div><label for="type-image-<?= e($type['id']) ?>"><?= e(tr('Ndrysho fotografinë (JPG, PNG ose WebP; deri 5 MB)')) ?></label>
                            <input id="type-image-<?= e($type['id']) ?>" name="image" type="file" accept="image/jpeg,image/png,image/webp">
                            <?php if ($formType === (int) $type['id'] && isset($errors['image'])): ?><small class="field-error"><?= e($errors['image']) ?></small><?php endif; ?>
                            <?php if (!empty($type['image_path'])): ?><label class="checkbox-label"><input type="checkbox" name="remove_image" value="1"> <?= e(tr('Hiqe fotografinë')) ?></label><?php endif; ?>
                        </div>
                    </div>
                    <fieldset class="form-grid__wide checkbox-group">
                        <legend><?= e(tr('Pajisjet')) ?></legend>
                        <?php foreach ($amenities as $amenity): ?>
                            <?php
                            $selectedAmenities = $formType === (int) $type['id'] && isset($old['amenities'])
                                ? array_map('intval', (array) $old['amenities'])
                                : array_map('intval', array_column($type['amenities'], 'id'));
                            ?>
                            <label class="checkbox-label">
                                <input type="checkbox" name="amenities[]" value="<?= e($amenity['id']) ?>"
                                    <?= in_array((int) $amenity['id'], $selectedAmenities, true) ? 'checked' : '' ?>>
                                <?= e($amenity['name']) ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <?php if ($formType === (int) $type['id'] && isset($errors['name'])): ?>
                        <small class="field-error"><?= e($errors['name']) ?></small>
                    <?php endif; ?>
                    <button class="button" type="submit"><?= e(tr('Ruaj ndryshimet')) ?></button>
                </form>
                <form method="post" action="/admin/room-types/<?= e($type['id']) ?>/delete" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
                    <button class="button button--danger" type="submit" data-confirm="Ta fshijmë llojin <?= e($type['name']) ?>? Fshirja refuzohet nëse ky lloj ka dhoma të lidhura."><?= e(tr('Fshi llojin')) ?></button>
                </form>
                <p class="muted">Pajisje: <?= e(implode(', ', array_column($type['amenities'], 'name')) ?: 'Pa pajisje') ?></p>
            </article>
        <?php endforeach; ?>
        <?php if ($types !== []): ?><p class="empty-state" data-search-empty hidden><?= e(tr('Nuk u gjet asnjë lloj dhome.')) ?></p><?php endif; ?>
    </div>
</section>

<section class="panel">
    <h2><?= e(tr('Pajisjet')) ?></h2>
    <form method="post" action="/admin/amenities" class="inline-form">
        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
        <label for="amenity-name"><?= e(tr('Emri i pajisjes')) ?></label>
        <input id="amenity-name" name="name" maxlength="80" required value="<?= e($old['name'] ?? '') ?>">
        <label for="amenity-name-en">Name in English</label>
        <input id="amenity-name-en" name="name_en" maxlength="80" value="<?= e($old['name_en'] ?? '') ?>">
        <?php if (isset($errors['amenity_name'])): ?><small class="field-error"><?= e($errors['amenity_name']) ?></small><?php endif; ?>
        <?php if (isset($errors['amenity_name_en'])): ?><small class="field-error"><?= e($errors['amenity_name_en']) ?></small><?php endif; ?>
        <?php if (isset($errors['name']) && $formType === null): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?>
        <button class="button" type="submit"><?= e(tr('Shto pajisjen')) ?></button>
    </form>
    <ul class="amenity-list">
        <?php foreach ($amenities as $amenity): ?>
            <li>
                <form method="post" action="/admin/amenities/<?= e($amenity['id']) ?>" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
                    <label class="sr-only" for="amenity-<?= e($amenity['id']) ?>"><?= e(tr('Emri i pajisjes')) ?></label>
                    <input id="amenity-<?= e($amenity['id']) ?>" name="name" maxlength="80" required
                        value="<?= e(isset($errors['amenity_name_' . $amenity['id']]) ? ($old['name'] ?? $amenity['name']) : $amenity['name']) ?>">
                    <label class="sr-only" for="amenity-en-<?= e($amenity['id']) ?>">Name in English</label>
                    <input id="amenity-en-<?= e($amenity['id']) ?>" name="name_en" maxlength="80"
                        value="<?= e(isset($errors['amenity_name_en_' . $amenity['id']]) ? ($old['name_en'] ?? $amenity['name_en']) : $amenity['name_en']) ?>">
                    <button class="link-button" type="submit"><?= e(tr('Ruaj')) ?></button>
                </form>
                <?php if (isset($errors['amenity_name_' . $amenity['id']])): ?>
                    <small class="field-error"><?= e($errors['amenity_name_' . $amenity['id']]) ?></small>
                <?php endif; ?>
                <?php if (isset($errors['amenity_name_en_' . $amenity['id']])): ?>
                    <small class="field-error"><?= e($errors['amenity_name_en_' . $amenity['id']]) ?></small>
                <?php endif; ?>
                <form method="post" action="/admin/amenities/<?= e($amenity['id']) ?>/delete" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
                    <button class="link-button" type="submit"><?= e(tr('Fshi')) ?></button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

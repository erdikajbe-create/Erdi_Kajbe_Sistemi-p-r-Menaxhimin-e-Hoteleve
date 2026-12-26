<section class="page-heading page-heading--split account-hero">
    <div>
        <p class="eyebrow">MY HOTEL ERDI</p>
        <h1><?= e(tr('Llogaria ime')) ?></h1>
        <p class="muted"><?= e(tr('Rezervimet dhe faturat tuaja, në një vend.')) ?></p>
    </div>
    <a class="button" href="/availability"><?= e(tr('Rezervo qëndrimin →')) ?></a>
</section>

<section class="stat-grid account-summary">
    <article class="stat"><p class="stat__label"><?= e(tr('Qëndrime të ardhshme')) ?></p><p class="stat__value"><?= e($upcoming) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Në pritje të konfirmimit')) ?></p><p class="stat__value"><?= e($pending) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Paguar')) ?></p><p class="stat__value stat__value--money"><?= e(money($paid)) ?></p></article>
    <article class="stat"><p class="stat__label"><?= e(tr('Bilanci i mbetur')) ?></p><p class="stat__value stat__value--money"><?= e(money($balance)) ?></p></article>
</section>

<section class="panel guest-bookings">
    <div class="section-heading">
        <div>
            <h2><?= e(tr('Rezervimet e mia')) ?></h2>
            <p class="muted"><?= e(tr('Hap rezervimin për të parë faturën, statusin ose veprimet e lejuara.')) ?></p>
        </div>
    </div>
    <?php if ($reservations === []): ?>
        <div class="empty-state">
            <h3><?= e(tr('Ende nuk keni rezervime')) ?></h3>
            <p><?= e(tr('Gjeni datat dhe dhomën që ju përshtatet.')) ?></p>
            <a class="button" href="/availability"><?= e(tr('Kontrollo disponueshmërinë')) ?></a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="responsive-table">
                <thead>
                    <tr>
                        <?php foreach (['Kodi', 'Dhoma', 'Qëndrimi', 'Gjithsej', 'Paguar', 'Bilanci', 'Statusi'] as $label): ?>
                            <th><?= e(tr($label)) ?></th>
                        <?php endforeach ?>
                        <th><?= e(tr('Fatura')) ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($reservations as $reservation): ?>
                    <tr>
                        <td data-label="<?= e(tr('Kodi')) ?>"><strong><?= e($reservation['code']) ?></strong></td>
                        <td data-label="<?= e(tr('Dhoma')) ?>"><?= e($reservation['room_number']) ?> · <?= e($reservation['room_type_name']) ?></td>
                        <td data-label="<?= e(tr('Qëndrimi')) ?>"><?= e(date_al($reservation['check_in'])) ?> – <?= e(date_al($reservation['check_out'])) ?></td>
                        <td data-label="<?= e(tr('Gjithsej')) ?>"><?= e(money($reservation['invoice']['grand_total'])) ?></td>
                        <td data-label="<?= e(tr('Paguar')) ?>"><?= e(money($reservation['invoice']['paid_total'])) ?></td>
                        <td data-label="<?= e(tr('Bilanci')) ?>"><?= $reservation['status'] === 'cancelled' ? '—' : e(money($reservation['invoice']['balance'])) ?></td>
                        <td data-label="<?= e(tr('Statusi')) ?>"><?= reservation_badge($reservation['rejection_reason'] !== null ? 'rejected' : $reservation['status']) ?></td>
                        <td><a class="button button--light" href="/reservations/<?= e($reservation['id']) ?>#reservation-invoice"><?= e(tr('Hap faturën')) ?></a></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
    <?php require __DIR__ . '/../partials/pagination.php'; ?>
</section>

<section class="panel">
    <div class="section-heading">
        <div>
            <h2><?= e(tr('Preferencat dhe datat e veçanta')) ?></h2>
            <p class="muted"><?= e(tr('Datat festive i përdorim vetëm për përgatitje gjatë qëndrimit dhe vetëm me pëlqimin tuaj.')) ?></p>
        </div>
        <a class="button button--light" href="/requests"><?= e(tr('Kërkesat e mia')) ?></a>
    </div>
    <form method="post" action="/account/preferences" class="form-grid">
        <?= csrf_field() ?>
        <div class="form-grid__wide">
            <label for="food-preferences"><?= e(tr('Preferenca ushqimore (opsionale)')) ?></label>
            <textarea id="food-preferences" name="food_preferences" maxlength="1000" rows="2"><?= e($preferences['food_preferences'] ?? '') ?></textarea>
        </div>
        <div><label for="guest-birthday"><?= e(tr('Ditëlindja')) ?></label><input id="guest-birthday" name="birthday" type="date" value="<?= e($preferences['birthday'] ?? '') ?>"></div>
        <div><label for="guest-anniversary"><?= e(tr('Përvjetori')) ?></label><input id="guest-anniversary" name="anniversary" type="date" value="<?= e($preferences['anniversary'] ?? '') ?>"></div>
        <label class="checkbox-label"><input type="checkbox" name="celebration_opt_in" value="1" <?= (int) ($preferences['celebration_opt_in'] ?? 0) === 1 ? 'checked' : '' ?>> <?= e(tr('Pajtohem që stafi të shohë datat e veçanta gjatë qëndrimit tim.')) ?></label>
        <label class="checkbox-label"><input type="checkbox" name="messaging_consent" value="1" <?= (int) ($preferences['messaging_consent'] ?? 0) === 1 ? 'checked' : '' ?>> <?= e(tr('Pajtohem të marr njoftime për rezervimin me mesazh.')) ?></label>
        <div>
            <label for="messaging-channel"><?= e(tr('Kanali i mesazheve')) ?></label>
            <select id="messaging-channel" name="messaging_channel">
                <option value="sms" <?= ($preferences['messaging_channel'] ?? '') === 'sms' ? 'selected' : '' ?>>SMS</option>
                <option value="whatsapp" <?= ($preferences['messaging_channel'] ?? '') === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
            </select>
        </div>
        <div>
            <label for="email-language"><?= e(tr('Gjuha e email-eve të rezervimit')) ?></label>
            <select id="email-language" name="email_language">
                <option value="sq" <?= ($preferences['email_language'] ?? 'sq') === 'sq' ? 'selected' : '' ?>><?= e(tr('Shqip')) ?></option>
                <option value="en" <?= ($preferences['email_language'] ?? 'sq') === 'en' ? 'selected' : '' ?>>English</option>
            </select>
        </div>
        <button class="button" type="submit"><?= e(tr('Ruaj preferencat')) ?></button>
    </form>
</section>

<section class="panel">
    <h2><?= e(tr('Preferencat e dhomës dhe shërbimit')) ?></h2>
    <p class="muted"><?= e(tr('Këto janë kërkesa/preferenca, jo shërbime të garantuara. Stafi që përgatit qëndrimin i sheh vetëm nëse e lejoni më poshtë. Nuk kopjohen automatikisht në rezervime të tjera.')) ?></p>
    <form method="post" action="/account/stay-preferences" class="form-grid">
        <?= csrf_field() ?>
        <label><?= e(tr('Lloji i jastëkut')) ?><input name="pillow_type" maxlength="80" value="<?= e($preferences['pillow_type'] ?? '') ?>"></label>
        <label><?= e(tr('Temperatura e dhomës (°C)')) ?><input type="number" min="12" max="30" step="0.5" name="room_temperature" value="<?= e($preferences['room_temperature'] ?? '') ?>"></label>
        <label><?= e(tr('Preferencat ushqimore / alergjitë')) ?><input name="allergies" maxlength="1000" value="<?= e($preferences['allergies'] ?? '') ?>"></label>
        <label><?= e(tr('Preferenca për pastrim')) ?><textarea name="housekeeping_preference" maxlength="500"><?= e($preferences['housekeeping_preference'] ?? '') ?></textarea></label>
        <label><?= e(tr('Orari i preferuar për shërbim')) ?><input name="service_schedule" maxlength="250" value="<?= e($preferences['service_schedule'] ?? '') ?>"></label>
        <label><?= e(tr('Kërkesa të tjera')) ?><textarea name="other_preferences" maxlength="1000"><?= e($preferences['other_preferences'] ?? '') ?></textarea></label>
        <label class="checkbox-label">
            <input type="checkbox" name="share_preferences" value="1" <?= (int) ($preferences['share_preferences'] ?? 0) === 1 ? 'checked' : '' ?>>
            <?= e(tr('Lejoj recepsionin dhe housekeeping-un t’i shohin këto preferenca për përgatitjen e qëndrimit.')) ?>
        </label>
        <button class="button" type="submit"><?= e(tr('Ruaj preferencat')) ?></button>
        <button class="button button--light" type="submit" name="clear_stay_preferences" value="1"><?= e(tr('Fshiji këto preferenca')) ?></button>
    </form>
</section>

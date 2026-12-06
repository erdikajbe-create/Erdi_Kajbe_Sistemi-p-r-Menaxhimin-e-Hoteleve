<section class="page-heading">
    <p class="eyebrow">Rezervim i ri</p>
    <h1><?= $room !== null ? 'Dhoma ' . e($room['number']) . ' · ' . e($room['room_type_name']) : ($roomType !== null ? e($roomType['name']) : 'Rezervim i ri') ?></h1>
    <?php if ($room !== null): ?>
        <p class="muted">Kati <?= e($room['floor']) ?> · deri në <?= e($room['capacity']) ?> persona</p>
    <?php endif; ?>
    <?php if (!$isStaff && $roomType !== null): ?><p class="muted"><?= e($roomType['capacity']) ?> <?= e(tr('persona')) ?> · <?= e(money($roomType['base_price'])) ?> / <?= e(tr('natë')) ?></p><?php endif; ?>
</section>

<?php if ($conflict !== null): ?>
    <div class="flash flash--error" role="alert">
        <?= e($conflict) ?> <a href="/availability?<?= e(http_build_query([
            'check_in' => $old['check_in'] ?? '',
            'check_out' => $old['check_out'] ?? '',
            'guests' => (int) ($old['adults'] ?? 1) + (int) ($old['children'] ?? 0),
        ])) ?>">Kërko dhoma të tjera</a>.
    </div>
<?php endif; ?>

<?php if ($quote !== null): ?>
    <section class="panel invoice-summary" aria-label="<?= e(tr('Përmbledhja e çmimit')) ?>">
        <h2><?= e(tr('Përllogaritja e qëndrimit')) ?> · <?= e($quote['nights']) ?> <?= e(tr('netë')) ?></h2>
        <div class="table-wrap"><table class="responsive-table pricing-night-lines"><thead><tr><th><?= e(tr('Data')) ?></th><th><?= e(tr('Çmimi bazë')) ?></th><th><?= e(tr('Çmimi për natë')) ?></th><th><?= e(tr('Rregulli')) ?></th></tr></thead><tbody>
        <?php foreach ($quote['nightly_rates'] as $night): ?><tr><td><?= e(date_al($night['date'])) ?></td><td><?= e(money($night['base_rate'])) ?></td><td><?= e(money($night['rate'])) ?></td><td><?= e($night['rule_name'] ?? '—') ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <p><?= e(tr('Nëntotali para zbritjes')) ?>: <strong><?= e(money($quote['subtotal'])) ?></strong></p>
        <?php if ($quote['discount'] !== '0.00'): ?><p><?= e(tr($quote['discount_label'] ?? 'Zbritja')) ?>: <strong>−<?= e(money($quote['discount'])) ?></strong></p><?php endif; ?>
        <p><?= e(tr('Totali për dhomën')) ?>: <strong><?= e(money($quote['total'])) ?></strong></p>
        <p class="muted"><?= e(tr('Aplikohet vetëm një zbritje: oferta ose zbritja e mysafirit të kthyer, cilado që është më e madhe.')) ?></p>
    </section>
<?php elseif ($returningGuest): ?>
    <p class="muted">Llogaria juaj përfiton 10% zbritje për qëndrime të përfunduara më parë.</p>
<?php endif; ?>

<?php if ($roomUnavailable): ?>
    <section class="panel empty-state">
        <h2><?= (int) ($old['room_id'] ?? 0) > 0 ? 'Kjo dhomë nuk është më e disponueshme për datat e zgjedhura' : 'Kjo kategori dhome nuk është e disponueshme për datat e zgjedhura' ?></h2>
        <p>Zgjidhni data të tjera ose kërkoni dhoma të lira.</p>
        <a class="button" href="/availability">Kërko dhoma</a>
    </section>
<?php elseif ($room === null && !$isStaff && $roomType === null): ?>
    <section class="panel empty-state">
        <h2>Zgjidhni fillimisht një dhomë</h2>
        <p>Kërkoni dhoma të lira sipas datave dhe klikoni "Rezervo".</p>
        <a class="button" href="/availability">Kërko dhoma</a>
    </section>
<?php else: ?>
<section class="panel">
    <form method="post" action="/reservations" class="form-grid" data-submit-once>
        <?= csrf_field() ?>
        <?php if ($isStaff): ?>
            <div class="form-grid__wide">
                <label for="room_id">Dhoma</label>
                <select id="room_id" name="room_id" required>
                    <option value="">Zgjidh dhomën</option>
                    <?php foreach ($rooms as $option): ?>
                        <option value="<?= e($option['id']) ?>" <?= (string) ($old['room_id'] ?? '') === (string) $option['id'] ? 'selected' : '' ?>
                            <?= $option['status'] === 'maintenance' ? 'disabled' : '' ?>>
                            <?= e($option['number']) ?> · <?= e($option['room_type_name']) ?> (<?= e($option['capacity']) ?> persona)<?= $option['status'] === 'maintenance' ? ' · mirëmbajtje' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'room_id') ?>
            </div>
        <?php else: ?>
            <input type="hidden" name="room_type_id" value="<?= e($roomType['id']) ?>">
            <?php if ((int) ($old['room_id'] ?? 0) > 0): ?><input type="hidden" name="room_id" value="<?= e($old['room_id']) ?>"><?php endif; ?>
            <?= field_error($errors, 'room_type_id') ?>
        <?php endif; ?>

        <div>
            <label for="check_in">Mbërritja</label>
            <input id="check_in" name="check_in" type="date" min="<?= e($today) ?>" required value="<?= e($old['check_in'] ?? '') ?>">
            <?= field_error($errors, 'check_in') ?>
        </div>
        <div>
            <label for="check_out">Largimi</label>
            <input id="check_out" name="check_out" type="date" min="<?= e($today) ?>" required value="<?= e($old['check_out'] ?? '') ?>">
            <?= field_error($errors, 'check_out') ?>
        </div>
        <?php if ($isStaff): ?>
            <div><label for="adults">Të rritur</label><input id="adults" name="adults" type="number" min="1" max="6" required value="<?= e($old['adults'] ?? '1') ?>"><?= field_error($errors, 'adults') ?></div>
            <div><label for="children">Fëmijë</label><input id="children" name="children" type="number" min="0" max="5" value="<?= e($old['children'] ?? '0') ?>"><?= field_error($errors, 'children') ?></div>
        <?php else: ?>
            <div><label for="adults">Mysafirë</label><select id="adults" name="adults" required><?php for ($count = 1; $count <= 6; $count++): ?><option value="<?= $count ?>" <?= (int) ($old['adults'] ?? $old['guests'] ?? 1) === $count ? 'selected' : '' ?>><?= $count ?> <?= $count === 1 ? 'mysafir' : 'mysafirë' ?></option><?php endfor; ?></select><?= field_error($errors, 'adults') ?></div>
            <input type="hidden" name="children" value="0">
        <?php endif; ?>

        <?php if ($isStaff): ?>
            <fieldset class="form-grid__wide guest-fieldset">
                <legend>Mysafiri</legend>
                <div>
                    <label for="guest_id">Mysafir ekzistues</label>
                    <select id="guest_id" name="guest_id">
                        <option value="new">+ Mysafir i ri (plotëso më poshtë)</option>
                        <?php foreach ($guests as $guest): ?>
                            <option value="<?= e($guest['id']) ?>" <?= (string) ($old['guest_id'] ?? '') === (string) $guest['id'] ? 'selected' : '' ?>>
                                <?= e($guest['last_name'] . ' ' . $guest['first_name']) ?><?= $guest['phone'] ? ' · ' . e($guest['phone']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'guest_id') ?>
                </div>
                <div class="form-grid" data-new-guest>
                    <div>
                        <label for="first_name">Emri</label>
                        <input id="first_name" name="first_name" maxlength="80" value="<?= e($old['first_name'] ?? '') ?>">
                        <?= field_error($errors, 'first_name') ?>
                    </div>
                    <div>
                        <label for="last_name">Mbiemri</label>
                        <input id="last_name" name="last_name" maxlength="80" value="<?= e($old['last_name'] ?? '') ?>">
                        <?= field_error($errors, 'last_name') ?>
                    </div>
                    <div>
                        <label for="phone">Telefoni</label>
                        <input id="phone" name="phone" type="tel" maxlength="30" value="<?= e($old['phone'] ?? '') ?>">
                        <?= field_error($errors, 'phone') ?>
                    </div>
                    <div>
                        <label for="email">Email (opsional)</label>
                        <input id="email" name="email" type="email" maxlength="150" value="<?= e($old['email'] ?? '') ?>">
                        <?= field_error($errors, 'email') ?>
                    </div>
                    <div>
                        <label for="document_number">Nr. i dokumentit (opsional)</label>
                        <input id="document_number" name="document_number" maxlength="50" value="<?= e($old['document_number'] ?? '') ?>">
                        <?= field_error($errors, 'document_number') ?>
                    </div>
                </div>
            </fieldset>
        <?php elseif ($isAnonymous): ?>
            <fieldset class="form-grid__wide guest-fieldset"><legend>Të dhënat tuaja</legend>
                <div class="form-grid">
                    <div><label for="first_name">Emri</label><input id="first_name" name="first_name" maxlength="80" required value="<?= e($old['first_name'] ?? '') ?>"><?= field_error($errors, 'first_name') ?></div>
                    <div><label for="last_name">Mbiemri</label><input id="last_name" name="last_name" maxlength="80" required value="<?= e($old['last_name'] ?? '') ?>"><?= field_error($errors, 'last_name') ?></div>
                    <div><label for="phone">Numri i telefonit</label><input id="phone" name="phone" type="tel" maxlength="30" required value="<?= e($old['phone'] ?? '') ?>"><?= field_error($errors, 'phone') ?></div>
                    <div><label for="email">Email (opsional)</label><input id="email" name="email" type="email" maxlength="150" value="<?= e($old['email'] ?? '') ?>"><?= field_error($errors, 'email') ?></div>
                </div>
                <p class="muted">Rezervimi dërgohet te recepsioni për konfirmim.</p>
            </fieldset>
        <?php endif; ?>

        <div class="form-grid__wide">
            <label for="notes">Shënime (opsional)</label>
            <textarea id="notes" name="notes" rows="2" maxlength="1000"><?= e($old['notes'] ?? '') ?></textarea>
            <?= field_error($errors, 'notes') ?>
        </div>

        <div class="form-grid__wide">
            <p class="muted">
                <?= $isStaff
                    ? 'Rezervimi nga recepsioni krijohet direkt i konfirmuar.'
                    : ($isAnonymous ? 'Rezervimi regjistrohet në pritje të konfirmimit nga recepsioni.' : 'Rezervimi krijohet "Në pritje" dhe konfirmohet nga recepsioni. Mund ta anuloni vetë deri 24 orë para mbërritjes.') ?>
            </p>
            <button class="button" type="submit" data-loading-text="Duke ruajtur...">Konfirmo rezervimin</button>
        </div>
    </form>
</section>
<?php endif; ?>
<?php $scripts = ['/js/forms.js']; ?>

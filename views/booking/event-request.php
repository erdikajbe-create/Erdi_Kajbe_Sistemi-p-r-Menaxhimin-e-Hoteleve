<section class="bluejay-section">
    <div class="bluejay-section__heading">
        <div>
            <p class="eyebrow"><?= e(tr('EVENTE DHE TAKIME')) ?></p>
            <h1><?= e(tr('Kërkesë për sallë eventi')) ?></h1>
            <p><?= e(tr('Dërgo detajet e eventit. Kjo është kërkesë për ofertë dhe nuk e konfirmon automatikisht rezervimin.')) ?></p>
        </div>
    </div>
    <?php if ($spaces === []): ?>
        <p class="flash flash--error"><?= e(tr('Aktualisht nuk ka salla të publikuara. Kontakto recepsionin për informata.')) ?></p>
    <?php else: ?>
    <form method="post" action="/events/request" class="form-card" style="max-width:820px;margin:0 auto">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label><?= e(tr('Salla e preferuar')) ?><select name="space_id" required><option value=""><?= e(tr('Zgjidh sallën')) ?></option><?php foreach ($spaces as $space): ?><option value="<?= e($space['id']) ?>"><?= e($space['name']) ?> · <?= e($space['min_capacity']) ?>–<?= e($space['max_capacity']) ?> <?= e(tr('persona')) ?></option><?php endforeach; ?></select></label>
            <label><?= e(tr('Titulli i eventit')) ?><input name="title" maxlength="180" required></label>
            <label><?= e(tr('Lloji i eventit')) ?><select name="event_type" required><option value="conference"><?= e(tr('Konferencë')) ?></option><option value="meeting"><?= e(tr('Takim')) ?></option><option value="wedding"><?= e(tr('Dasmë')) ?></option><option value="other"><?= e(tr('Tjetër')) ?></option></select></label>
            <label><?= e(tr('Organizatori')) ?><input name="organizer_name" maxlength="120" autocomplete="name" required></label>
            <label><?= e(tr('Organizata (opsionale)')) ?><input name="organization" maxlength="180" autocomplete="organization"></label>
            <label><?= e(tr('Email')) ?><input type="email" name="organizer_email" maxlength="190" autocomplete="email" required></label>
            <label><?= e(tr('Telefoni (opsional)')) ?><input type="tel" name="organizer_phone" maxlength="40" autocomplete="tel"></label>
            <label><?= e(tr('Numri i pjesëmarrësve')) ?><input type="number" name="attendees" min="1" max="2000" required></label>
            <label><?= e(tr('Data dhe ora e fillimit')) ?><input type="datetime-local" name="starts_at" min="<?= e($minDateTime) ?>" required></label>
            <label><?= e(tr('Data dhe ora e përfundimit')) ?><input type="datetime-local" name="ends_at" min="<?= e($minDateTime) ?>" required></label>
            <label><?= e(tr('Mënyra e tarifimit')) ?><select name="price_mode" required><option value="hourly"><?= e(tr('Për orë')) ?></option><option value="half_day"><?= e(tr('Gjysmë dite')) ?></option><option value="full_day"><?= e(tr('Ditë e plotë')) ?></option></select></label>
        </div>
        <div aria-hidden="true" style="position:absolute;left:-10000px"><label>Website<input name="company_website" tabindex="-1" autocomplete="off"></label></div>
        <p><?= e(tr('Çmimi përfundimtar, disponueshmëria dhe kushtet konfirmohen nga stafi.')) ?></p>
        <button class="button button--gold" type="submit"><?= e(tr('Dërgo kërkesën')) ?> <span aria-hidden="true">→</span></button>
    </form>
    <?php endif; ?>
</section>

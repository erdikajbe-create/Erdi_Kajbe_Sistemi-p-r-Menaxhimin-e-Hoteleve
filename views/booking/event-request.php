<section class="bluejay-section">
    <div class="bluejay-section__heading">
        <div>
            <p class="eyebrow"><?= e(tr('EVENTE DHE TAKIME')) ?></p>
            <h1><?= e(tr('Kërkesë për sallë eventi')) ?></h1>
            <p><?= e(tr('Dërgo detajet e eventit. Kjo është kërkesë për ofertë dhe nuk e konfirmon automatikisht rezervimin.')) ?></p>
        </div>
    </div>
    <div class="bluejay-room-grid event-hall-gallery" aria-label="<?= e(tr('Sallat e eventeve')) ?>">
        <article class="bluejay-room-card">
            <img src="/images/event-halls/meetinghall.png" alt="<?= e(tr('Salla Meeting Hall')) ?>" width="1200" height="800" fetchpriority="high">
            <div class="bluejay-room-card__body"><p class="eyebrow"><?= e(tr('SALLË TAKIMESH')) ?></p><h2><?= e(tr('Salla Meeting Hall')) ?></h2><p><?= e(tr('Hapësirë e përshtatshme për takime dhe grupe të vogla.')) ?></p><a class="button button--gold" href="/events/request?hall=MEETING-HALL"><?= e(tr('Kërko rezervim')) ?> <span aria-hidden="true">→</span></a></div>
        </article>
        <article class="bluejay-room-card">
            <img src="/images/event-halls/conferencehall.png" alt="<?= e(tr('Salla Conference Hall')) ?>" width="1200" height="800" loading="lazy">
            <div class="bluejay-room-card__body"><p class="eyebrow"><?= e(tr('KONFERENCA')) ?></p><h2><?= e(tr('Salla Conference Hall')) ?></h2><p><?= e(tr('Sallë për konferenca, prezantime dhe aktivitete biznesi.')) ?></p><a class="button button--gold" href="/events/request?hall=CONFERENCE-HALL"><?= e(tr('Kërko rezervim')) ?> <span aria-hidden="true">→</span></a></div>
        </article>
        <article class="bluejay-room-card">
            <img src="/images/event-halls/diamondhall.png" alt="<?= e(tr('Salla Diamond Hall')) ?>" width="1200" height="800" loading="lazy">
            <div class="bluejay-room-card__body"><p class="eyebrow"><?= e(tr('EVENTE SPECIALE')) ?></p><h2><?= e(tr('Salla Diamond Hall')) ?></h2><p><?= e(tr('Hapësirë elegante për dasma dhe organizime të veçanta.')) ?></p><a class="button button--gold" href="/events/request?hall=DIAMOND-HALL"><?= e(tr('Kërko rezervim')) ?> <span aria-hidden="true">→</span></a></div>
        </article>
    </div>
    <?php if ($spaces === []): ?>
        <p class="flash flash--error"><?= e(tr('Sallat ende nuk janë konfiguruar. Administratori duhet t’i aktivizojë te menaxhimi i eventeve. Çmimin mund ta diskutoni me agjentët tanë.')) ?></p>
    <?php else: ?>
    <form method="post" action="/events/request" class="form-card" style="max-width:820px;margin:0 auto">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label><?= e(tr('Salla e preferuar')) ?><select name="space_id" required><option value=""><?= e(tr('Zgjidh sallën')) ?></option><?php foreach ($spaces as $space): ?><option value="<?= e($space['id']) ?>" <?= (int) $preferredSpaceId === (int) $space['id'] ? 'selected' : '' ?>><?= e($space['name']) ?></option><?php endforeach; ?></select></label>
            <label><?= e(tr('Titulli i eventit')) ?><input name="title" maxlength="180" required></label>
            <label><?= e(tr('Lloji i eventit')) ?><select name="event_type" required><option value="conference"><?= e(tr('Konferencë')) ?></option><option value="meeting"><?= e(tr('Takim')) ?></option><option value="wedding"><?= e(tr('Dasmë')) ?></option><option value="other"><?= e(tr('Tjetër')) ?></option></select></label>
            <label><?= e(tr('Organizatori')) ?><input name="organizer_name" maxlength="120" autocomplete="name" required></label>
            <label><?= e(tr('Organizata (opsionale)')) ?><input name="organization" maxlength="180" autocomplete="organization"></label>
            <label><?= e(tr('Email')) ?><input type="email" name="organizer_email" maxlength="190" autocomplete="email" required></label>
            <label><?= e(tr('Telefoni (opsional)')) ?><input type="tel" name="organizer_phone" maxlength="40" autocomplete="tel"></label>
            <label><?= e(tr('Numri i pjesëmarrësve')) ?><input type="number" name="attendees" min="1" max="2000" required></label>
            <label><?= e(tr('Data dhe ora e fillimit')) ?><input type="datetime-local" name="starts_at" min="<?= e($minDateTime) ?>" required></label>
            <label><?= e(tr('Data dhe ora e përfundimit')) ?><input type="datetime-local" name="ends_at" min="<?= e($minDateTime) ?>" required></label>
            <label class="form-grid__wide"><?= e(tr('Detaje ose kërkesa për eventin')) ?><textarea name="access_requirements" maxlength="1500" rows="4" placeholder="<?= e(tr('Përshkruani organizimin, pajisjet ose shërbimet që ju nevojiten.')) ?>"></textarea></label>
        </div>
        <div aria-hidden="true" style="position:absolute;left:-10000px"><label>Website<input name="company_website" tabindex="-1" autocomplete="off"></label></div>
        <p><?= e(tr('Nuk shfaqim çmim automatik për sallat. Dërgo kërkesën dhe agjentët tanë do të konsultohen me ty për çmimin, disponueshmërinë dhe kushtet.')) ?></p>
        <button class="button button--gold" type="submit"><?= e(tr('Dërgo kërkesën')) ?> <span aria-hidden="true">→</span></button>
    </form>
    <?php endif; ?>
</section>

<?php
$oldInput = is_array($oldInput ?? null) ? $oldInput : [];
$formErrors = is_array($formErrors ?? null) ? $formErrors : [];
$formNotice = is_string($formNotice ?? null) ? $formNotice : '';
$value = static fn (string $key, string $fallback = ''): string => e(is_string($oldInput[$key] ?? null) ? $oldInput[$key] : $fallback);
$fieldError = static fn (string $key): string => isset($formErrors[$key]) && is_string($formErrors[$key]) ? (string) $formErrors[$key] : '';
?>
<section class="bluejay-section event-request-page" data-fx="fade-up">
    <div class="event-request-heading">
        <div class="event-request-heading__copy">
            <p class="eyebrow"><?= e(tr('EVENTE DHE TAKIME')) ?></p>
            <h1><?= e(tr('Planifiko eventin tënd në Hotel Erdi')) ?></h1>
            <p><?= e(tr('Zgjidh sallën dhe na trego detajet. Ekipi ynë do të kontrollojë disponueshmërinë dhe do të të kontaktojë për ofertë.')) ?></p>
        </div>
        <aside class="event-request-process">
            <span class="event-request-process__icon" aria-hidden="true">✦</span>
            <div><strong><?= e(tr('Kërkesë pa çmim të publikuar')) ?></strong><p><?= e(tr('Çmimi dhe kushtet diskutohen me agjentin tonë para konfirmimit.')) ?></p></div>
        </aside>
    </div>

    <div class="bluejay-room-grid event-hall-gallery" aria-label="<?= e(tr('Sallat e eventeve')) ?>">
        <?php foreach ([
            ['code' => 'MEETING-HALL', 'name' => 'Salla Meeting Hall', 'kind' => 'SALLË TAKIMESH', 'description' => 'Hapësirë e përshtatshme për takime dhe grupe të vogla.', 'image' => 'meetinghall.png'],
            ['code' => 'CONFERENCE-HALL', 'name' => 'Salla Conference Hall', 'kind' => 'KONFERENCA', 'description' => 'Sallë për konferenca, prezantime dhe aktivitete biznesi.', 'image' => 'conferencehall.png'],
            ['code' => 'DIAMOND-HALL', 'name' => 'Salla Diamond Hall', 'kind' => 'EVENTE SPECIALE', 'description' => 'Hapësirë elegante për dasma dhe organizime të veçanta.', 'image' => 'diamondhall.png'],
        ] as $hall): ?>
        <article class="bluejay-room-card event-hall-card">
            <img src="/images/event-halls/<?= e($hall['image']) ?>" alt="<?= e(tr($hall['name'])) ?>" width="1200" height="800" loading="lazy">
            <div class="bluejay-room-card__body">
                <p class="eyebrow"><?= e(tr($hall['kind'])) ?></p>
                <h2><?= e(tr($hall['name'])) ?></h2>
                <p><?= e(tr($hall['description'])) ?></p>
                <a class="button button--gold" href="/events/request?hall=<?= e($hall['code']) ?>#request-form"><?= e(tr('Zgjidh këtë sallë')) ?> <span aria-hidden="true">→</span></a>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <?php if ($spaces === []): ?>
        <div class="event-request-empty"><strong><?= e(tr('Sallat nuk janë aktive për kërkesa online')) ?></strong><p><?= e(tr('Administratori mund t’i aktivizojë dhe t’i menaxhojë te moduli i eventeve.')) ?></p><a class="button button--light" href="/admin/events#spaces"><?= e(tr('Hap menaxhimin e sallave')) ?></a></div>
    <?php else: ?>
    <section class="event-request-form-panel" id="request-form" data-fx="fade-up">
        <div class="event-request-form-panel__heading">
            <div><p class="eyebrow"><?= e(tr('HAPI I FUNDIT')) ?></p><h2><?= e(tr('Dërgo kërkesën për event')) ?></h2></div>
            <span><?= e(tr('Përgjigjja zakonisht brenda një dite pune')) ?></span>
        </div>
        <p class="event-request-form-panel__intro"><?= e(tr('Plotëso formularin. Kërkesa nuk është rezervim i konfirmuar dhe nuk krijon detyrim pagese.')) ?></p>
        <?php if ($formNotice !== ''): ?><div class="event-field-summary" role="alert"><?= e(tr($formNotice)) ?></div><?php endif; ?>
        <?php if ($formErrors !== []): ?><div class="event-field-summary" role="alert"><strong><?= e(tr('Disa të dhëna duhen korrigjuar')) ?></strong><ul><?php foreach ($formErrors as $message): if (is_string($message)): ?><li><?= e(tr($message)) ?></li><?php endif; endforeach; ?></ul></div><?php endif; ?>
        <form method="post" action="/events/request" class="event-inquiry-form" autocomplete="on" data-event-inquiry
            data-checking="<?= e(tr('Po kontrollojmë disponueshmërinë…')) ?>"
            data-available="<?= e(tr('Salla duket e lirë në këtë datë. Konfirmimi përfundimtar bëhet nga stafi.')) ?>"
            data-occupied="<?= e(tr('Kjo sallë ka një event tjetër në të njëjtën datë. Zgjidh datë ose sallë tjetër.')) ?>"
            data-blocked="<?= e(tr('Salla është e bllokuar për mirëmbajtje në këtë orar.')) ?>"
            data-inactive="<?= e(tr('Kjo sallë nuk është aktive. Zgjidh një sallë tjetër.')) ?>"
            data-invalid="<?= e(tr('Kontrollo datën dhe orën e fillimit dhe përfundimit.')) ?>"
            data-choose-dates="<?= e(tr('Zgjidh sallën dhe datat për të kontrolluar disponueshmërinë.')) ?>"
            data-unavailable="<?= e(tr('Disponueshmëria nuk mund të kontrollohej tani. Kërkesa kontrollohet përsëri para ruajtjes.')) ?>">
            <?= csrf_field() ?>
            <div class="event-inquiry-form__grid">
                <label class="event-inquiry-form__field <?= $fieldError('space_id') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Salla e preferuar')) ?> <b>*</b></span>
                    <select name="space_id" required aria-invalid="<?= $fieldError('space_id') !== '' ? 'true' : 'false' ?>">
                        <option value=""><?= e(tr('Zgjidh sallën')) ?></option>
                        <?php foreach ($spaces as $space): ?><option value="<?= e($space['id']) ?>" <?= (string) ($oldInput['space_id'] ?? $preferredSpaceId ?? '') === (string) $space['id'] ? 'selected' : '' ?>><?= e($space['name']) ?></option><?php endforeach; ?>
                    </select>
                    <?php if ($fieldError('space_id') !== ''): ?><small class="event-field-error"><?= e($fieldError('space_id')) ?></small><?php endif; ?>
                </label>
                <label class="event-inquiry-form__field <?= $fieldError('title') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Titulli i eventit')) ?> <b>*</b></span>
                    <input name="title" maxlength="180" value="<?= $value('title') ?>" placeholder="<?= e(tr('p.sh. Takim vjetor i kompanisë')) ?>" required aria-invalid="<?= $fieldError('title') !== '' ? 'true' : 'false' ?>">
                    <?php if ($fieldError('title') !== ''): ?><small class="event-field-error"><?= e($fieldError('title')) ?></small><?php endif; ?>
                </label>
                <label class="event-inquiry-form__field">
                    <span><?= e(tr('Lloji i eventit')) ?> <b>*</b></span>
                    <select name="event_type" required>
                        <?php foreach (['conference' => 'Konferencë', 'meeting' => 'Takim', 'wedding' => 'Dasmë', 'other' => 'Tjetër'] as $eventValue => $eventLabel): ?><option value="<?= e($eventValue) ?>" <?= ($oldInput['event_type'] ?? 'conference') === $eventValue ? 'selected' : '' ?>><?= e(tr($eventLabel)) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="event-inquiry-form__field <?= $fieldError('attendees') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Numri i pjesëmarrësve')) ?> <b>*</b></span>
                    <input type="number" name="attendees" min="1" max="2000" value="<?= $value('attendees', '10') ?>" required aria-invalid="<?= $fieldError('attendees') !== '' ? 'true' : 'false' ?>">
                    <?php if ($fieldError('attendees') !== ''): ?><small class="event-field-error"><?= e($fieldError('attendees')) ?></small><?php endif; ?>
                </label>
                <label class="event-inquiry-form__field <?= $fieldError('starts_at') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Data dhe ora e fillimit')) ?> <b>*</b></span>
                    <input type="datetime-local" name="starts_at" min="<?= e($minDateTime) ?>" value="<?= $value('starts_at') ?>" required aria-invalid="<?= $fieldError('starts_at') !== '' ? 'true' : 'false' ?>">
                    <?php if ($fieldError('starts_at') !== ''): ?><small class="event-field-error"><?= e($fieldError('starts_at')) ?></small><?php endif; ?>
                </label>
                <label class="event-inquiry-form__field <?= $fieldError('ends_at') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Data dhe ora e përfundimit')) ?> <b>*</b></span>
                    <input type="datetime-local" name="ends_at" min="<?= e($minDateTime) ?>" value="<?= $value('ends_at') ?>" required aria-invalid="<?= $fieldError('ends_at') !== '' ? 'true' : 'false' ?>">
                    <?php if ($fieldError('ends_at') !== ''): ?><small class="event-field-error"><?= e($fieldError('ends_at')) ?></small><?php endif; ?>
                </label>
                <p class="event-availability-status event-inquiry-form__field--wide" data-event-availability role="status" aria-live="polite"><?= e(tr('Zgjidh sallën dhe datat për të kontrolluar disponueshmërinë.')) ?></p>
                <label class="event-inquiry-form__field <?= $fieldError('organizer_name') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Emri i kontaktit')) ?> <b>*</b></span>
                    <input name="organizer_name" maxlength="120" autocomplete="name" value="<?= $value('organizer_name') ?>" required aria-invalid="<?= $fieldError('organizer_name') !== '' ? 'true' : 'false' ?>">
                    <?php if ($fieldError('organizer_name') !== ''): ?><small class="event-field-error"><?= e($fieldError('organizer_name')) ?></small><?php endif; ?>
                </label>
                <label class="event-inquiry-form__field <?= $fieldError('organizer_email') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Email')) ?> <b>*</b></span>
                    <input type="email" name="organizer_email" maxlength="190" autocomplete="email" value="<?= $value('organizer_email') ?>" required aria-invalid="<?= $fieldError('organizer_email') !== '' ? 'true' : 'false' ?>">
                    <?php if ($fieldError('organizer_email') !== ''): ?><small class="event-field-error"><?= e($fieldError('organizer_email')) ?></small><?php endif; ?>
                </label>
                <label class="event-inquiry-form__field <?= $fieldError('organizer_phone') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Telefoni')) ?></span>
                    <input type="tel" name="organizer_phone" maxlength="40" autocomplete="tel" value="<?= $value('organizer_phone') ?>">
                    <?php if ($fieldError('organizer_phone') !== ''): ?><small class="event-field-error"><?= e($fieldError('organizer_phone')) ?></small><?php endif; ?>
                </label>
                <label class="event-inquiry-form__field">
                    <span><?= e(tr('Organizata (opsionale)')) ?></span>
                    <input name="organization" maxlength="160" autocomplete="organization" value="<?= $value('organization') ?>">
                </label>
                <label class="event-inquiry-form__field event-inquiry-form__field--wide <?= $fieldError('access_requirements') !== '' ? 'has-error' : '' ?>">
                    <span><?= e(tr('Detaje ose kërkesa për eventin')) ?></span>
                    <textarea name="access_requirements" maxlength="1500" rows="4" placeholder="<?= e(tr('Përshkruani organizimin, pajisjet ose shërbimet që ju nevojiten.')) ?>"><?= $value('access_requirements') ?></textarea>
                    <?php if ($fieldError('access_requirements') !== ''): ?><small class="event-field-error"><?= e($fieldError('access_requirements')) ?></small><?php endif; ?>
                </label>
            </div>
            <div aria-hidden="true" class="event-inquiry-form__honeypot"><label>Website<input name="company_website" tabindex="-1" autocomplete="off"></label></div>
            <div class="event-inquiry-form__footer"><p><?= e(tr('Pas shqyrtimit, ekipi ynë do të të kontaktojë me çmimin, disponueshmërinë dhe kushtet.')) ?></p><button class="button button--gold" type="submit"><?= e(tr('Dërgo kërkesën')) ?> <span aria-hidden="true">→</span></button></div>
        </form>
    </section>
    <?php endif; ?>
</section>

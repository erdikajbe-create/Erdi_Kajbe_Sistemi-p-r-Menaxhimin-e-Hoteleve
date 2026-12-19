<?php $scripts[] = '/js/booking-decisions.js'; ?>
<dialog id="rejection-dialog" class="rejection-dialog" aria-labelledby="rejection-title">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="status" value="rejected">
        <div>
            <p class="eyebrow" data-reference></p>
            <h2 id="rejection-title"><?= e(tr('Refuzo kërkesën')) ?></h2>
        </div>
        <p class="decision-notice" data-notice
           data-sq="<?= e(tr('Emaili do të dërgohet në shqip. Shkruani arsyen në shqip.')) ?>"
           data-en="<?= e(tr('Emaili do të dërgohet në anglisht. Shkruani arsyen në anglisht.')) ?>"></p>
        <div>
            <label for="reason-preset"><?= e(tr('Arsye të gatshme')) ?></label>
            <select id="reason-preset">
                <option value=""><?= e(tr('Shkruaj një arsye tjetër')) ?></option>
                <option value="availability" data-sq="Nuk kemi më disponueshmëri për datat e kërkuara." data-en="We no longer have availability for the requested dates."><?= e(tr('Nuk ka disponueshmëri')) ?></option>
                <option value="maintenance" data-sq="Hapësira e kërkuar do të jetë e mbyllur për mirëmbajtje gjatë kësaj periudhe." data-en="The requested space will be closed for maintenance during this period."><?= e(tr('Mirëmbajtje')) ?></option>
                <option value="capacity" data-sq="Kapaciteti ynë nuk mjafton për numrin e personave të kërkuar." data-en="We cannot accommodate a group of the requested size."><?= e(tr('Kapacitet i pamjaftueshëm')) ?></option>
            </select>
        </div>
        <div>
            <label for="rejection-reason"><?= e(tr('Arsyeja e refuzimit')) ?></label>
            <textarea id="rejection-reason" name="reason" rows="4" required maxlength="500"
                placeholder="<?= e(tr('Ky shënim do t’i dërgohet klientit.')) ?>"></textarea>
            <small data-counter>0 / 500</small>
        </div>
        <div class="decision-footer">
            <button type="button" class="button button--light" data-dismiss><?= e(tr('Anulo')) ?></button>
            <button type="submit" class="button decision-decline"><?= e(tr('Refuzo dhe dërgo emailin')) ?></button>
        </div>
    </form>
</dialog>

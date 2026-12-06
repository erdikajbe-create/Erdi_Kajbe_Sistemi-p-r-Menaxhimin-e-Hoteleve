<section class="bluejay-section" data-fx="fade-up">
    <div class="bluejay-section__heading">
        <div>
            <p class="eyebrow"><?= e(tr('REZERVIMET')) ?></p>
            <h1><?= e(tr('Çfarë dëshironi të rezervoni?')) ?></h1>
            <p><?= e(tr('Zgjidhni një nga shërbimet tona. Dhomat dhe sallat menaxhohen veçmas.')) ?></p>
        </div>
    </div>
    <div class="bluejay-room-grid">
        <article class="bluejay-room-card" data-fx="fade-up">
            <div class="bluejay-room-card__body">
                <p class="eyebrow"><?= e(tr('QËNDRIMI NË HOTEL')) ?></p>
                <h2><?= e(tr('Rezervo dhomë')) ?></h2>
                <p><?= e(tr('Kontrollo datat dhe dhomat e lira, pastaj dërgo kërkesën për qëndrim.')) ?></p>
                <a class="button button--gold" href="<?= e($roomUrl) ?>"><?= e(tr('Vazhdo me dhomat')) ?> <span aria-hidden="true">→</span></a>
            </div>
        </article>
        <article class="bluejay-room-card" data-fx="fade-up">
            <div class="bluejay-room-card__body">
                <p class="eyebrow"><?= e(tr('EVENTE DHE TAKIME')) ?></p>
                <h2><?= e(tr('Rezervo sallë')) ?></h2>
                <p><?= e(tr('Kërko sallë për konferencë, takim, dasmë ose event tjetër. Kërkesa shqyrtohet nga ekipi para konfirmimit.')) ?></p>
                <a class="button button--gold" href="<?= e($eventUrl) ?>"><?= e($isStaff ? tr('Hap menaxhimin e sallave') : tr('Kërko sallë eventi')) ?> <span aria-hidden="true">→</span></a>
            </div>
        </article>
    </div>
</section>

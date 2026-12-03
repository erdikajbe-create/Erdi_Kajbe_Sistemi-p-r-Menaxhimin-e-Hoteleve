<?php
/**
 * @var string $title
 * @var string $today
 * @var array{check_in: string, check_out: string, guests: string} $search
 */
?><section class="page-heading">
    <p class="eyebrow">Disponueshmëria</p>
    <h1>Kërko dhoma të lira</h1>
    <p>Zgjidh datat e qëndrimit dhe numrin e mysafirëve.</p>
</section>

<section class="panel">
    <form class="form-grid" data-availability-form novalidate>
        <div>
            <label for="check-in">Data e mbërritjes</label>
            <input id="check-in" name="check_in" type="date" min="<?= e($today) ?>" value="<?= e($search['check_in']) ?>" required>
            <small class="field-error" data-field-error="check_in"></small>
        </div>
        <div>
            <label for="check-out">Data e largimit</label>
            <input id="check-out" name="check_out" type="date" min="<?= e($today) ?>" value="<?= e($search['check_out']) ?>" required>
            <small class="field-error" data-field-error="check_out"></small>
        </div>
        <div>
            <label for="guests">Mysafirë</label>
            <select id="guests" name="guests" required><?php for ($count = 1; $count <= 6; $count++): ?><option value="<?= $count ?>" <?= (int) $search['guests'] === $count ? 'selected' : '' ?>><?= $count ?> <?= $count === 1 ? 'mysafir' : 'mysafirë' ?></option><?php endfor; ?></select>
            <small class="field-error" data-field-error="guests"></small>
        </div>
        <div class="availability-actions">
            <button class="button" type="submit" data-search-button>Kërko</button>
        </div>
    </form>
</section>

<section class="availability-results" aria-live="polite" aria-atomic="true" data-results></section>
<button class="button button--light availability-retry" type="button" data-retry hidden>Provo përsëri</button>

<section class="panel" data-waitlist-panel hidden>
    <h2>Asnjë dhomë e lirë?</h2><p class="muted">Regjistrohuni në listën e pritjes. Nëse lirohet një dhomë për datat tuaja, do t’ju njoftojmë me email.</p>
    <?php if (\HotelHub\Core\Auth::user() === null): ?>
        <p><a class="button" href="/login">Kyçuni për t’u regjistruar në listën e pritjes</a></p>
    <?php else: ?>
        <form method="post" action="/waitlist" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="check_in" data-waitlist-checkin>
            <input type="hidden" name="check_out" data-waitlist-checkout>
            <input type="hidden" name="guests" data-waitlist-guests>
            <div><label for="waitlist-type">Lloji i preferuar</label><select id="waitlist-type" name="room_type_id"><option value="">Çfarëdo lloji</option><?php foreach ($roomTypes as $type): ?><option value="<?= e($type['id']) ?>"><?= e($type['name']) ?></option><?php endforeach; ?></select></div>
            <button class="button" type="submit">Regjistrohu në listë</button>
        </form>
    <?php endif; ?>
</section>

<script src="/js/availability.js" defer></script>

<?php
$hall = $hall ?? false;
$path = $hall ? '/admin/events/bookings/' . (int) $booking['id'] . '/status' : '/reservations/' . (int) $booking['id'];
$language = ($booking['booking_language'] ?? 'sq') === 'en' ? 'en' : 'sq';
$name = $hall ? $booking['organizer_name'] : $booking['first_name'] . ' ' . $booking['last_name'];
?>
<div class="booking-decisions">
    <small class="decision-language" title="<?= e(tr('Gjuha e emailit')) ?>"><?= e(strtoupper($language)) ?></small>
    <form method="post" action="<?= e($hall ? $path : $path . '/confirm') ?>" data-decision-confirm>
        <?= csrf_field() ?>
        <?php if ($hall): ?><input type="hidden" name="status" value="confirmed"><?php endif; ?>
        <button class="button button--small" type="submit"><?= e(tr('Konfirmo')) ?></button>
    </form>
    <button type="button" class="button button--small decision-decline" aria-haspopup="dialog"
            data-reject-url="<?= e($hall ? $path : $path . '/reject') ?>"
            data-reference="<?= e($booking['code'] . ' · ' . $name) ?>" data-lang="<?= e($language) ?>">
        <?= e(tr('Refuzo')) ?>
    </button>
</div>

<?php
/** @var \HotelHub\Enums\ReservationStatus $status */
use HotelHub\Enums\PaymentMethod;
use HotelHub\Enums\ReservationStatus;

$id = (int) $reservation['id'];
$balance = $invoice['balance'];
$balanceIsZero = \HotelHub\Core\Money::compare($balance, '0') === 0;
$canCancel = $status->canTransitionTo(ReservationStatus::Cancelled) && ($isStaff || $guestCanCancel);
$canAddCharges = $isStaff && in_array($status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true);
$canPay = $canPay && $status->isOpen() && \HotelHub\Core\Money::compare($balance, '0') > 0;
$canGuestReview = $isGuest && $status === ReservationStatus::CheckedOut && !$reviewExists;
?>
<?php if ($isGuest && in_array($reservation['status'], [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value], true)): ?>
<section class="panel"><h2><?= e(tr('Rezervo mëngjes ose spa')) ?></h2><?php if ($appointments !== []): ?><ul><?php foreach ($appointments as $appointment): ?><li><?= e($appointment['service_name']) ?> · <?= e($appointment['starts_at']) ?> · <?= e($appointment['status']) ?></li><?php endforeach; ?></ul><?php endif; ?><?php if ($appointmentSlots !== []): ?><form method="post" action="/reservations/<?= e($id) ?>/appointments" class="form-grid"><?= csrf_field() ?><div class="form-grid__wide"><label for="appointment-slot"><?= e(tr('Termini')) ?></label><select id="appointment-slot" name="slot_id" required><?php foreach ($appointmentSlots as $slot): ?><option value="<?= e($slot['id']) ?>"><?= e($slot['service_name']) ?> · <?= e(date_al($slot['starts_at'], true)) ?> · vende të lira <?= e((int) $slot['capacity'] - (int) $slot['booked']) ?></option><?php endforeach; ?></select></div><div><label for="appointment-people"><?= e(tr('Persona')) ?></label><input id="appointment-people" name="people" type="number" min="1" max="20" value="1" required></div><div class="form-grid__wide"><label for="appointment-notes"><?= e(tr('Shënime')) ?></label><textarea id="appointment-notes" name="notes" maxlength="500" rows="2"></textarea></div><button class="button" type="submit"><?= e(tr('Kërko termin')) ?></button></form><?php elseif ($appointments === []): ?><p class="muted"><?= e(tr('Nuk ka termine të lira për këtë qëndrim.')) ?></p><?php endif; ?></section>
<?php endif; ?>
<section class="page-heading page-heading--split">
    <div>
        <?php if ($reservation['status'] === 'pending' && $reservation['confirm_by']): ?>
            <p class="muted"><?= e(tr('Afati i konfirmimit')) ?> · <?= e(date_al($reservation['confirm_by'], true)) ?></p>
        <?php endif; ?>
        <p class="eyebrow"><?= e(tr('Rezervimi')) ?></p>
        <h1 class="reservation-code"><?= e($reservation['code']) ?> <?= reservation_badge($reservation['rejection_reason'] !== null ? 'rejected' : $reservation['status']) ?></h1>
        <p class="muted"><?= e(tr('Krijuar më')) ?> <?= e(date_al($reservation['created_at'], true)) ?><?= $isStaff && $reservation['created_by_name'] ? ' nga ' . e($reservation['created_by_name']) : '' ?></p>
    </div>
    <a class="link-button" href="/reservations"><?= e(tr('← Të gjitha rezervimet')) ?></a>
</section>

<?php if ($isStaff && $status === ReservationStatus::Pending): ?><?php require __DIR__ . '/../booking/rejection-dialog.php'; ?><?php endif; ?>
<?php if (isset($errors['reason'])): ?><p class="flash flash--error" role="alert"><?= e($errors['reason']) ?></p><?php endif; ?>
<?php if (!empty($reservation['rejection_reason']) && ($isStaff || $isGuest)): ?>
    <section class="panel"><strong><?= e(tr('Arsyeja e refuzimit')) ?></strong><p><?= nl2br(e($reservation['rejection_reason'])) ?></p></section>
<?php endif; ?>
<?php if (isset($errors['_action'])): ?>
    <div class="flash flash--error" role="alert"><?= e($errors['_action']) ?></div>
<?php endif; ?>

<?php if ($isGuest && in_array($reservation['status'], [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value], true)): ?>
<section class="panel"><h2><?= e(tr('Dërgo kërkesë')) ?></h2><p class="muted"><?= e(tr('Stafi do ta shohë kërkesën dhe do t’ju përgjigjet këtu.')) ?></p><form method="post" action="/requests" class="form-grid"><?= csrf_field() ?><input type="hidden" name="reservation_id" value="<?= e($reservation['id']) ?>"><div><label for="request-category"><?= e(tr('Kategoria')) ?></label><select id="request-category" name="category"><option value="housekeeping"><?= e(tr('Pastrimi')) ?></option><option value="maintenance"><?= e(tr('Problem në dhomë')) ?></option><option value="food"><?= e(tr('Ushqimi')) ?></option><option value="other"><?= e(tr('Tjetër')) ?></option></select></div><div class="form-grid__wide"><label for="request-message"><?= e(tr('Kërkesa')) ?></label><textarea id="request-message" name="message" maxlength="3000" required rows="3"></textarea></div><button class="button" type="submit"><?= e(tr('Dërgo kërkesën')) ?></button></form></section>
<section class="panel"><h2>Parking</h2><?php if ($parkingRequests !== []): ?><p class="muted"><?= e(tr('Kërkesa:')) ?> <?= e($parkingRequests[0]['status']) ?><?= $parkingRequests[0]['space_code'] ? ' · Vendi ' . e($parkingRequests[0]['space_code']) : '' ?></p><?php else: ?><form method="post" action="/reservations/<?= e($id) ?>/parking" class="form-grid"><?= csrf_field() ?><div><label for="vehicle-model"><?= e(tr('Modeli i automjetit (opsional)')) ?></label><input id="vehicle-model" name="vehicle_model" maxlength="80"></div><div><label for="license-plate"><?= e(tr('Targa (opsionale)')) ?></label><input id="license-plate" name="license_plate" maxlength="20"></div><div><label><?= e(tr('Shteti i targës')) ?><input name="plate_country" maxlength="2" pattern="[A-Za-z]{2}" placeholder="XK"></label></div><div><label><?= e(tr('Ngjyra')) ?><input name="vehicle_color" maxlength="40"></label></div><div><label><?= e(tr('Lloji i vendit')) ?><select name="space_type"><option value="standard">Standard</option><option value="family"><?= e(tr('Familjar')) ?></option><option value="electric"><?= e(tr('Elektrik')) ?></option><option value="accessible"><?= e(tr('Qasje e posaçme')) ?></option><option value="vip">VIP</option></select></label></div><p class="muted"><?= e(tr('Tarifa konfiguruese e parkingut komunikohet para konfirmimit nga recepsioni.')) ?></p><button class="button" type="submit"><?= e(tr('Kërko parking')) ?></button></form><?php endif; ?></section>
<section class="panel"><h2>Transport</h2><form method="post" action="/reservations/<?= e($id) ?>/transport" class="form-grid"><?= csrf_field() ?><div><label for="transport-direction"><?= e(tr('Shërbimi')) ?></label><select id="transport-direction" name="direction"><option value="airport_pickup"><?= e(tr('Marrje nga aeroporti')) ?></option><option value="airport_dropoff"><?= e(tr('Dërgim në aeroport')) ?></option><option value="other"><?= e(tr('Transport tjetër')) ?></option></select></div><div><label for="transport-time"><?= e(tr('Data dhe ora')) ?></label><input id="transport-time" name="pickup_at" type="datetime-local" min="<?= e($reservation['check_in']) ?>T00:00" max="<?= e($reservation['check_out']) ?>T23:59" required></div><div><label for="transport-location"><?= e(tr('Lokacioni i marrjes')) ?></label><input id="transport-location" name="pickup_location" maxlength="200" required></div><div><label for="transport-flight"><?= e(tr('Numri i fluturimit')) ?></label><input id="transport-flight" name="flight_number" maxlength="30"></div><div><label for="transport-passengers"><?= e(tr('Udhëtarët')) ?></label><input id="transport-passengers" name="passengers" type="number" min="1" max="9" value="1" required></div><div class="form-grid__wide"><label for="transport-notes"><?= e(tr('Shënime')) ?></label><textarea id="transport-notes" name="notes" maxlength="1000" rows="2"></textarea></div><button class="button" type="submit"><?= e(tr('Kërko transport')) ?></button></form><?php if ($transportRequests !== []): ?><ul><?php foreach ($transportRequests as $request): ?><li><?= e($request['pickup_at']) ?> · <?= e($request['direction']) ?> · <?= e($request['status']) ?></li><?php endforeach; ?></ul><?php endif; ?></section>
<?php endif; ?>

<div class="detail-layout">
    <section class="panel">
        <h2><?= e(tr('Qëndrimi')) ?></h2>
        <dl class="detail-list">
            <dt><?= e(tr('Mysafiri')) ?></dt>
            <dd><?= e($isFinance ? 'Mysafir' : $reservation['first_name'] . ' ' . $reservation['last_name']) ?>
                <?php if ($isStaff): ?>
                    <span class="muted"><?= e(implode(' · ', array_filter([$reservation['guest_phone'], $reservation['guest_email'], $reservation['document_number']]))) ?></span>
                    <?php if ($reservation['guest_user_id'] !== null): ?><a class="button button--light" href="/admin/guests/<?= e($reservation['guest_user_id']) ?>"><?= e(tr('Historiku i mysafirit')) ?></a><?php endif; ?>
                <?php endif; ?>
            </dd>
            <dt><?= e(tr('Dhoma')) ?></dt>
            <dd><?= e($reservation['room_number']) ?> · <?= e($reservation['room_type_name']) ?>
                <?php if ($isStaff): ?><span class="status-badge status-badge--<?= e($reservation['room_status']) ?>"><?= e(match ($reservation['room_status']) {
                    'available' => 'E lirë', 'occupied' => 'E zënë', 'cleaning' => 'Pastrim', 'maintenance' => 'Mirëmbajtje', default => $reservation['room_status'],
                }) ?></span><?php endif; ?>
            </dd>
            <dt><?= e(tr('Mbërritja')) ?></dt>
            <dd><?= e(date_al($reservation['check_in'])) ?> <span class="muted"><?= e(tr('nga ora 14:00')) ?></span></dd>
            <dt><?= e(tr('Largimi')) ?></dt>
            <dd><?= e(date_al($reservation['check_out'])) ?> <span class="muted"><?= e(tr('deri në 11:00')) ?></span></dd>
            <dt><?= e(tr('Persona')) ?></dt>
            <dd><?= e($reservation['adults']) ?> të rritur<?= (int) $reservation['children'] > 0 ? ', ' . e($reservation['children']) . ' fëmijë' : '' ?></dd>
            <?php if ($reservation['notes']): ?>
                <dt><?= e(tr('Shënime')) ?></dt>
                <dd><?= nl2br(e($reservation['notes'])) ?></dd>
            <?php endif; ?>
        </dl>

        <div class="actions">
            <?php if ($isStaff && in_array($status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)): ?>
                <a class="button button--light" href="/reservations/<?= e($id) ?>/edit"><?= e(tr('Ndrysho rezervimin')) ?></a>
            <?php endif; ?>
            <button class="button button--light no-print" type="button" onclick="window.print()"><?= e(tr('Printo faturën')) ?></button>
            <?php if ($isStaff && $status === ReservationStatus::Pending): ?>
                <?= \HotelHub\Core\View::render('booking/decision-actions', ['booking' => $reservation], false) ?>
            <?php endif; ?>
            <?php if ($isStaff && $status === ReservationStatus::Confirmed): ?>
                <form method="post" action="/reservations/<?= e($id) ?>/check-in" class="form-grid stay-event-form">
                    <?= csrf_field() ?>
                    <div class="form-grid__wide"><label for="checkin-requests"><?= e(tr('Kërkesat e veçanta')) ?></label><textarea id="checkin-requests" name="special_requests" maxlength="1500" rows="2"><?= e($old['special_requests'] ?? '') ?></textarea><?= field_error($errors, 'special_requests') ?></div>
                    <div class="form-grid__wide"><label for="checkin-condition"><?= e(tr('Gjendja e dhomës')) ?></label><textarea id="checkin-condition" name="room_condition" maxlength="2000" rows="2"><?= e($old['room_condition'] ?? '') ?></textarea><?= field_error($errors, 'room_condition') ?></div>
                    <button class="button" type="submit" <?= $canCheckInToday ? '' : 'disabled' ?>><?= e(tr('Përfundo check-in')) ?></button>
                </form>
                <?php if (!$canCheckInToday): ?>
                    <span class="muted"><?= e(tr(\HotelHub\Core\StayRules::canCheckInOn($reservation['check_in'], $reservation['check_out'], date('Y-m-d')) ? 'Nuk mund të kryhet check-in: dhoma duhet të jetë e lirë dhe gati për mysafirin.' : 'Check-in lejohet nga data e mbërritjes deri para datës së largimit.')) ?></span>
                <?php endif; ?>
                <?php if (new DateTimeImmutable() >= $noShowDeadline): ?>
                    <form method="post" action="/reservations/<?= e($id) ?>/no-show" class="inline-form" data-confirm="<?= e(tr('Ta shënoni këtë rezervim si mosparaqitje?')) ?>"><?= csrf_field() ?><button class="button button--danger" type="submit"><?= e(tr('Shëno mosparaqitje')) ?></button></form>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($isStaff && $status === ReservationStatus::CheckedIn): ?>
                <form method="post" action="/reservations/<?= e($id) ?>/check-out" class="form-grid stay-event-form">
                    <?= csrf_field() ?>
                    <div class="form-grid__wide"><label for="checkout-requests"><?= e(tr('Kërkesat e veçanta')) ?></label><textarea id="checkout-requests" name="special_requests" maxlength="1500" rows="2"><?= e($old['special_requests'] ?? '') ?></textarea><?= field_error($errors, 'special_requests') ?></div>
                    <div class="form-grid__wide"><label for="checkout-condition"><?= e(tr('Gjendja e dhomës pas largimit')) ?></label><textarea id="checkout-condition" name="room_condition" maxlength="2000" rows="2"><?= e($old['room_condition'] ?? '') ?></textarea><?= field_error($errors, 'room_condition') ?></div>
                    <button class="button" type="submit" <?= $balanceIsZero ? '' : 'disabled' ?>><?= e(tr('Përfundo check-out')) ?></button>
                </form>
                <?php if (!$balanceIsZero): ?>
                    <span class="muted"><?= e(tr('Check-out lejohet kur bilanci është 0.')) ?></span>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($canCancel && !($isStaff && $status === ReservationStatus::Pending)): ?>
                <form method="post" action="/reservations/<?= e($id) ?>/cancel" class="inline-form"
                    data-confirm="Ta anulojmë rezervimin <?= e($reservation['code']) ?>? Ky veprim nuk kthehet.">
                    <?= csrf_field() ?>
                    <?php if ($isStaff): ?><label class="sr-only" for="cancel-reason"><?= e(tr('Arsyeja e anulimit (opsionale)')) ?></label><input id="cancel-reason" name="reason" maxlength="500" placeholder="<?= e(tr('Arsyeja e anulimit (opsionale)')) ?>"><?php endif; ?>
                    <button class="button button--danger" type="submit"><?= e(tr('Anulo rezervimin')) ?></button>
                </form>
            <?php elseif ($isGuest && $status->canTransitionTo(ReservationStatus::Cancelled)): ?>
                <p class="muted"><?= e(tr('Anulimi online mbyllet 24 orë para mbërritjes. Për ndryshime kontaktoni recepsionin.')) ?></p>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel invoice" id="reservation-invoice">
        <header class="invoice__header">
            <div class="invoice__brand">
                <span class="invoice__brand-mark" aria-hidden="true">E</span>
                <span><strong>Hotel Erdi</strong><small>LUXURY STAY</small></span>
            </div>
            <div class="invoice__title">
                <p class="eyebrow"><?= e(tr('HOTEL ERDI')) ?></p>
                <h2><?= e(tr('Faturë')) ?></h2>
                <p><?= e(tr('Kodi i rezervimit')) ?> <strong><?= e($invoice['code']) ?></strong></p>
                <p><?= e(tr('Data e lëshimit:')) ?> <?= e(date_al(date('Y-m-d'))) ?></p>
            </div>
        </header>
        <div class="invoice__details">
            <div>
                <span class="invoice__label"><?= e(tr('Faturuar për')) ?></span>
                <strong><?= e($isFinance ? 'Mysafir' : $reservation['first_name'] . ' ' . $reservation['last_name']) ?></strong>
                <?php if (!$isFinance && !empty($reservation['guest_email'])): ?><small><?= e($reservation['guest_email']) ?></small><?php endif; ?>
                <?php if (!$isFinance && !empty($reservation['guest_phone'])): ?><small><?= e($reservation['guest_phone']) ?></small><?php endif; ?>
            </div>
            <div>
                <span class="invoice__label"><?= e(tr('Detajet e qëndrimit')) ?></span>
                <strong><?= e(date_al($reservation['check_in'])) ?> – <?= e(date_al($reservation['check_out'])) ?></strong>
                <small><?= e($reservation['room_type_name']) ?> · Dhoma <?= e($reservation['room_number']) ?></small>
                <small><?= e($invoice['nights']) ?> <?= $invoice['nights'] === 1 ? 'natë' : 'netë' ?></small>
            </div>
        </div>
        <table>
            <thead>
                <tr><th scope="col"><?= e(tr('Përshkrimi')) ?></th><th scope="col" class="num"><?= e(tr('Shuma')) ?></th></tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong><?= e(tr('Qëndrimi në hotel')) ?></strong><small class="invoice__line-meta"><?= e($invoice['nights']) ?> <?= $invoice['nights'] === 1 ? 'natë' : 'netë' ?><?= $invoice['nightly_rates'] === [] ? ' × ' . e(money($invoice['price_per_night'])) : ' · tarifa sipas datës' ?></small></td>
                    <td class="num"><?= e(money($invoice['subtotal_amount'])) ?></td>
                </tr>
                <?php foreach ($invoice['nightly_rates'] as $night): ?><tr><td><?= e(date_al($night['date'])) ?><?= $night['rule_name'] ? ' · ' . e($night['rule_name']) : '' ?></td><td class="num"><?= e(money($night['rate'])) ?></td></tr><?php endforeach; ?>
                <?php if (\HotelHub\Core\Money::compare($invoice['discount_amount'], '0') > 0): ?><tr><td><strong><?= $invoice['promotion_name'] !== null ? 'Ofertë speciale: ' . e($invoice['promotion_name']) : 'Zbritje për mysafir të kthyer (' . e($invoice['discount_percent']) . '%)' ?></strong></td><td class="num">−<?= e(money($invoice['discount_amount'])) ?></td></tr><?php endif; ?>
                <?php foreach ($invoice['services'] as $line): ?>
                    <tr>
                        <td><strong><?= e($line['name']) ?></strong><small class="invoice__line-meta">Sasia: <?= e($line['quantity']) ?> · <?= e(money($line['unit_price'])) ?> / njësi · <?= e(date_al($line['added_at'])) ?></small></td>
                        <td class="num"><?= e(money($line['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($invoice['services'] === []): ?>
                    <tr class="invoice__empty-row"><td colspan="2"><?= e(tr('Nuk ka shërbime shtesë.')) ?></td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr><th scope="row"><?= e(tr('Totali')) ?></th><td class="num"><strong><?= e(money($invoice['grand_total'])) ?></strong></td></tr>
                <tr><th scope="row"><?= e(tr('Paguar')) ?></th><td class="num"><?= e(money($invoice['paid_total'])) ?></td></tr>
                <tr class="invoice__balance <?= $balanceIsZero ? 'is-settled' : '' ?>">
                    <th scope="row"><?= e(tr('Mbetur')) ?></th><td class="num"><strong><?= $reservation['status'] === 'cancelled' ? '—' : e(money($balance)) ?></strong></td>
                </tr>
            </tfoot>
        </table>

        <?php if ($invoice['payments'] !== []): ?>
            <h3><?= e(tr('Pagesat')) ?></h3>
            <ul class="payment-list">
                <?php foreach ($invoice['payments'] as $payment): ?>
                    <li>
                        <span><?= e(date_al($payment['paid_at'], true)) ?> · <?= e(tr($payment['method_label'])) ?><?= $payment['reference'] ? ' · ' . e($payment['reference']) : '' ?></span>
                        <strong><?= e(money($payment['amount'])) ?></strong>
                        <?php if ($payment['refund_status']): ?>
                            <span><?= e(tr(match ($payment['refund_status']) {
                                'succeeded' => 'Rimbursuar', 'review' => 'Rimbursimi kërkon kontroll',
                                'manual' => 'Rimbursim manual në pritje', default => 'Rimbursim në proces',
                            })) ?></span>
                            <?php if ($payment['refund_status'] === 'manual' && \HotelHub\Core\Auth::can('payments.record')): ?>
                                <form method="post" action="/reservations/<?= e($id) ?>/refunds/<?= e($payment['id']) ?>" data-confirm="<?= e(tr('A ia keni kthyer paratë klientit?')) ?>">
                                    <?= csrf_field() ?><button class="button"><?= e(tr('Konfirmo kthimin e parave')) ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($isGuest && $status->isOpen() && !$balanceIsZero && $stripeEnabled): ?>
            <form method="post" action="/payments/stripe/checkout" class="stripe-checkout-form">
                <?= csrf_field() ?><input type="hidden" name="reservation_id" value="<?= e($id) ?>">
                <button class="button button--gold" type="submit"><?= e(tr('Paguaj online me Stripe')) ?> · <?= e(money($balance)) ?></button>
            </form>
        <?php endif; ?>
        <?php if ($isGuest && $status->isOpen() && \HotelHub\Core\Money::compare($balance, '0') > 0): ?>
            <form method="post" action="/reservations/<?= e($id) ?>/gift-voucher" class="form-grid" data-submit-once>
                <?= csrf_field() ?><div><label for="voucher-code"><?= e(tr('Kodi i kuponit dhuratë')) ?></label><input id="voucher-code" name="voucher_code" minlength="32" maxlength="32" autocomplete="off" required></div>
                <button class="button button--light" type="submit"><?= e(tr('Përdor kuponin')) ?></button>
            </form>
        <?php endif; ?>
    </section>
</div>

<?php if ($canAddCharges || $canPay): ?>
<div class="detail-layout">
    <?php if ($canAddCharges): ?>
        <section class="panel">
            <h2><?= e(tr('Shto shërbim')) ?></h2>
            <?php if ($services === []): ?>
                <p class="muted"><?= e(tr('Nuk ka shërbime aktive në katalog.')) ?></p>
            <?php else: ?>
                <form method="post" action="/reservations/<?= e($id) ?>/services" class="form-grid" data-submit-once>
                    <?= csrf_field() ?>
                    <div>
                        <label for="service_id"><?= e(tr('Shërbimi')) ?></label>
                        <select id="service_id" name="service_id" required>
                            <?php foreach ($services as $service): ?>
                                <option value="<?= e($service['id']) ?>" <?= (string) ($old['service_id'] ?? '') === (string) $service['id'] ? 'selected' : '' ?>>
                                    <?= e($service['name']) ?> · <?= e(money($service['price'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'service_id') ?>
                    </div>
                    <div>
                        <label for="quantity"><?= e(tr('Sasia')) ?></label>
                        <input id="quantity" name="quantity" type="number" min="1" max="99" required value="<?= e($old['quantity'] ?? '1') ?>">
                        <?= field_error($errors, 'quantity') ?>
                    </div>
                    <button class="button" type="submit"><?= e(tr('Shto në faturë')) ?></button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if ($canPay): ?>
        <section class="panel">
            <h2 id="record-payment"><?= e(tr('Regjistro pagesë')) ?></h2>
            <form method="post" action="/reservations/<?= e($id) ?>/payments" class="form-grid" data-submit-once data-confirm="<?= e(tr('Konfirmoni se pagesa është pranuar në recepsion?')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="idempotency_key" value="<?= e($paymentIdempotencyKey) ?>">
                <div>
                    <label for="amount"><?= e(tr('Shuma (€)')) ?></label>
                    <input id="amount" name="amount" inputmode="decimal" required value="<?= e($old['amount'] ?? $balance) ?>">
                    <?= field_error($errors, 'amount') ?>
                </div>
                <div>
                    <label for="method"><?= e(tr('Metoda')) ?></label>
                    <select id="method" name="method" required>
                        <?php foreach ([PaymentMethod::Cash, PaymentMethod::Card, PaymentMethod::BankTransfer] as $method): ?>
                            <option value="<?= e($method->value) ?>" <?= ($old['method'] ?? '') === $method->value ? 'selected' : '' ?>><?= e(tr($method->label())) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'method') ?>
                </div>
                <p class="muted form-grid__wide"><?= e(tr('Pagesa me kartë regjistrohet këtu vetëm pasi të jetë kryer në terminalin fizik. HotelHub nuk ruan të dhënat e kartës.')) ?></p>
                <div class="form-grid__wide">
                    <label for="reference"><?= e(tr('Referenca (opsionale)')) ?></label>
                    <input id="reference" name="reference" maxlength="100" value="<?= e($old['reference'] ?? '') ?>" placeholder="p.sh. Paradhënie, nr. transaksioni">
                    <?= field_error($errors, 'reference') ?>
                </div>
                <button class="button" type="submit"><?= e(tr('Regjistro pagesën')) ?></button>
            </form>
        </section>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($isStaff): ?>
<section class="panel stay-event-panel">
    <h2><?= e(tr('Regjistri i qëndrimit')) ?></h2>
    <?php if ($stayEvents === []): ?>
        <p class="muted"><?= e(tr('Nuk ka hyrje ose dalje të regjistruara.')) ?></p>
    <?php else: ?>
        <div class="table-wrap"><table class="responsive-table"><thead><tr><th><?= e(tr('Veprimi')) ?></th><th><?= e(tr('Dhoma')) ?></th><th><?= e(tr('Koha')) ?></th><th><?= e(tr('Punonjësi')) ?></th><th><?= e(tr('Shënime')) ?></th><th><?= e(tr('Llogaria në momentin e largimit')) ?></th></tr></thead><tbody>
        <?php foreach ($stayEvents as $stayEvent): ?>
            <tr>
                <td><?= e(tr($stayEvent['event_type'] === 'check_in' ? 'Check-in' : 'Check-out')) ?></td>
                <td><?= e($stayEvent['room_number']) ?></td>
                <td><?= e(date_al($stayEvent['occurred_at'], true)) ?></td>
                <td><?= e($stayEvent['actor_name'] ?? '—') ?></td>
                <td><?php if ($stayEvent['special_requests']): ?><strong><?= e(tr('Kërkesat e veçanta')) ?>:</strong> <?= nl2br(e($stayEvent['special_requests'])) ?><br><?php endif; ?><?php if ($stayEvent['room_condition']): ?><strong><?= e(tr('Gjendja e dhomës')) ?>:</strong> <?= nl2br(e($stayEvent['room_condition'])) ?><?php endif; ?></td>
                <td><?= e(money($stayEvent['invoice_total'])) ?> / <?= e(money($stayEvent['paid_total'])) ?> / <?= e(money($stayEvent['balance_due'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php if ($canGuestReview): ?>
<section class="panel review-submit-panel">
    <h2>Si ishte qëndrimi juaj?</h2><p class="muted"><?= e(tr('Vlerësimi publikohet vetëm pasi të miratohet nga administratori.')) ?></p>
    <form method="post" action="/reservations/<?= e($id) ?>/review" class="form-grid">
        <?= csrf_field() ?>
        <div><label for="review-rating"><?= e(tr('Nota')) ?></label><select id="review-rating" name="rating" required><option value=""><?= e(tr('Zgjidhni notën')) ?></option><?php for ($rating = 5; $rating >= 1; $rating--): ?><option value="<?= $rating ?>"><?= $rating ?> / 5</option><?php endfor; ?></select></div>
        <div class="form-grid__wide"><label for="review-comment"><?= e(tr('Komenti')) ?></label><textarea id="review-comment" name="comment" minlength="10" maxlength="1200" rows="4" required></textarea></div>
        <button class="button" type="submit"><?= e(tr('Dërgo vlerësimin')) ?></button>
    </form>
</section>
<?php endif; ?>
<?php if($isGuest&&in_array($reservation['status'],[ReservationStatus::Confirmed->value,ReservationStatus::CheckedIn->value],true)&&$parkingRequests===[]): ?><section class="panel"><h2><?= e(tr('Tarifat e parkingut')) ?></h2><p class="muted">Tarifat për njësi (<?= e($parkingRates['rate_unit']??'free') ?>): Standard <?= e(number_format((float)($parkingRates['standard_rate']??0),2)) ?> · Familjar <?= e(number_format((float)($parkingRates['family_rate']??0),2)) ?> · Elektrik <?= e(number_format((float)($parkingRates['electric_rate']??0),2)) ?> · Qasje e posaçme <?= e(number_format((float)($parkingRates['accessible_rate']??0),2)) ?> · VIP <?= e(number_format((float)($parkingRates['vip_rate']??0),2)) ?>. Recepsioni konfirmon totalin para se të caktojë vendin.</p></section><?php endif ?>
<?php if (\HotelHub\Enums\RolePermissions::allows($user['role'], 'guest_experience.preparation.view')): ?>
    <section class="panel">
        <h2><?= e(tr('Përgatitja dhe shenja VIP')) ?></h2>
        <?php if (\HotelHub\Enums\RolePermissions::allows($user['role'], 'guest_experience.manage')): ?>
            <p>
                <?= e(tr((int) ($reservation['is_vip'] ?? 0) === 1
                    ? 'Rezervimi është shënuar VIP.'
                    : ((int) ($reservation['vip_status'] ?? 0) === 1 ? 'Profili i mysafirit është VIP.' : 'Nuk është shënuar VIP.'))) ?>
            </p>
            <form method="post" action="/reservations/<?= (int) $reservation['id'] ?>/vip" class="inline-form">
                <?= csrf_field() ?>
                <select name="is_vip">
                    <option value="1" <?= (int) ($reservation['is_vip'] ?? 0) === 1 ? 'selected' : '' ?>><?= e(tr('Shëno VIP për këtë rezervim')) ?></option>
                    <option value="0" <?= (int) ($reservation['is_vip'] ?? 0) === 0 ? 'selected' : '' ?>><?= e(tr('Hiq shenjën e rezervimit')) ?></option>
                </select>
                <input name="vip_reason" maxlength="250" value="<?= e($reservation['vip_reason'] ?? '') ?>" placeholder="<?= e(tr('Kategoria/arsyeja')) ?>">
                <button class="button button--secondary"><?= e(tr('Ruaj')) ?></button>
            </form>
        <?php endif ?>
        <a class="button button--light" href="/reservations/<?= (int) $reservation['id'] ?>/preparation"><?= e(tr('Hap listën e përgatitjes')) ?></a>
    </section>
<?php endif ?>

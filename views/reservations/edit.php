<?php
/** @var array<string,mixed> $reservation */
/** @var list<array<string,mixed>> $rooms */
/** @var array<string,mixed> $old */
/** @var array<string,string> $errors */

use HotelHub\Core\helpers;

$id = (int) $reservation['id'];
$values = array_merge([
    'room_id' => $reservation['room_id'],
    'check_in' => $reservation['check_in'],
    'check_out' => $reservation['check_out'],
    'adults' => $reservation['adults'],
    'children' => $reservation['children'],
    'notes' => $reservation['notes'] ?? '',
], $old);
?>
<section class="page-heading page-heading--split">
    <div>
        <p class="eyebrow">Rezervimi <?= e($reservation['code']) ?></p>
        <h1>Ndrysho rezervimin</h1>
    </div>
    <a class="link-button" href="/reservations/<?= e($id) ?>">← Kthehu te rezervimi</a>
</section>

<?php if ($conflict): ?>
    <div class="flash flash--error" role="alert"><?= e($conflict) ?></div>
<?php endif; ?>

<section class="panel">
    <form method="post" action="/reservations/<?= e($id) ?>/edit" class="form-grid" data-submit-once>
        <?= csrf_field() ?>
        <div>
            <label for="room_id">Dhoma</label>
            <select id="room_id" name="room_id" required <?= isset($errors['room_id']) ? 'aria-invalid="true"' : '' ?>>
                <option value="">Zgjidhni dhomën</option>
                <?php foreach ($rooms as $room): ?>
                    <?php if (!in_array($room['status'], ['maintenance'], true)): ?>
                        <option value="<?= e($room['id']) ?>" <?= (string) $values['room_id'] === (string) $room['id'] ? 'selected' : '' ?>>
                            <?= e($room['number']) ?> · <?= e($room['room_type_name']) ?> (deri në <?= e($room['capacity']) ?> persona)
                        </option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'room_id') ?>
        </div>
        <div>
            <label for="check_in">Mbërritja</label>
            <input id="check_in" name="check_in" type="date" min="<?= e($today) ?>" value="<?= e($values['check_in']) ?>" required <?= isset($errors['check_in']) ? 'aria-invalid="true"' : '' ?>>
            <?= field_error($errors, 'check_in') ?>
        </div>
        <div>
            <label for="check_out">Largimi</label>
            <input id="check_out" name="check_out" type="date" min="<?= e($today) ?>" value="<?= e($values['check_out']) ?>" required <?= isset($errors['check_out']) ? 'aria-invalid="true"' : '' ?>>
            <?= field_error($errors, 'check_out') ?>
        </div>
        <div>
            <label for="adults">Të rritur</label>
            <input id="adults" name="adults" type="number" min="1" max="6" value="<?= e($values['adults']) ?>" required <?= isset($errors['adults']) ? 'aria-invalid="true"' : '' ?>>
            <?= field_error($errors, 'adults') ?>
        </div>
        <div>
            <label for="children">Fëmijë</label>
            <input id="children" name="children" type="number" min="0" max="5" value="<?= e($values['children']) ?>" required <?= isset($errors['children']) ? 'aria-invalid="true"' : '' ?>>
            <?= field_error($errors, 'children') ?>
        </div>
        <div class="form-grid__full">
            <label for="notes">Shënime</label>
            <textarea id="notes" name="notes" maxlength="1000" rows="4" <?= isset($errors['notes']) ? 'aria-invalid="true"' : '' ?>><?= e($values['notes']) ?></textarea>
            <?= field_error($errors, 'notes') ?>
        </div>
        <div class="form-grid__full form-actions">
            <button class="button" type="submit">Ruaj ndryshimet</button>
            <a class="button button--light" href="/reservations/<?= e($id) ?>">Anulo</a>
        </div>
    </form>
</section>

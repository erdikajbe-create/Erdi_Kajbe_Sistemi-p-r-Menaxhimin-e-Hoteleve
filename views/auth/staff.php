<?php
/**
 * @var string $title
 * @var array<int, array<string, mixed>> $staff
 * @var array<string, string> $errors
 * @var array<string, string|list<string>> $old
 */
?><section class="page-heading">
    <p class="eyebrow"><?= e(tr('Administrimi')) ?></p>
    <h1><?= e(tr('Menaxhimi i stafit')) ?></h1>
</section>
<section class="panel">
    <h2><?= e(tr('Krijo llogari stafi')) ?></h2>
    <form method="post" action="/admin/staff" class="form-grid">
        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
        <div>
            <label for="name"><?= e(tr('Emri i plotë')) ?></label>
            <input id="name" name="name" maxlength="100" required value="<?= e($old['name'] ?? '') ?>">
            <?php if (isset($errors['name'])): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?>
        </div>
        <div>
            <label for="email"><?= e(tr('Email')) ?></label>
            <input id="email" name="email" type="email" maxlength="150" required value="<?= e($old['email'] ?? '') ?>">
            <?php if (isset($errors['email'])): ?><small class="field-error"><?= e($errors['email']) ?></small><?php endif; ?>
        </div>
        <div>
            <label for="role"><?= e(tr('Roli')) ?></label>
            <select id="role" name="role" required>
                <option value=""><?= e(tr('Zgjidh rolin')) ?></option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= e($role->value) ?>" <?= ($old['role'] ?? '') === $role->value ? 'selected' : '' ?>><?= e(tr($role->label())) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['role'])): ?><small class="field-error"><?= e($errors['role']) ?></small><?php endif; ?>
        </div>
        <div>
            <label for="password"><?= e(tr('Fjalëkalimi (të paktën 8 karaktere)')) ?></label>
            <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password">
            <?php if (isset($errors['password'])): ?><small class="field-error"><?= e($errors['password']) ?></small><?php endif; ?>
        </div>
        <div>
            <label for="password_confirmation"><?= e(tr('Përsërit fjalëkalimin')) ?></label>
            <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" required>
            <?php if (isset($errors['password_confirmation'])): ?>
                <small class="field-error"><?= e($errors['password_confirmation']) ?></small>
            <?php endif; ?>
        </div>
        <button class="button" type="submit"><?= e(tr('Krijo llogarinë')) ?></button>
    </form>
</section>
<section class="panel">
    <h2><?= e(tr('Llogaritë e stafit')) ?></h2>
    <?php foreach ($staff as $member): ?>
        <details class="staff-editor">
            <summary><?= e($member['name']) ?> · <?= e(tr(\HotelHub\Enums\UserRole::from($member['role'])->label())) ?>
                · <?= e(tr($member['is_active'] ? 'Aktive' : 'Joaktive')) ?></summary>
            <?php if ($member['role'] === 'admin'): ?>
                <p><?= e($member['email']) ?></p>
            <?php else: ?>
                <form class="form-grid" method="post" action="/admin/staff/<?= e($member['id']) ?>">
                    <?= csrf_field() ?>
                    <label><?= e(tr('Emri i plotë')) ?><input name="name" required maxlength="100" value="<?= e($member['name']) ?>"></label>
                    <label><?= e(tr('Email')) ?><input type="email" name="email" required maxlength="150" value="<?= e($member['email']) ?>"></label>
                    <label><?= e(tr('Telefoni')) ?><input name="phone" maxlength="30" value="<?= e($member['phone'] ?? '') ?>"></label>
                    <label><?= e(tr('Roli')) ?><select name="role">
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= e($role->value) ?>" <?= $role->value === $member['role'] ? 'selected' : '' ?>><?= e(tr($role->label())) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label><?= e(tr('Statusi')) ?><select name="active">
                        <option value="1" <?= $member['is_active'] ? 'selected' : '' ?>><?= e(tr('Aktive')) ?></option>
                        <option value="0" <?= !$member['is_active'] ? 'selected' : '' ?>><?= e(tr('Joaktive')) ?></option>
                    </select></label>
                    <button class="button"><?= e(tr('Ruaj dhe mbyll sesionet')) ?></button>
                </form>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
</section>

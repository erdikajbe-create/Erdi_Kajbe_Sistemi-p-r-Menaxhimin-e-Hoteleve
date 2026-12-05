<?php
/**
 * @var string $title
 * @var string|null $error
 * @var array<string, string|list<string>> $old
 * @var string $selectedRole
 * @var list<\HotelHub\Enums\UserRole> $roles
 */
?><section class="form-card">
    <p class="eyebrow">Llogaria juaj</p>
    <h1>Hyr në Hotel Erdi</h1>
    <p class="muted">Zgjidh rolin e llogarisë tënde. Hyrja verifikohet me kredencialet dhe rolin e ruajtur në sistem.</p>
    <?php if ($error !== null): ?>
        <p class="form-error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login">
        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
        <label for="role">Hyr si</label>
        <select id="role" name="role" required>
            <option value="">Zgjidh rolin</option>
            <?php foreach ($roles as $role): ?>
                <option value="<?= e($role->value) ?>" <?= $selectedRole === $role->value ? 'selected' : '' ?>><?= e($role->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="email">Email</label>
        <input id="email" name="email" type="email" maxlength="150" required autocomplete="email"
            value="<?= e($old['email'] ?? '') ?>">
        <label for="password">Fjalëkalimi</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <button class="button" type="submit">Hyr</button>
    </form>
    <p>Nuk ke llogari? <a href="/register">Regjistrohu si mysafir</a>.</p>
</section>
</div>

<?php
/**
 * @var string $title
 * @var string|null $error
 * @var array<string, string|list<string>> $old
 * @var string $selectedRole
 * @var list<\HotelHub\Enums\UserRole> $roles
 */
$isEnglish = \HotelHub\Core\Locale::current() === 'en';
$roleCopy = $isEnglish ? [
    'admin' => ['Administrator', 'Full hotel management: rooms, staff, settings, and reports.'],
    'receptionist' => ['Receptionist', 'Reservations, guest arrivals and departures, requests, and front-desk payments.'],
    'guest' => ['Guest', 'Book stays, view your reservations and invoices, and manage your account.'],
    'housekeeping' => ['Housekeeping', 'Rooms to clean, room readiness, and your assigned staff tasks.'],
    'maintenance' => ['Maintenance', 'Assigned repair issues, priorities, deadlines, and task updates.'],
    'finance' => ['Finance', 'Payments, balances, invoices, and financial reports.'],
] : [
    'admin' => ['Administrator', 'Menaxhim i hotelit: dhomat, stafi, konfigurimi dhe raportet.'],
    'receptionist' => ['Recepsionist', 'Rezervimet, mbërritjet dhe largimet, kërkesat dhe pagesat në recepsion.'],
    'guest' => ['Mysafir', 'Rezervo qëndrime, shiko rezervimet e faturat dhe menaxho llogarinë.'],
    'housekeeping' => ['Pastrimi', 'Dhomat për pastrim, gatishmëria e dhomave dhe detyrat e caktuara.'],
    'maintenance' => ['Mirëmbajtja', 'Defektet dhe riparimet e caktuara, prioritetet, afatet dhe përditësimi i detyrave.'],
    'finance' => ['Financa', 'Pagesat, bilancet, faturat dhe raportet financiare.'],
];
?><section class="form-card">
    <p class="eyebrow"><?= $isEnglish ? 'YOUR ACCOUNT' : 'LLOGARIA JUAJ' ?></p>
    <h1><?= $isEnglish ? 'Sign in to Hotel Erdi' : 'Hyr në Hotel Erdi' ?></h1>
    <p class="muted"><?= $isEnglish ? 'Choose your role to see the work area that opens after sign in. Your account role is verified by the system.' : 'Zgjidh rolin për të parë hapësirën e punës që hapet pas hyrjes. Sistemi verifikon rolin e llogarisë.' ?></p>
    <?php if ($error !== null): ?>
        <p class="form-error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login">
        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
        <fieldset class="login-role-picker">
            <legend><?= $isEnglish ? 'Sign in as' : 'Hyr si' ?></legend>
            <div class="login-role-grid">
                <?php foreach ($roles as $role): $copy = $roleCopy[$role->value] ?? [$role->label(), '']; ?>
                    <label class="login-role-card">
                        <input type="radio" name="role" value="<?= e($role->value) ?>" <?= $selectedRole === $role->value ? 'checked' : '' ?> required>
                        <span class="login-role-card__body"><strong><?= e($copy[0]) ?></strong><small><?= e($copy[1]) ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <label for="email"><?= $isEnglish ? 'Email' : 'Email' ?></label>
        <input id="email" name="email" type="email" maxlength="150" required autocomplete="email"
            value="<?= e($old['email'] ?? '') ?>">
        <label for="password"><?= $isEnglish ? 'Password' : 'Fjalëkalimi' ?></label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <button class="button" type="submit"><?= $isEnglish ? 'Sign in' : 'Hyr' ?></button>
    </form>
    <p><?= $isEnglish ? 'Staff accounts are created by an administrator. A guest account can be created here:' : 'Llogaritë e stafit i krijon administratori. Mysafiri mund të regjistrohet këtu:' ?> <a href="/register"><?= $isEnglish ? 'Register as a guest' : 'Regjistrohu si mysafir' ?></a>.</p>
</section>
</div>

<?php
/**
 * @var string $title
 * @var string|null $error
 * @var array<string, string|list<string>> $old
 */
$isEnglish = \HotelHub\Core\Locale::current() === 'en';
?><section class="form-card" data-fx="fade-up">
    <p class="eyebrow"><?= $isEnglish ? 'YOUR ACCOUNT' : 'LLOGARIA JUAJ' ?></p>
    <h1><?= $isEnglish ? 'Sign in to Hotel Erdi' : 'Hyr në Hotel Erdi' ?></h1>
    <p class="muted"><?= $isEnglish ? 'Enter your email and password. HotelHub identifies your role from your account and opens your work area.' : 'Shkruaj emailin dhe fjalëkalimin. HotelHub e njeh rolin nga llogaria dhe hap faqen e punës përkatëse.' ?></p>
    <?php if ($error !== null): ?>
        <p class="form-error" role="alert"><?= e(tr($error)) ?></p>
    <?php endif; ?>
    <form method="post" action="/login">
        <input type="hidden" name="_csrf" value="<?= e(\HotelHub\Core\Csrf::token()) ?>">
        <label for="email"><?= $isEnglish ? 'Email' : 'Email' ?></label>
        <input id="email" name="email" type="email" maxlength="150" required autocomplete="email"
            value="<?= e($old['email'] ?? '') ?>">
        <label for="password"><?= $isEnglish ? 'Password' : 'Fjalëkalimi' ?></label>
        <div class="password-field">
            <input id="password" name="password" type="password" required autocomplete="current-password">
            <button class="password-toggle" type="button" data-password-toggle="password" aria-label="Shfaq fjalëkalimin" title="Shfaq fjalëkalimin">◉</button>
        </div>
        <button class="button" type="submit"><?= $isEnglish ? 'Sign in' : 'Hyr' ?></button>
    </form>
    <p><?= $isEnglish ? 'Staff accounts are created by an administrator. A guest account can be created here:' : 'Llogaritë e stafit i krijon administratori. Mysafiri mund të regjistrohet këtu:' ?> <a href="/register"><?= $isEnglish ? 'Register as a guest' : 'Regjistrohu si mysafir' ?></a>.</p>
</section>
</div>

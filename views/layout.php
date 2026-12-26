<?php
ob_start();
/**
 * @var string $title
 * @var string $content
 */
$currentUser = \HotelHub\Core\Auth::user();
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$pageKey = trim($currentPath, '/') ?: 'home';
$isStaffApp = $currentUser !== null
    && in_array($currentUser['role'], ['admin', 'receptionist', 'housekeeping', 'maintenance', 'finance'], true)
    && $currentPath !== '/'
    && !in_array($currentPath, ['/login', '/register'], true);
$staffLinks = match ($currentUser['role'] ?? '') {
    'admin' => [
        ['/dashboard', 'Dashboard', '▦'],
        ['/reservations', 'Rezervimet e dhomave', '▤'],
        ['/rooms', 'Dhomat', '▱'],
        ['/operations', 'Pastrimi dhe mirëmbajtja', '⚒'],
        ['/admin/room-types', 'Llojet e dhomave', '◇'],
        ['/admin/services', 'Shërbimet', '✧'],
        ['/admin/promotions', 'Ofertat speciale', '％'],
        ['/admin/pricing', 'Rregullat e çmimeve', '€'],
        ['/admin/vouchers', 'Kuponët dhuratë', '▧'],
        ['/admin/waitlist', 'Lista e pritjes', '…'],
        ['/incidents', 'Ankesat dhe incidentet', '!'],
        ['/requests', 'Kërkesat e mysafirëve', '✉'],
        ['/operations/inventory', 'Inventari dhe sendet', '▤'],
        ['/operations/facilities', 'Parking dhe transport', '▣'],
        ['/operations/appointments', 'Terminet', '◷'],
        ['/admin/events#bookings', 'Rezervimet e sallave', '◆'],
        ['/utilities', 'Energjia dhe uji', '♨'],
        ['/stock', 'Furnizimet dhe stoku', '▤'],
        ['/map', 'Harta e hotelit', '⌖'],
        ['/admin/staff', 'Stafi', '♙'],
        ['/staff/schedule', 'Orari i stafit', '◷'],
        ['/operations/guest-experience', 'VIP dhe përgatitja', '☆'],
        ['/admin/reports', 'Raportet', '▥'],
        ['/admin/audit-logs', 'Audit log', '≡'],
        ['/admin/reviews', 'Vlerësimet', '☆'],
    ],
    'receptionist' => [
        ['/dashboard', 'Dashboard', '▦'],
        ['/incidents', 'Ankesat dhe incidentet', '!'],
        ['/requests', 'Kërkesat e mysafirëve', '✉'],
        ['/operations/inventory', 'Inventari dhe sendet', '▤'],
        ['/operations/facilities', 'Parking dhe transport', '▣'],
        ['/operations/appointments', 'Terminet', '◷'],
        ['/admin/events#bookings', 'Rezervimet e sallave', '◆'],
        ['/reservations', 'Rezervimet e dhomave', '▤'],
        ['/rooms', 'Dhomat', '▱'],
        ['/operations', 'Pastrimi dhe mirëmbajtja', '⚒'],
        ['/utilities', 'Energjia dhe uji', '♨'],
        ['/stock', 'Furnizimet dhe stoku', '▤'],
        ['/staff/schedule', 'Orari i stafit', '◷'],
        ['/operations/guest-experience', 'VIP dhe përgatitja', '☆'],
    ],
    'housekeeping' => [
        ['/operations', 'Pastrimi dhe mirëmbajtja', '⚒'],
        ['/operations/inventory', 'Inventari dhe sendet', '▤'],
        ['/utilities', 'Energjia dhe uji', '♨'],
        ['/stock', 'Furnizimet dhe stoku', '▤'],
        ['/staff/schedule', 'Orari im', '◷'],
        ['/operations/guest-experience', 'Përgatitja e mysafirëve', '☆'],
    ],
    'maintenance' => [
        ['/operations', 'Pastrimi dhe mirëmbajtja', '⚒'],
        ['/operations/inventory', 'Inventari dhe sendet', '▤'],
        ['/utilities', 'Energjia dhe uji', '♨'],
        ['/stock', 'Furnizimet dhe stoku', '▤'],
        ['/staff/schedule', 'Orari im', '◷'],
    ],
    'finance' => [
        ['/reservations', 'Pagesat', '▤'],
        ['/admin/reports', 'Raportet financiare', '▥'],
        ['/admin/reports/events', 'Raportet e eventeve', '◆'],
        ['/admin/events', 'Rezervimet e sallave', '▱'],
        ['/utilities', 'Energjia dhe uji', '♨'],
        ['/stock', 'Furnizimet dhe stoku', '▤'],
    ],
    default => [],
};
$isNavActive = static function (string $href) use ($currentPath, $currentUser): bool {
    $path = parse_url($href, PHP_URL_PATH) ?: '/';
    if ($path === '/admin/reports' && $currentPath === '/admin/reports/events' && ($currentUser['role'] ?? '') === 'finance') return false;
    return $currentPath === $path || ($path !== '/' && str_starts_with($currentPath, $path . '/'));
};
?>
<!doctype html>
<html lang="<?= e(\HotelHub\Core\Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(\HotelHub\Core\Csrf::token()) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
    <title><?= e(tr($title)) ?> · Hotel Erdi</title>
    <link rel="stylesheet" href="/css/style.css?v=<?= (int) filemtime(__DIR__ . '/../public/css/style.css') ?>">
    <?php if (!$isStaffApp): ?><link rel="stylesheet" href="/css/luxe.css?v=<?= (int) filemtime(__DIR__ . '/../public/css/luxe.css') ?>"><?php endif; ?>
    <link rel="stylesheet" href="/css/theme.css?v=<?= (int) filemtime(__DIR__ . '/../public/css/theme.css') ?>">
    <?php if (!$isStaffApp): ?><link rel="stylesheet" href="/css/scroll-fx.css?v=<?= (int) filemtime(__DIR__ . '/../public/css/scroll-fx.css') ?>"><?php endif; ?>
    <?php if (in_array($currentPath, ['/', '/map'], true)): ?><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous"><link rel="stylesheet" href="/css/hotel-location.css?v=<?= (int) filemtime(__DIR__ . '/../public/css/hotel-location.css') ?>"><?php endif; ?>
    <?php if (!$isStaffApp && $currentPath === '/'): ?><link rel="stylesheet" href="/css/room-picker.css?v=<?= (int) filemtime(__DIR__ . '/../public/css/room-picker.css') ?>"><?php endif; ?>
    <link rel="stylesheet" href="/css/mobile.css?v=<?= (int) filemtime(__DIR__ . '/../public/css/mobile.css') ?>">
</head>
<body class="page-<?= e(preg_replace('/[^a-z0-9-]/i', '-', $pageKey)) ?><?= $isStaffApp ? ' page--staff-app' : '' ?>">
<?php if ($isStaffApp): ?>
    <div class="staff-shell">
        <aside class="staff-sidebar" aria-label="Navigimi i stafit">
            <a class="brand brand--staff" href="<?= e(\HotelHub\Core\Auth::homeFor($currentUser['role'])) ?>" aria-label="Hotel Erdi">
                <span class="brand__mark" aria-hidden="true">E</span><span class="brand__copy"><strong>Hotel Erdi</strong><small>LUXURY STAY</small></span>
            </a>
            <p class="staff-nav-label">MENUJA KRYESORE</p>
            <nav class="staff-nav">
                <?php foreach ($staffLinks as [$href, $label, $icon]): ?>
                    <a href="<?= e($href) ?>" class="<?= $isNavActive($href) ? 'is-active' : '' ?>" <?= $isNavActive($href) ? 'aria-current="page"' : '' ?>><span class="staff-nav__icon" aria-hidden="true"><?= e($icon) ?></span><?= e(tr($label)) ?></a>
                <?php endforeach; ?>
            </nav>
            <div class="staff-sidebar__bottom">
                <a href="/availability"><span class="staff-nav__icon" aria-hidden="true">⌕</span>Disponueshmëria</a>
                <div class="staff-profile"><span class="staff-avatar"><?= e(mb_strtoupper(mb_substr($currentUser['name'], 0, 1))) ?></span><span><strong><?= e($currentUser['name']) ?></strong><small><?= e(\HotelHub\Enums\UserRole::from($currentUser['role'])->label()) ?></small></span></div>
                <form method="post" action="/logout" class="staff-logout"><?= csrf_field() ?><button type="submit"><span class="staff-nav__icon" aria-hidden="true">↪</span>Dil nga llogaria</button></form>
            </div>
        </aside>
        <div class="staff-workspace">
            <header class="staff-topbar"><div class="staff-topbar__mobile-brand"><span class="brand__mark" aria-hidden="true">E</span><strong>Hotel Erdi</strong></div><p><?= e(tr($title)) ?></p><form method="post" action="/language" class="locale-switcher"><?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI'] ?? '/dashboard') ?>"><label class="sr-only" for="locale-choice">Language</label><select id="locale-choice" name="locale" onchange="this.form.submit()"><option value="sq" <?= \HotelHub\Core\Locale::current() === 'sq' ? 'selected' : '' ?>>SQ</option><option value="en" <?= \HotelHub\Core\Locale::current() === 'en' ? 'selected' : '' ?>>EN</option></select></form><div class="staff-topbar__user"><span class="staff-avatar"><?= e(mb_strtoupper(mb_substr($currentUser['name'], 0, 1))) ?></span><span><?= e($currentUser['name']) ?></span><span class="staff-topbar__role"><?= e(\HotelHub\Enums\UserRole::from($currentUser['role'])->label()) ?></span></div></header>
            <main class="staff-main" id="main-content">
                <?php foreach (\HotelHub\Core\Flash::consumeAll() as $flash): ?><div class="flash flash--<?= e($flash['type']) ?>" role="status"><?= e(tr($flash['message'])) ?></div><?php endforeach; ?>
                <?= $content ?>
                <footer class="staff-footer">Hotel Erdi <span>·</span> Menaxhimi i hotelit <span>·</span> <?= date('Y') ?></footer>
            </main>
        </div>
    </div>
<?php else: ?>
    <header class="site-header<?= $currentPath === '/' ? ' site-header--home' : '' ?>">
        <a class="brand" href="/" aria-label="Hotel Erdi — faqja kryesore"><span class="brand__mark" aria-hidden="true">E</span><span class="brand__copy"><strong>Hotel Erdi</strong><small>LUXURY STAY</small></span></a>
        <nav class="site-nav" aria-label="Navigimi kryesor">
            <?php if ($currentPath === '/'): ?>
                <a href="#home"><?= e(tr('Kryefaqja')) ?></a><a href="#rooms"><?= e(tr('Dhomat')) ?></a><a href="#services"><?= e(tr('Shërbimet')) ?></a><a href="#gallery"><?= e(tr('Galeria')) ?></a><a href="#faq"><?= e(tr('Pyetje')) ?></a><a href="#about"><?= e(tr('Rreth nesh')) ?></a><a href="#contact"><?= e(tr('Kontakt')) ?></a>
            <?php else: ?>
                <a href="/"><?= e(tr('Kryefaqja')) ?></a><a href="/room-types" <?= $currentPath === '/room-types' || str_starts_with($currentPath, '/room-types/') ? 'aria-current="page"' : '' ?>><?= e(tr('Dhomat')) ?></a><a href="/availability" <?= $currentPath === '/availability' ? 'aria-current="page"' : '' ?>><?= e(tr('Disponueshmëria')) ?></a><a href="/map">Harta e hotelit</a>
            <?php endif; ?>
            <?php if ($currentUser !== null && $currentUser['role'] === 'guest'): ?>
                <a href="/account"><?= e(tr('Llogaria ime')) ?></a><a href="/incidents"><?= e(tr('Ankesat e mia')) ?></a><span class="nav-user"><?= e($currentUser['name']) ?></span><form method="post" action="/logout" class="inline-form"><?= csrf_field() ?><button class="link-button" type="submit"><?= e(tr('Dil')) ?></button></form>
            <?php endif; ?>
            <a class="button button--outline" href="/login" aria-label="Hyr dhe zgjidh rolin e llogarisë"><?= e(tr('Hyr')) ?></a>
            <?php if ($currentUser === null): ?><a class="button button--outline" href="/book"><?= e(tr('Rezervo tani')) ?> <span aria-hidden="true">→</span></a><?php endif; ?>
            <form method="post" action="/language" class="locale-switcher"><?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>"><label class="sr-only" for="public-locale">Language</label><select id="public-locale" name="locale" aria-label="Language" onchange="this.form.submit()"><option value="sq" <?= \HotelHub\Core\Locale::current() === 'sq' ? 'selected' : '' ?>>SQ</option><option value="en" <?= \HotelHub\Core\Locale::current() === 'en' ? 'selected' : '' ?>>EN</option></select></form>
        </nav>
    </header>
    <main class="container<?= $currentPath === '/' ? ' container--home' : '' ?>" id="main-content">
        <?php foreach (\HotelHub\Core\Flash::consumeAll() as $flash): ?><div class="flash flash--<?= e($flash['type']) ?>" role="status"><?= e(tr($flash['message'])) ?></div><?php endforeach; ?>
        <?= $content ?>
    </main>
    <?php if ($currentPath === '/' ): ?>
        <?php $mapCompact = true; require __DIR__ . '/partials/hotel-location.php'; unset($mapCompact); ?>
        <footer class="bluejay-footer" id="contact" data-reveal><div class="bluejay-footer__main"><div><a class="brand" href="/"><span class="brand__mark" aria-hidden="true">E</span><span class="brand__copy"><strong>Hotel Erdi</strong><small>LUXURY STAY</small></span></a><p>Elegancë, rehati dhe mikpritje me zemër.</p></div><div><h2>Na kontaktoni</h2><p><a href="tel:+38345957115">045 957 115</a><br>Rezervime dhe informata</p></div><div><h2>Orari</h2><p>Recepsioni · 24 orë<br>Çdo ditë të javës</p></div><div><h2>Lidhje të shpejta</h2><a href="/availability">Disponueshmëria</a><a href="/login">Hyr në llogari</a></div></div><small>© <?= date('Y') ?> Hotel Erdi · Menaxhim nga Hotel Erdi</small>
        </footer>
        </footer>
    <?php else: ?><footer class="site-footer"><p>Hotel Erdi <span>·</span> Sistem për menaxhimin e hotelit</p></footer><?php endif; ?>
<?php endif; ?>
<?php if ($currentPath === '/'): ?><script src="/js/home.js" defer></script><?php endif; ?>
<?php if (in_array($currentPath, ['/', '/map'], true)): ?><script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous" defer></script><script src="/js/hotel-location.js?v=<?= (int) filemtime(__DIR__ . '/../public/js/hotel-location.js') ?>" defer></script><?php endif; ?>
<?php if ($currentPath === '/' && !$isStaffApp): ?><script src="/js/room-picker.js?v=<?= (int) filemtime(__DIR__ . '/../public/js/room-picker.js') ?>" defer></script><?php endif; ?>
<?php foreach (($scripts ?? []) as $script): ?><script src="<?= e($script) ?>" defer></script><?php endforeach; ?>
<?php if (!$isStaffApp): ?><script src="/js/scroll-fx.js?v=<?= (int) filemtime(__DIR__ . '/../public/js/scroll-fx.js') ?>" defer></script><?php endif; ?>
<aside class="hotel-assistant" data-hotel-assistant>
    <section id="hotel-assistant-panel" class="hotel-assistant__panel" data-assistant-panel aria-label="Asistenti virtual i Hotel Erdi" hidden>
        <header class="hotel-assistant__header"><span class="hotel-assistant__avatar" aria-hidden="true">E</span><div><strong>Asistenti Hotel Erdi</strong><small><span></span> Këtu për t’ju ndihmuar</small></div><button type="button" data-assistant-reset aria-label="Fillo bisedë të re" title="Bisedë e re">↻</button><button type="button" data-assistant-close aria-label="Mbyll asistentin">×</button></header>
        <div class="hotel-assistant__messages" data-assistant-messages role="log" aria-live="polite" aria-relevant="additions text"><div class="hotel-assistant__bubble hotel-assistant__bubble--assistant">Përshëndetje! Jam asistenti i Hotel Erdi. Mund t’ju ndihmoj me dhomat, datat, çmimet dhe shërbimet.</div></div>
        <div class="hotel-assistant__suggestions" data-assistant-suggestions><button type="button">Çfarë shërbimesh ofron hoteli?</button><button type="button">Cilat dhoma janë më të përshtatshme për familje?</button><button type="button">Sa kushton dhoma VIP?</button><button type="button">Dua të krahasoj dhomat dhe çmimet</button><button type="button">Kontrollo disponueshmërinë për datat e mia</button><button type="button">Cilat janë oraret e check-in dhe check-out?</button><button type="button">A keni parking ose transport?</button><button type="button">Dua të organizoj një event</button><button type="button">Ku e gjej faturën time?</button><button type="button">Si funksionon anulimi?</button></div>
        <form class="hotel-assistant__form" data-assistant-form><label class="sr-only" for="assistant-message">Mesazhi juaj</label><textarea id="assistant-message" name="message" rows="1" maxlength="1500" placeholder="Shkruani mesazhin…" required></textarea><button type="submit" aria-label="Dërgo mesazhin" data-assistant-send>↑</button></form>
    </section>
    <button class="hotel-assistant__launcher" type="button" data-assistant-open aria-expanded="false" aria-controls="hotel-assistant-panel"><span aria-hidden="true">✦</span><span>Asistent AI</span></button>
</aside>
<script src="/js/assistant.js" defer></script>
<script src="/js/ui-effects.js?v=<?= (int) filemtime(__DIR__ . '/../public/js/ui-effects.js') ?>" defer></script>
<script src="/js/forms.js?v=<?= (int) filemtime(__DIR__ . '/../public/js/forms.js') ?>" defer></script>
</body>
</html>
<?php echo \HotelHub\Core\Locale::translateMarkup((string) ob_get_clean()); ?>

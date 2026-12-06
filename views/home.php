<?php
/**
 * @var array{id: int, name: string, email: string, role: string}|null $user
 * @var list<array<string, mixed>> $roomTypes
 * @var list<array<string, mixed>> $services
 * @var list<array<string, mixed>> $reviews
 */
$serviceIcons = ['✦', '♨', '◌', '✧', '⌁'];
?>
<section class="luxe-scroll" id="home" data-fx-section="hero">
    <div class="luxe-hero" data-fx-hero>
        <div class="luxe-hero__scene" aria-hidden="true">
            <img class="luxe-hero__exterior" src="/images/hotel-exterior.svg" alt="">
            <img class="luxe-hero__interior" src="/images/rooms/dhomasuite2.jpeg" alt="">
            <span class="luxe-hero__shade"></span>
            <span class="luxe-hero__grain"></span>
        </div>
        <div class="luxe-hero__story">
            <div class="luxe-hero__chapter luxe-hero__chapter--arrival" data-fx="hero-copy">
                <p class="eyebrow">HOTEL ERDI · <?= e(tr('MIKPRITJE ME STIL')) ?></p>
                <h1><?= e(tr('Aty ku koha ngadalëson.')) ?></h1>
                <p><?= e(tr('Një mbrëmje e qetë, një qëndrim që mbetet.')) ?></p>
            </div>
            <div class="luxe-hero__chapter luxe-hero__chapter--stay" data-fx="hero-copy">
                <p class="eyebrow"><?= e(tr('HOTEL ERDI')) ?> · <?= e(tr('PRISHTINË')) ?></p>
                <h2><?= e(tr('Tuajën, sa qëndroni.')) ?></h2>
                <div class="luxe-hero__actions">
                    <a class="button button--gold" href="#rooms"><?= e(tr('Eksploro dhomat')) ?> <span aria-hidden="true">→</span></a>
                    <a class="luxe-text-link" href="#about"><span aria-hidden="true">▶</span> <?= e(tr('Zbulo Hotel Erdi')) ?></a>
                </div>
            </div>
        </div>
        <form class="bluejay-search luxe-search" data-fx-search action="/availability" method="get" aria-label="<?= e(tr('Kërko disponueshmërinë')) ?>">
            <div class="bluejay-search__tabs"><span class="is-active">▱ &nbsp; <?= e(tr('Rezervo qëndrimin')) ?></span><a href="/availability">▦ &nbsp; <?= e(tr('Kontrollo datat')) ?></a></div>
            <div class="bluejay-search__fields">
                <label for="home-check-in"><?= e(tr('Mbërritja')) ?><input id="home-check-in" type="date" name="check_in" min="<?= e(date('Y-m-d')) ?>" required></label>
                <label for="home-check-out"><?= e(tr('Largimi')) ?><input id="home-check-out" type="date" name="check_out" min="<?= e(date('Y-m-d')) ?>" required></label>
                <div class="room-picker-field" data-room-picker-field data-up-to="<?= e(tr('Deri në')) ?>" data-guest-singular="<?= e(tr('mysafir')) ?>" data-guest-plural="<?= e(tr('mysafirë')) ?>" data-from="<?= e(tr('Nga')) ?>" data-night="<?= e(tr('natë')) ?>" data-show-all="<?= e(tr('Shfaq të gjitha llojet')) ?>">
                    <span class="room-picker-field__label" id="home-room-type-label"><?= e(tr('Lloji i dhomës')) ?></span>
                    <select class="room-picker__native" name="room_type_id" aria-labelledby="home-room-type-label" data-room-picker-select>
                        <option value="" data-capacity="1" data-price="" data-image=""><?= e(tr('Çfarëdo dhome')) ?></option>
                        <?php foreach ($roomTypes as $roomType): ?>
                            <?php
                            $pickerRoomName = \HotelHub\Core\Locale::current() === 'en' && trim((string) ($roomType['name_en'] ?? '')) !== ''
                                ? trim((string) $roomType['name_en'])
                                : $roomType['name'];
                            ?>
                            <option value="<?= e($roomType['id']) ?>" data-capacity="<?= e($roomType['capacity']) ?>" data-price="<?= e(money($roomType['base_price'])) ?>" data-image="<?= e(room_type_image_url($roomType['image_path'] ?? null, $roomType['name'] ?? null)) ?>"><?= e($pickerRoomName) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="guests" value="1" data-room-picker-guests>
                    <div class="room-picker" data-room-picker>
                        <button class="room-picker__trigger" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-controls="home-room-type-options" aria-labelledby="home-room-type-label home-room-type-value" data-room-picker-trigger>
                            <span class="room-picker__selected-image" data-room-picker-selected-image aria-hidden="true">✦</span>
                            <span class="room-picker__selected-copy"><span class="room-picker__selected-name" id="home-room-type-value" data-room-picker-name><?= e(tr('Çfarëdo dhome')) ?></span><span class="room-picker__selected-capacity" data-room-picker-capacity><?= e(tr('Shfaq të gjitha llojet')) ?></span></span>
                            <span class="room-picker__chevron" aria-hidden="true"></span>
                        </button>
                        <div class="room-picker__list" id="home-room-type-options" role="listbox" aria-label="<?= e(tr('Lloji i dhomës')) ?>" tabindex="-1" hidden data-room-picker-list></div>
                    </div>
                </div>
            </div>
            <button class="button button--gold" type="submit"><?= e(tr('Kërko disponueshmërinë')) ?> <span aria-hidden="true">→</span></button>
        </form>
        <a class="bluejay-scroll luxe-scroll-cue" data-fx-scroll-cue href="#rooms"><span aria-hidden="true">↓</span> <?= e(tr('Zbrit poshtë')) ?></a>
        <span class="luxe-hero__counter" aria-hidden="true">01 <span></span> 02</span>
    </div>
</section>

<section class="bluejay-trust" data-reveal aria-label="<?= e(tr('Përfitimet e Hotel Erdi')) ?>"><span>✦ <?= e(tr('Mikpritje personale')) ?></span><span>◷ <?= e(tr('Recepsion 24/7')) ?></span><span>✓ <?= e(tr('Rezervim i sigurt')) ?></span><a href="tel:+38345957115">☎ 045 957 115</a></section>

<section class="bluejay-section" id="rooms" data-reveal>
    <div class="bluejay-section__heading">
        <div><p class="eyebrow"><?= e(tr('DHOMA LUKSOZE')) ?></p><h2><?= e(tr('Dhomat tona')) ?></h2><p><?= e(tr('Elegancë në çdo detaj.')) ?></p></div>
        <a class="bluejay-text-link" href="/room-types"><?= e(tr('Shiko të gjitha dhomat')) ?> <span aria-hidden="true">→</span></a>
    </div>
    <div class="bluejay-room-grid">
        <?php foreach (array_slice($roomTypes, 0, 3) as $roomType): ?>
            <?php
            $roomTypeName = \HotelHub\Core\Locale::current() === 'en' && trim((string) ($roomType['name_en'] ?? '')) !== ''
                ? trim((string) $roomType['name_en'])
                : $roomType['name'];
            $roomTypeDescription = \HotelHub\Core\Locale::current() === 'en'
                ? trim((string) ($roomType['description_en'] ?? ''))
                : trim((string) ($roomType['description'] ?? ''));
            if ($roomTypeDescription === '') {
                $roomTypeDescription = trim((string) ($roomType['description'] ?? ''));
            }
            $capacityLabel = (int) $roomType['capacity'] === 1 ? tr('person') : tr('people');
            ?>
            <article class="bluejay-room-card" data-reveal>
                <img src="<?= e(room_type_image_url($roomType['image_path'] ?? null, $roomType['name'] ?? null)) ?>" alt="<?= e($roomTypeName) ?>" width="900" height="600" sizes="(max-width: 700px) 100vw, (max-width: 1100px) 50vw, 33vw" loading="lazy" decoding="async">
                <div class="bluejay-room-card__body">
                    <div class="bluejay-room-card__title"><h3><a href="/room-types/<?= e($roomType['id']) ?>"><?= e($roomTypeName) ?></a></h3><strong><?= e(money($roomType['base_price'])) ?><small> / <?= e(tr('natë')) ?></small></strong></div>
                    <p><?= e($roomTypeDescription !== '' ? $roomTypeDescription : tr('Një hapësirë e rehatshme për qëndrimin tuaj.')) ?></p>
                    <div class="bluejay-room-card__meta"><span>♙ <?= e($roomType['capacity']) ?> <?= e($capacityLabel) ?></span><a href="/room-types/<?= e($roomType['id']) ?>"><?= e(tr('Shiko dhomën')) ?> <span aria-hidden="true">→</span></a></div>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if ($roomTypes === []): ?><p class="bluejay-empty"><?= e(tr('Së shpejti do të publikojmë dhomat tona.')) ?></p><?php endif; ?>
    </div>
</section>

<?php if ($reviews !== []): $averageRating = array_sum(array_column($reviews, 'rating')) / count($reviews); ?>
<section class="bluejay-section bluejay-reviews" id="guest-reviews" data-reveal><div class="bluejay-section__heading"><div><p class="eyebrow"><?= e(tr('PËRSHTYPJET E MYSAFIRËVE')) ?></p><h2><?= e(tr('Fjalë të mira, kujtime të bukura.')) ?></h2><p><span data-count-up="<?= e(number_format($averageRating, 1)) ?>"><?= e(number_format($averageRating, 1)) ?></span>/5 · <?= count($reviews) ?> <?= e(tr('vlerësime të miratuara')) ?></p></div></div><div class="bluejay-review-grid"><?php foreach ($reviews as $review): ?><article class="bluejay-review" data-reveal><span class="review-stars" data-star-fill aria-label="<?= e($review['rating']) ?> nga 5 yje"><?= str_repeat('★', (int) $review['rating']) ?><?= str_repeat('☆', 5 - (int) $review['rating']) ?></span><blockquote>“<?= nl2br(e($review['comment'])) ?>”</blockquote><p><?= e($review['first_name'] . ' ' . mb_substr($review['last_name'], 0, 1) . '.') ?></p></article><?php endforeach; ?></div></section>
<?php endif; ?>

<section class="bluejay-experience" id="experience" data-reveal>
    <div class="bluejay-experience__copy"><p class="eyebrow"><?= e(tr('PËRVOJË E PËRZGJEDHUR')) ?></p><h2><?= e(tr('Qëndrimi juaj, një kujtim për t’u kthyer.')) ?></h2><p><?= e(tr('Çdo hapësirë dhe shërbim është krijuar që udhëtimi juaj të ndihet i lehtë, i ngrohtë dhe i veçantë.')) ?></p><a class="bluejay-text-link" href="#services"><?= e(tr('Zbulo shërbimet')) ?> <span aria-hidden="true">→</span></a></div>
    <div class="bluejay-experience__image" data-fx="parallax" data-parallax="0.16" role="img" aria-label="Pishinë e hotelit në perëndim të diellit"></div>
</section>

<section class="bluejay-section bluejay-gallery" id="gallery" data-reveal>
    <div class="bluejay-section__heading"><div><p class="eyebrow"><?= e(tr('GALERIA')) ?></p><h2><?= e(tr('Momente të Hotel Erdi.')) ?></h2><p><?= e(tr('Një vështrim i shkurtër në atmosferën tonë.')) ?></p></div></div>
    <div class="bluejay-gallery__grid"><img src="https://images.unsplash.com/photo-1571896349842-33c89424de2d?auto=format&amp;fit=crop&amp;w=1200&amp;q=82" alt="Pishina e hotelit pranë bregdetit" loading="lazy"><img src="https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&amp;fit=crop&amp;w=900&amp;q=82" alt="Dhomë hoteli me ndriçim të ngrohtë" loading="lazy"><img src="https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&amp;fit=crop&amp;w=900&amp;q=82" alt="Tryezë e shtruar në restorant" loading="lazy"><img src="https://images.unsplash.com/photo-1540541338287-41700207dee6?auto=format&amp;fit=crop&amp;w=900&amp;q=82" alt="Çaste relaksi pranë pishinës" loading="lazy"><img src="https://images.unsplash.com/photo-1578683010236-d716f9a3f461?auto=format&amp;fit=crop&amp;w=900&amp;q=82" alt="Suitë komode e Hotel Erdi" loading="lazy"></div>
</section>

<section class="bluejay-section bluejay-section--warm" id="services" data-reveal>
    <div class="bluejay-section__heading"><div><p class="eyebrow"><?= e(tr('SHËRBIME PREMIUM')) ?></p><h2><?= e(tr('Më shumë se një qëndrim.')) ?></h2><p><?= e(tr('Shërbime që plotësojnë përvojën tuaj.')) ?></p></div><a class="bluejay-text-link" href="/availability"><?= e(tr('Planifiko qëndrimin')) ?> <span aria-hidden="true">→</span></a></div>
    <div class="bluejay-service-grid">
        <?php foreach ($services as $index => $service): ?>
            <article class="bluejay-service-card" data-reveal><span aria-hidden="true"><?= $serviceIcons[$index % count($serviceIcons)] ?></span><div><h3><?= e($service['name']) ?></h3><p><?= e(money($service['price'])) ?> · <?= e(tr('shtohet gjatë qëndrimit')) ?></p></div></article>
        <?php endforeach; ?>
        <?php if ($services === []): ?><p class="bluejay-empty"><?= e(tr('Kontaktoni recepsionin për shërbimet tona.')) ?></p><?php endif; ?>
    </div>
</section>

<section class="bluejay-section bluejay-faq" id="faq" data-reveal>
    <div class="bluejay-section__heading"><div><p class="eyebrow"><?= e(tr('PYETJE TË SHPESHTA')) ?></p><h2><?= e(tr('Planifikoni me qetësi.')) ?></h2><p><?= e(tr('Përgjigje të shpejta për qëndrimin tuaj.')) ?></p></div></div>
    <div class="bluejay-faq__groups">
        <section class="bluejay-faq__group" data-fx="fade-up" aria-labelledby="faq-stay-title">
            <div class="bluejay-faq__group-heading"><span class="bluejay-faq__group-mark" aria-hidden="true">01</span><div><p class="eyebrow"><?= e(tr('QËNDRIMI NË HOTEL')) ?></p><h3 id="faq-stay-title"><?= e(tr('Dhomat dhe qëndrimi')) ?></h3></div></div>
            <div class="bluejay-faq__items">
                <details><summary><?= e(tr('Si mund ta rezervoj dhomën?')) ?></summary><p><?= e(tr('Zgjidhni datat dhe numrin e mysafirëve, pastaj rezervoni një dhomë të lirë. Mund të rezervoni edhe pa krijuar llogari.')) ?></p></details>
                <details><summary><?= e(tr('Kur konfirmohet rezervimi?')) ?></summary><p><?= e(tr('Kërkesa regjistrohet në sistem dhe recepsioni ju kontakton për konfirmimin e qëndrimit.')) ?></p></details>
                <details><summary><?= e(tr('Kur bëhet check-in dhe check-out?')) ?></summary><p><?= e(tr('Check-in fillon nga ora 14:00, ndërsa check-out bëhet deri në orën 11:00.')) ?></p></details>
                <details><summary><?= e(tr('Si mund të kërkoj ndryshim ose anulim?')) ?></summary><p><?= e(tr('Telefononi recepsionin në')) ?> <a href="tel:+38345957115">045 957 115</a>. <?= e(tr('Anulimi online për llogaritë e regjistruara lejohet deri 24 orë para mbërritjes.')) ?></p></details>
            </div>
        </section>
        <section class="bluejay-faq__group bluejay-faq__group--events" data-fx="fade-up" aria-labelledby="faq-events-title">
            <div class="bluejay-faq__group-heading"><span class="bluejay-faq__group-mark" aria-hidden="true">02</span><div><p class="eyebrow"><?= e(tr('EVENTE DHE TAKIME')) ?></p><h3 id="faq-events-title"><?= e(tr('Sallat dhe organizimi')) ?></h3></div></div>
            <div class="bluejay-faq__items">
                <details><summary><?= e(tr('Si mund të kërkoj sallë për event?')) ?></summary><p><?= e(tr('Hapni faqen e sallave, zgjidhni hapësirën dhe dërgoni datën, orarin, numrin e pjesëmarrësve dhe kërkesat tuaja. Kërkesa nuk e konfirmon vetvetiu rezervimin.')) ?> <a href="/events/request"><?= e(tr('Shiko sallat dhe dërgo kërkesë')) ?> →</a></p></details>
                <details><summary><?= e(tr('Si caktohet çmimi i sallës?')) ?></summary><p><?= e(tr('Çmimi diskutohet me agjentët tanë sipas sallës, kohëzgjatjes, pjesëmarrësve dhe shërbimeve të kërkuara. Oferta ju dërgohet për shqyrtim para konfirmimit.')) ?></p></details>
                <details><summary><?= e(tr('A mund të rezervohet salla nëse është zënë?')) ?></summary><p><?= e(tr('Disponueshmëria kontrollohet kur dërgoni kërkesën dhe rishikohet para konfirmimit. Një sallë nuk mund të konfirmohet për dy evente që përputhen në kohë.')) ?></p></details>
                <details><summary><?= e(tr('Kur konfirmohet rezervimi i eventit?')) ?></summary><p><?= e(tr('Rezervimi bëhet përfundimtar pasi të pranoni ofertën e hotelit dhe të verifikohet sërish disponueshmëria e sallës dhe burimeve.')) ?></p></details>
                <details><summary><?= e(tr('A mund të kërkoj pajisje ose ushqim për eventin?')) ?></summary><p><?= e(tr('Po. Përfshini kërkesat për projektor, zë, vendosje të sallës, catering ose shërbime të tjera te formulari. Ekipi do t’ju tregojë çfarë mund të ofrohet.')) ?></p></details>
            </div>
        </section>
    </div>
</section>

<section class="bluejay-cta" id="about" data-reveal><p class="eyebrow"><?= e(tr('MIRË SE VINI NË HOTEL ERDI')) ?></p><h2><?= e(tr('Ju mirëpresim me zemër — pushimi juaj fillon këtu.')) ?></h2><p class="bluejay-cta__welcome"><?= e(tr('Në Hotel Erdi, çdo mysafir pritet si mik. Ekipi ynë kujdeset për detajet që ju të shijoni qetësinë, rehatinë dhe kujtimet e bukura.')) ?></p><p><a class="bluejay-cta__phone" href="tel:+38345957115"><?= e(tr('Na telefononi:')) ?> 045 957 115</a></p><a class="button button--gold" href="/book"><?= e(tr('Rezervo qëndrimin')) ?> <span aria-hidden="true">→</span></a></section>

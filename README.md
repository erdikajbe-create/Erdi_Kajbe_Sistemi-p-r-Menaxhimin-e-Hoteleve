# HotelHub

HotelHub është aplikacion PHP pa framework për administrimin e dhomave të hotelit.
Ndërtohet me PHP 8.3, PDO, MySQL 8 dhe pamje PHP/CSS pa build tools.

## Kërkesat

- PHP 8.3 me PDO MySQL, `mbstring`, `bcmath` dhe `fileinfo`
- Composer
- MySQL 8.0.16+ ose MariaDB 10.11+ (InnoDB; `CHECK` constraints aktive)
- Apache me `mod_rewrite`, ose serveri i integruar PHP

> Setup-i kontrollon versionin e serverit. MariaDB 10.11+ dhe MySQL 8.0.16+ pranohen;
> versionet më të vjetra refuzohen sepse mund të mos zbatojnë `CHECK` constraints.

## Instalimi lokal (Windows / XAMPP / Laragon)

1. Hape terminalin në rrënjën e projektit dhe instalo varësitë:

   ```powershell
   composer install
   ```

2. Kopjo `.env.example` në `.env` dhe plotëso kredencialet e databazës. Për XAMPP,
   nëse PHP/Composer nuk janë në `PATH`, përdor shtigjet e instalimit, p.sh.:

   ```powershell
   Copy-Item .env.example .env
   C:\xampp\php\php.exe database\setup.php
   ```

   Për Laragon, përdor `php.exe` nga versioni aktiv i PHP-së në `laragon\bin\php`.
   Setup-i përdor një databazë të re ose bosh dhe **nuk i fshin databazat/tabelat**.
   Nëse databaza e konfiguruar ka tabela, skripti ndalet; zgjidh një databazë të re.

3. Nise aplikacionin nga rrënja:

   ```powershell
   C:\xampp11\php\php.exe -S localhost:8765 -t public
   ```

   Hape `http://localhost:8765`. Me Apache, vendos document root te dosja `public/`
   dhe aktivizo `mod_rewrite`.

Për asistentin AI, vendos çelësin tënd OpenAI lokalisht në `.env` dhe lëre jashtë
Git-it. Modeli parazgjedhës është `gpt-4o-mini`; mund ta ndryshosh me `OPENAI_MODEL`.
Asistenti nuk dërgon çelësin te shfletuesi dhe kontrollon disponueshmërinë nga databaza.

```dotenv
OPENAI_API_KEY=vendose_celesin_tend_ketu
OPENAI_MODEL=gpt-4o-mini
```

### Përditësime të sigurta të databazës

Për projekt ekzistues, mos e ekzekuto `database/setup.php` (ai është për databazë bosh).
Ekzekuto migrimet shtesë, të cilat ruajnë tabelat dhe rreshtat ekzistues:

```powershell
C:\xampp11\php\php.exe database\apply_updates.php
```


## Phase 0: kontrolli i cilësisë dhe Docker

### PHPStan

PHPStan është i fiksuar në Composer dhe kontrollon `src/` në nivelin 5; nuk aplikohet
baseline përpara se të maten gabimet ekzistuese:

```powershell
composer install
composer analyse
composer test
```

GitHub Actions ekzekuton të njëjtat kontrolle me PHP 8.3 dhe MySQL 8.0. Testet e
integrimit përdorin veçmas `hotelhub_ci_test`; `DatabaseTestCase` kërkon emër që mbaron
me `_test` para se të krijojë ose fshijë atë databazë.

### Docker Compose

Kopjo `.env.example` në `.env` (mos e shto `.env` në Git), pastaj nise mjedisin lokal:

```powershell
Copy-Item .env.example .env
docker compose up --build -d
docker compose exec app composer install
docker compose exec app php database/setup.php
```

Aplikacioni hapet te `http://localhost:8080`. MySQL nuk publikohet në host dhe përdor
volum të veçantë; vetëm porti web lidhet në loopback. Kredencialet e parazgjedhura të
Compose janë vetëm për zhvillim lokal. Mos i përdor në prodhim. `database/setup.php`
ndalon nëse databaza ka tabela. Për ta ndalur pa fshirë të dhënat përdor
`docker compose down`; `docker compose down -v` fshin edhe vëllumat e MySQL-it dhe logjeve.

### Paketimi

Krijo arkiv shpërndarjeje nga PowerShell:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\package_project.ps1
```

Arkivi krijohet në `dist/` dhe nuk përfshin `.env*`, varësitë (`vendor`, `node_modules`),
cache/logje, databaza testimi, arkiva ekzistuese, metadata të Git ose të dhënat e Docker-it.
Për ta nisur paketën instalo varësitë me `composer install` dhe konfiguro `.env` lokalisht.

### Email dhe pagesa online

Plotëso konfigurimin `SMTP_*` në `.env` për email-at e kërkesave, konfirmimeve dhe anulimeve.
Nëse SMTP nuk është konfiguruar ose dërgimi dështon, rezervimi vazhdon të ruhet dhe gabimi regjistrohet në log.

Për Stripe vendos `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` dhe valutën. Në Stripe Dashboard
regjistro endpoint-in `https://domeni-yt/webhooks/stripe` për `checkout.session.completed`,
`checkout.session.async_payment_succeeded` dhe `checkout.session.expired`. Vetëm webhook-u i
verifikuar regjistron pagesën; çelësat dhe të dhënat e kartës nuk ruhen në aplikacion.
Rezervimet e vjetra dhe pagesa në recepsion vazhdojnë të punojnë.

Llogaria `/account` është për mysafirët e kyçur. Raportet dhe moderimi i vlerësimeve janë vetëm
për administratorin (`/admin/reports`, `/admin/reviews`). Mysafiri mund të vlerësojë qëndrimin
vetëm pas check-out; vlerësimi shfaqet publikisht pas miratimit.

Ndërrimi SQ/EN mbahet në sesion dhe cookie. Tekstet e futura nga mysafirët nuk përkthehen.

Për konfigurimin e përdoruesit të databazës me privilegje minimale, përshtat
`database/create_app_user.sql` për serverin tënd dhe përdor atë llogari në `.env`.
Mos përdor `root` në instalim të publikuar.

### Paralajmërim për `install.sql`

`database/install.sql` është skripti i klientit `mysql` për instalim manual dhe
përmban `DROP DATABASE IF EXISTS hotelhub`; ky veprim fshin databazën ekzistuese.
Për instalim të sigurt lokal rekomandohet `database/setup.php`, i cili ndalon kur
databaza ka tabela.

## Llogaritë demo

Pas setup-it mund të hysh me fjalëkalimin `password`:

| Roli | Email |
|---|---|
| Admin | `admin@hotelhub.test` |
| Recepsionist | `recepsion@hotelhub.test` |
| Mysafir | `besa@example.test` |

Ndrysho kredencialet demo para përdorimit jashtë ambientit lokal.

## Funksionalitetet

- Autentikimi me role admin, recepsionist dhe mysafir; regjistrimi publik krijon
  vetëm mysafirë. Sesionet rigjenerohen pas kyçjes, formularët mbrohen me CSRF
  dhe hyrja kufizohet në 5 tentativa/IP/minutë.
- CRUD për llojet e dhomave, pajisjet dhe dhomat, me kontrolle që parandalojnë
  fshirjen e të dhënave të lidhura me rezervime.
- Operacione dhomash te `/operations`: statuset e pastrimit, historiku dhe
  raportimet/caktimet e mirëmbajtjes. Ekzekuto `database/apply_updates.php`
  për migrimet `017_room_operations.sql` dhe `018_roles_audit_log.sql`; janë shtesë
  dhe ruajnë të dhënat ekzistuese.
- Role të ndara për recepsionin, pastrimin, mirëmbajtjen dhe financat; krijimi i
  llogarive të stafit bëhet nga administratori te `/admin/staff`.
- Audit log te `/admin/audit-logs`, vetëm për administratorin; regjistron
  ndryshimet kryesore të rezervimeve, pagesave, pastrimit, mirëmbajtjes dhe
  llogarive të stafit brenda transaksioneve, pa ruajtur të dhëna karte ose sekrete.
- Kërkim publik i dhomave të lira sipas datave dhe kapacitetit.
- Rezervime me kode unike, parandalim të mbivendosjes në transaksion, role dhe
  kontroll pronësie; recepsioni mund të regjistrojë mysafirë pa llogari.
- Konfirmim, anulim, check-in dhe check-out me kalime të vlefshme statusi.
- Katalog shërbimesh, çmime të ruajtura në momentin e shtimit, pagesa të
  pjesshme/të plota dhe faturë me total e bilanc.
- Dashboard administrativ me gjendjen e dhomave, mbërritjet/largimet dhe
  të ardhurat mujore.
- Asistent AI në të gjitha faqet, me pyetje për hotelin dhe shërbimet, kontroll
  real të dhomave për data të caktuara dhe lidhje për vazhdimin e rezervimit.
- API JSON nën `/api` për autentikim, disponueshmëri, dhoma, rezervime, fatura
  dhe statistika. Për kërkesat me shkrim API kërkon sesion dhe token CSRF në
  `X-CSRF-Token`; shembujt gjenden te
  [koleksioni Postman](docs/HotelHub.postman_collection.json).

## Arkitektura

`public/index.php` është front controller; `src/Controllers` trajton kërkesat,
`src/Services` zbaton rregullat e biznesit, `src/Repositories` përmban SQL me PDO
prepared statements, ndërsa `views/` përmban shabllonet HTML. Skema krijohet
nga migrimet e renditura në `database/migrations/` dhe të dhënat demo nga
`database/seed.sql`.

## Testet

```powershell
composer test
```

Testet njësi (statuset, mbivendosja, afati i anulimit, paratë, router-i) nuk kërkojnë databazë.
Testet e integrimit (`tests/Integration`) ekzekutojnë `ReservationService` kundër MySQL real dhe
aktivizohen me një databazë testimi (fshihet dhe rikrijohet, prandaj emri duhet të mbarojë me `_test`):

```powershell
$env:TEST_DB_DATABASE="hotelhub_test"; $env:TEST_DB_USERNAME="root"; $env:TEST_DB_PASSWORD=""
composer test
```

Demonstrim i rezervimeve paralele (KJF08), me aplikacionin të ndezur:

```powershell
php tests/manual/concurrent_booking.php http://localhost:8765 10
# HTTP 201 × 1, HTTP 409 × 9
```

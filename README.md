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

   Në një instalim pa demo vendos një fjalëkalim unik prej 12–72 bajtësh në
   variablën e përkohshme të procesit `HOTELHUB_ADMIN_PASSWORD`. Ekzekuto
   `php bin/create_admin.php admin@hoteli.example` me emailin tënd dhe hiqe
   variablën. Skripti ndalet nëse ekziston një administrator.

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

Beta acceptance, HTTPS deployment guidance, the 375 px visual checklist, and the KJF07
availability benchmark are documented in [docs/BETA_READINESS.md](docs/BETA_READINESS.md).

### Email dhe pagesa online

Plotëso konfigurimin `SMTP_*` në `.env` për email-at e kërkesave, konfirmimeve dhe anulimeve.
Nëse SMTP nuk është konfiguruar ose dërgimi dështon, rezervimi vazhdon të ruhet dhe gabimi regjistrohet në log.

Email-et e rezervimit regjistrohen në `email_delivery_logs` me ngjarjen, adresën, gjuhën,
statusin, kohën dhe gabimin. Çelësi unik për rezervim/ngjarje parandalon dërgimin e dytë;
dërgesa e dështuar nuk riprovohet automatikisht. Mysafiri zgjedh shqip ose anglisht te
**Llogaria ime → Preferencat**. Kujtesa e mbërritjes dërgohet një ditë para check-in-it;
`arrival_reminders` ruan marrësin, statusin, kohën dhe gabimin. Njoftimet nisen pas
ruajtjes së rezervimit, prandaj dështimi i SMTP-së nuk e anulon rezervimin. Kredencialet
SMTP mbaji vetëm në `.env`; mos i publiko ose regjistro në log.

Migrimi `031_email_notification_delivery.sql` shton regjistrat e email-eve, marrësin dhe
gjuhën. Për ta aplikuar, komanda është:

```powershell
C:\xampp11\php\php.exe database\apply_updates.php
```

Komanda aplikon të gjitha migrimet e papërfunduara; shqyrtoji para ekzekutimit. Migrimi
nuk është ekzekutuar gjatë këtij zhvillimi.

Per kujtesat, krijo detyre te **Windows Task Scheduler → Create Task → Triggers → Daily**.
Te **Actions → Start a program** vendos programin `C:\xampp11\php\php.exe`, argumentet
`bin\send_arrival_reminders.php` dhe **Start in** `C:\xampp11\htdocs\HotelHub`.
Rekomandohet një herë në ditë, p.sh. në 09:00. Provoje fillimisht me SMTP testues dhe
adresa testuese. Komanda ndalet me kod gabimi kur SMTP mungon; mos e ekzekuto gjatë
zhvillimit kundrejt serverit real të email-it.

Për Stripe vendos `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` dhe valutën. Në Stripe Dashboard
regjistro endpoint-in `https://domeni-yt/webhooks/stripe` për `checkout.session.completed`,
`checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed` dhe `checkout.session.expired`. Vetëm webhook-u i
verifikuar regjistron pagesën; çelësat dhe të dhënat e kartës nuk ruhen në aplikacion.
Rezervimet e vjetra dhe pagesa në recepsion vazhdojnë të punojnë.

Llogaria `/account` është për mysafirët e kyçur. Raportet dhe moderimi i vlerësimeve janë vetëm
për administratorin (`/admin/reports`, `/admin/reviews`). Mysafiri mund të vlerësojë qëndrimin
vetëm pas check-out; vlerësimi shfaqet publikisht pas miratimit.

Ndërrimi SQ/EN mbahet në sesion dhe cookie. Tekstet e futura nga mysafirët nuk përkthehen.

### Raportet mujore

Administratori ose roli i financave hap `/admin/reports`, zgjedh datat dhe shkarkon raportin PDF ose CSV të hapshëm në Excel. Eksporti CSV përdor UTF-8 me BOM, ndarës pikëpresje dhe presje dhjetore për t'u hapur mirë në Excel me konfigurime rajonale evropiane; nuk kërkon paketë të jashtme.

- Të ardhurat dhe mënyrat e pagesës llogariten nga pagesat reale sipas `paid_at`.
- Rezervimet sipas statusit grupohen sipas datës së mbërritjes (`check_in`).
- Shërbimet grupohen sipas datës kur u shtuan në faturë (`reservation_service.added_at`) dhe përdorin sasinë/çmimin e ruajtur në atë rresht.
- Zënia llogaritet si netët e rezervuara të konfirmuara, në hotel ose të përfunduara, pjesëtuar me netët e mundshme të inventarit aktual. Për periudhat historike kur numri i dhomave ka ndryshuar, përqindja përdor numrin aktual të dhomave.
- Periudha e filtrit mund të jetë deri në 366 ditë. Raporti shfaq kohën e krijimit dhe valutën EUR.

Raportet dhe eksportet kërkojnë lejen `reports.financial` (administrator ose financë). Nuk nevojitet migrim databaze për këtë funksionalitet.

Për konfigurimin e përdoruesit të databazës me privilegje minimale, përshtat
`database/create_app_user.sql` për serverin tënd dhe përdor atë llogari në `.env`.
Mos përdor `root` në instalim të publikuar.

### Paralajmërim për `install.sql`

`database/install.sql` është skripti i klientit `mysql` për instalim manual dhe
përmban `DROP DATABASE IF EXISTS hotelhub`; ky veprim fshin databazën ekzistuese.
Për instalim të sigurt lokal rekomandohet `database/setup.php`, i cili ndalon kur
databaza ka tabela.

## Migrimet 053 dhe 054

Për një instalim ekzistues krijo kopje rezervë dhe ekzekuto
`php database/apply_updates.php` me shërbimin MariaDB/MySQL aktiv.
Në Windows përdor `C:\xampp11\php\php.exe` nëse PHP mungon në PATH.
Importet e vjetra SQL duhen përditësuar para përdorimit të këtij versioni.

Për Windows Task Scheduler përdor të njëjtën dosje pune dhe program PHP si
te kujtesat e mbërritjes. Krijo dy detyra që ekzekutohen çdo minutë.

- `bin/process_waitlist.php` anulon rezervimet me afat të skaduar dhe njofton radhën.
- `bin/process_refunds.php` kërkon rimbursimet e plota në Stripe dhe kontrollon rezultatet në pritje. Kjo komandë mund të kthejë para reale kur përdor çelës prodhimi.

Për verifikim emaili cakto `APP_URL` dhe parametrat `SMTP_*`.
[Udhëzuesi i ndryshimeve](docs/PROJECT_UPDATES.md) shpjegon konfigurimin, kufijtë e asistentit,
rikuperimin e migrimeve dhe mënyrën e testimit.

## Llogaritë demo

Instalimi normal krijon skemën pa llogari demo. Për demonstrim në një databazë
të re, cakto `APP_ENV=local` dhe ekzekuto `php database/setup.php --demo`.
Vetëm ky variant ngarkon të dhënat e mëposhtme.

| Roli | Email | Fjalëkalimi |
|---|---|---|
| Admin | `admin123@hotelhub.test` | `HotelHub2026` |
| Recepsionist | `recepsion.123@hotelhub.test` | `HotelHub2026` |
| Mysafir | `besa@example.test` | `password` |

Mbaji këto llogari vetëm në databazën lokale të demonstrimit. Përditësimet nuk çaktivizojnë automatikisht llogari ekzistuese.

Instalimi i ri regjistron 30 dhoma fillestare në katër lloje. Administratori
mund të shtojë dhoma të tjera te **Dhomat** (`/rooms`); numrat 109+, 209+,
309+ dhe 407+ janë të lirë për inventarin që zgjerohet.

## Funksionalitetet

- Autentikimi me role admin, recepsionist dhe mysafir; regjistrimi publik krijon
  vetëm mysafirë. Sesionet rigjenerohen pas kyçjes, formularët mbrohen me CSRF
  dhe hyrja kufizohet në 5 tentativa/IP/minutë.
- CRUD për llojet e dhomave, pajisjet dhe dhomat, me kontrolle që parandalojnë
  fshirjen e të dhënave të lidhura me rezervime.
- Faqet publike të llojeve të dhomave gjenden te `/room-types` dhe
  `/room-types/{id}`. ID-ja e pandryshueshme e llojit përdoret si identifikues i
  qëndrueshëm; ID-të që nuk ekzistojnë japin 404. Faqet shfaqin vetëm emrin,
  përshkrimin, fotografinë, kapacitetin, pajisjet dhe çmimin bazë, pa statusin
  operativ, numrin e dhomës ose të dhënat e rezervimeve. Single, Double,
  Familjare dhe Suite shfaqin galerinë përkatëse me katër foto nga
  `public/images/rooms/`, nëse administratori nuk ka vendosur fotografi të vetën.
- Admini mund të shtojë ose ndryshojë këto të dhëna te `/admin/room-types`,
  përfshirë emrin/përshkrimin dhe emrat e pajisjeve në shqip e anglisht.
  Fotografia është opsionale; mungesa ose mosvlefshmëria e saj përdor
  `public/images/room-placeholder.svg`. Butoni i disponueshmërisë çon te
  `/availability?room_type_id={id}` dhe filtri ruhet gjatë kërkimit deri te
  lidhja e rezervimit.
- Migrimi `035_room_type_english_names.sql` shton emrat anglisht për llojet
  dhe pajisjet. Nuk është ekzekutuar gjatë këtij zhvillimi. Për databazë
  ekzistuese, pasi të shqyrtosh migrimet e papërfunduara, komanda është:

  ```powershell
  C:\xampp11\php\php.exe database\apply_updates.php
  ```

  Komanda aplikon të gjitha migrimet e papërfunduara, përfshirë `034` nëse
  ende mungon; mos e ekzekuto pa backup dhe pa shqyrtuar listën e migrimeve.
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
  kontroll pronësie; rezervimi publik kërkon llogari mysafiri, ndërsa recepsioni
  mund të regjistrojë vizita pa llogari.
- Zbritje 10% për mysafirët me të paktën një qëndrim të përfunduar, oferta
  sezonale pa kombinim zbritjesh, listë pritjeje me ofertë 24-orëshe dhe raportim
  të mosparaqitjeve. Përdor `database/apply_updates.php` për migrimet e reja.
- Kujtesa e mbërritjes dërgohet një ditë para check-in-it nga detyra CLI:
  `php bin/send_arrival_reminders.php`. Caktoje të ekzekutohet çdo ditë dhe vendos
  `HOTEL_ADDRESS` në `.env`.
- Ofertat e skaduara të listës së pritjes kalojnë te mysafiri pasues kur dhoma
  është ende e lirë. Cakto `php bin/process_waitlist.php` të ekzekutohet çdo minutë.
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

## Operacionet dhe kanalet e mysafireve

Pas vendosjes se kodit, ekzekuto `php database/apply_updates.php` per migrimet e reja (`019` e tutje). Migrimet regjistrohen sipas versionit dhe nuk perseriten pasi aplikohen.

Per kujtesat e mberritjes ekzekuto `php bin/send_arrival_reminders.php` periodikisht (rekomandohet cdo ore). Per ofertat e listes se pritjes ekzekuto `php bin/process_waitlist.php` periodikisht; oferta skadon pas 24 oresh dhe nuk krijon rezervim automatik.

SMS/WhatsApp eshte opsional. Vendos kredencialet Twilio ne `.env` sipas `.env.example`. Mysafiri duhet te jape pelqimin te llogaria e vet dhe te kete numer ne format nderkombetar. Pa konfigurim ose pelqim, procesi i rezervimit dhe email-i vazhdojne normalisht. Pas check-out dergohet lidhje vleresimi njeperdorimshe, e vlefshme 30 dite.

### Check-in/check-out në recepsion

Recepsionisti hap `/dashboard` për mbërritjet dhe largimet e ditës. Nga lista hap rezervimin
dhe përdor veprimin për konfirmim, check-in ose check-out. Check-in kërkon rezervim të
konfirmuar, datë brenda qëndrimit dhe dhomë të lirë/gati. Check-out lejohet vetëm kur
bilanci është zero; totali, pagesat dhe bilanci ruhen si pamje përfundimtare në regjistër.
Pas check-out dhoma kalon në rrjedhën ekzistuese të pastrimit dhe nuk shënohet automatikisht
si gati. Shëno kërkesat e veçanta ose gjendjen e dhomës në formular; historiku shfaq
punonjësin, kohën, dhomën dhe shënimet. Migrimi `032_reservation_stay_events.sql` ruan
eventet pa ndryshuar rezervimet ekzistuese. Për aplikim, komanda është:

```powershell
C:\xampp11\php\php.exe database\apply_updates.php
```

Komanda aplikon çdo migrim të papërfunduar; kontrollo listën para ekzekutimit.

### Mirembajtja me SLA

Migrimi `030_maintenance_sla.sql` shton afatet, shenimet teknike, shenimin nese defekti bllokon dhomen dhe metadhenat e historikut. Ne databaze ekzistuese ekzekuto nga rrenja e projektit `C:\xampp11\php\php.exe database\apply_updates.php`; ky skript ruan raportimet dhe historikun.

Afatet fillestare jane: urgjente 2 ore, e larte 8 ore, normale 24 ore dhe e ulet 72 ore. Administratori mund ta ndryshoje afatin dhe caktimin. Vonesat llogariten ne momentin e hapjes se faqes, ndersa koha mesatare matet nga krijimi deri te zgjidhja. Stafi i mirembajtjes sheh dhe perditeson vetem raportimet qe i jane caktuar.

### Rregullat sezonale të çmimeve

Administratori hap `/admin/pricing` për krijim, ndryshim dhe aktivizim/çaktivizim të
rregullave. Periudha e fillimit/mbarimit modelon sezonin; zgjidh ditët e javës dhe llojin
e dhomës sipas nevojës. Rregulli mund të vendosë çmim fiks për natë ose të rrisë/ulë
çmimin bazë me përqindje. Për çdo natë zbatohet vetëm rregulli përkatës me përparësinë
më të lartë; në barazi përdoret rregulli me ID më të madh.

Shembull: çmimi bazë është 100 EUR. Rregulli "Fundjavë" rrit të premten dhe të shtunën
me 20% (120 EUR/natë), ndërsa rregulli "Sezoni i verës" vendos 150 EUR/natë për datat e
sezonit. Nëse të dy përputhen, fiton ai me përparësi më të lartë. Tarifa llogaritet veçmas
për çdo natë. Pas mbledhjes së netëve, zbritja aplikohet vetëm një herë: krahasohet oferta
me zbritjen 10% të mysafirit të kthyer dhe përdoret vetëm shuma më e madhe.

Faqja e disponueshmërisë dhe formulari i rezervimit përdorin të njëjtin llogaritës; para
dërgimit të kërkesës shfaqet data, çmimi bazë, tarifa e aplikuar dhe totali. Rezervimi ruan
tarifat për natë, kopjen e emrit/vlerës/sezonit të rregullit, zbritjen dhe totalin. Ndryshimi
i rregullave nuk prek rezervimet ekzistuese. Nëse stafi ndryshon dhomën ose datat e një
rezervimi ende të hapur, çmimi rillogaritet sipas rregullave aktuale; ndryshimet e tjera
ruajnë çmimin e regjistruar.

Migrimi `033_pricing_rules_and_reservation_rates.sql` krijon rregullat dhe kopjet e
tarifave për natë, pa ndryshuar rezervimet ekzistuese. Për ta aplikuar në databazën
ekzistuese, komanda është:

```powershell
C:\xampp11\php\php.exe database\apply_updates.php
```

Komanda aplikon të gjitha migrimet e papërfunduara; shqyrtoji para ekzekutimit. Kontrolli
manual: krijo dy rregulla që përputhen në disa data me përparësi të ndryshme, kërko dhomë,
krahaso ndarjen e netëve, krijo rezervim testues, ndrysho/çaktivizo rregullat dhe verifiko
që fatura ekzistuese ruan tarifat e ruajtura. Gjithashtu provo një ofertë dhe zbritjen e
mysafirit të kthyer për të parë që aplikohet vetëm zbritja më e madhe.

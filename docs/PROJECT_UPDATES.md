# HotelHub · Udhëzues për versionin 054

## Instalimi dhe përditësimi

Përdor PHP 8.3 ose më të ri me PDO MySQL, mbstring, bcmath dhe cURL për Stripe dhe asistentin.
Cakto shtegun publik të serverit te `public/`. Mbaj skedarin `.env` jashtë Git.

| Gjendja e databazës | Komanda |
| --- | --- |
| Bosh, pa përdorues demo | `php database/setup.php` |
| Bosh, për demonstrim lokal | `php database/setup.php --demo` me `APP_ENV=local` |
| Ekzistuese, pas kopjes rezervë | `php database/apply_updates.php` |

Në instalimin pa demo përdor `bin/create_admin.php` sipas README dhe vendos tipet e dhomave, dhomat dhe tarifat e hotelit. Migrimi 054 trajton llogaritë ekzistuese si të verifikuara për të ruajtur qasjen. Sesionet e vjetra pa version kërkojnë hyrje të re. Verifiko veçmas llogaritë demo që mund të jenë krijuar nga instalime të mëparshme.

### Nëse një migrim ndalet

Gjatë përditësimit mbaje aplikacionin jashtë përdorimit deri sa të përfundojnë edhe trigger-at. Vetëm një proces përditësimi mund të punojë njëkohësisht në të njëjtën databazë.

1. Lexo versionin dhe hapin në mesazhin e gabimit. Kontrollo `hotelhub_migration_steps` sipas `version, step_no`. Numërimi i hapave fillon nga 1.
2. Për një gabim SQL të konfirmuar, korrigjo shkakun dhe ekzekuto përsëri `php database/apply_updates.php`. Ndryshimet e të dhënave dhe shënimi i suksesit ruhen në një transaksion. Hapat `done` kapërcehen pasi verifikohet përmbajtja e tyre.
3. MySQL ruan veçmas ndryshimet e skemës. Nëse procesi ndërpritet gjatë një hapi `running`, krahaso skemën me komandën konkrete, p.sh. me `SHOW CREATE TABLE` ose `SHOW CREATE TRIGGER`. Vetëm pas verifikimit, cakto për atë hap `done` kur ndryshimi është kryer ose `failed` kur mungon. Nëse rezultati është i pjesshëm, riparoje ose rikthe kopjen rezervë para vazhdimit.
4. Për dështime para instalimit të këtij mekanizmi nuk ka historik për çdo komandë. Krahaso manualisht skemën para çdo riprovimi. Kontrollo që `hotelhub_schema_migrations` përmban versionin 54 pas suksesit.

## Rezervimet dhe pagesat

- Hoteli përdor `APP_TIMEZONE`. `PENDING_CONFIRM_MINUTES=1440` përcakton afatin për kërkesat e reja të klientëve. Kërkesat ekzistuese në pritje marrin 24 orë nga migrimi. `NO_SHOW_TIME=22:00` lejon stafin të shënojë mosparaqitjen nga kjo orë e datës së mbërritjes.
- Planifiko `php bin/process_waitlist.php` çdo minutë. Procesi kontrollon sërish statusin nën bllokim, liron dhomën dhe i ofron vendin klientit të parë të përshtatshëm sipas radhës. Një ekzekutim trajton deri në 500 skadime.
- Për sot kërkohet dhomë e lirë dhe e përgatitur në kërkimin publik. Për të ardhmen kontrollohen mbivendosjet, kapaciteti dhe mirëmbajtja. Kontrolli fizik i gatishmërisë mbetet i detyrueshëm në check-in.
- Lista dhe API përdorin 25 rezervime për faqe. `GET /api/reservations?page=2` kthen edhe `page` dhe `has_next`. CSV ruan filtrat dhe lexon nga 500 rreshta deri në fund. Statistikat te `/account` përfshijnë të gjitha faqet e klientit.
- Çdo tentativë Stripe ka rreshtin dhe çelësin e saj. Një kërkesë paralele gjatë krijimit merr HTTP 409. Pas krijimit ripërdoret e njëjta lidhje aktive për të njëjtin bilanc. Një ndërprerje rrjeti lejon riprovimin me të njëjtat parametra dhe çelës. Checkout vlen një orë. Përdor EUR dhe regjistro ngjarjet webhook të listuara në README.
- Anulimi, refuzimi ose skadimi krijon një rimbursim të plotë për secilën pagesë. Kuponi rikreditohet menjëherë. Për para në dorë, terminal fizik ose transfertë, stafi kthen paratë dhe pastaj e konfirmon veprimin te fatura. Regjistrohen punonjësi dhe koha.
- Planifiko `php bin/process_refunds.php` çdo minutë për Stripe. Kontrollo kodin e daljes dhe regjistrat. Një pagesë që mbërrin pas anulimit hyn në radhën e rimbursimit. Në gjendjen `review` kontrollo pagesën dhe rimbursimin në Stripe para ndërhyrjes. Raportet e zbresin shumën e rimbursuar me sukses nga periudha e pagesës origjinale.
- Për sjelljen e riprovimeve shih [çelësat e idempotencës në Stripe](https://docs.stripe.com/api/idempotent_requests) dhe [rimbursimet](https://docs.stripe.com/api/refunds/create).

## Hyrja dhe administrimi

Regjistrimi publik, përfshirë API-në, krijon një lidhje njëpërdorimëshe të vlefshme 60 minuta. Në databazë ruhet vetëm hash-i i tokenit. Vendos `APP_URL` me domenin e saktë dhe konfiguro SMTP. Hyrja me fjalëkalim të saktë në një llogari ende të paverifikuar kërkon ridërgim me kufi një herë në minutë.

Te `/admin/staff` administratori mund të ndryshojë emrin, emailin, telefonin, rolin dhe gjendjen e punonjësit. Ruajtja revokon sesionet ekzistuese në kërkesën pasuese. Paneli mbron administratorët dhe ndan llogaritë e mysafirëve nga rolet e stafit.

## Asistenti dhe organizimi i kodit

Për 10 minuta lejohen 20 mesazhe për sesion, `AI_IP_LIMIT=40` për adresë dhe `AI_ACCOUNT_LIMIT=20` për llogari. IP merret nga `REMOTE_ADDR`. Pas një proxy të besuar konfiguro serverin që të përcjellë IP-në reale të klientit. Buxheti ditor UTC është `AI_DAILY_CALLS=500` thirrje dhe `AI_DAILY_TOKENS=1000000` tokenë për hotelin. Çdo thirrje rezervon paraprakisht një vlerësim sipas madhësisë së kërkesës dhe kufirit të përgjigjes. Kur ofruesi raporton përdorimin, numëruesi korrigjohet. Në rast rezultati të panjohur ruhet vlerësimi. Ky është kufi përdorimi, ndërsa kostoja monetare varet nga modeli.

Në `src/Core/` regjistrimi i rrugëve dhe ndërtimi i kontrolluesve janë ndarë në `ReservationsModule`, `FinanceModule`, `EventsModule`, `StaffModule` dhe `OperationsModule`. `Application` ndan lidhjen PDO dhe shërbimet e përbashkëta mes tyre.

## Testimi

Përdor vetëm një databazë testimi të dedikuar me emër që përfundon në `_test`. Testet e integrimit e fshijnë dhe e rikrijojnë atë. Vendos `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_DATABASE`, `TEST_DB_USERNAME` dhe `TEST_DB_PASSWORD` në mjedisin e terminalit. Ekzekuto `php vendor/bin/phpunit`. Testet e reja te `tests/Integration/SafeguardsTest.php` simulojnë Stripe dhe postën, duke përdorur lidhje reale me MariaDB.

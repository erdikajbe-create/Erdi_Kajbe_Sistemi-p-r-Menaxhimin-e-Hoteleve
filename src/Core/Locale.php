<?php

declare(strict_types=1);

namespace HotelHub\Core;

final class Locale
{
    private const SUPPORTED = ['sq', 'en'];

    public static function current(): string
    {
        $locale = $_SESSION['_locale'] ?? $_COOKIE['hotelhub_locale'] ?? 'sq';
        return \in_array($locale, self::SUPPORTED, true) ? $locale : 'sq';
    }

    public static function set(string $locale): void
    {
        if (!\in_array($locale, self::SUPPORTED, true)) {
            $locale = 'sq';
        }
        $_SESSION['_locale'] = $locale;
        setcookie('hotelhub_locale', $locale, [
            'expires' => time() + 31536000, 'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true, 'samesite' => 'Lax',
        ]);
    }

    public static function translate(string $text): string
    {
        if (self::current() !== 'en') {
            return $text;
        }
        static $dictionary = [
            'Kryefaqja' => 'Home', 'Dhomat' => 'Rooms', 'Shërbimet' => 'Services', 'Galeria' => 'Gallery', 'Rreth nesh' => 'About', 'Kontakt' => 'Contact', 'Pyetje' => 'FAQs',
            'Hyr' => 'Sign in', 'Regjistrohu' => 'Register', 'Rezervo tani' => 'Book now', 'Llogaria ime' => 'My account', 'Rezervimet e mia' => 'My bookings', 'Hap panelin' => 'Open dashboard', 'Dil' => 'Sign out',
            'Disponueshmëria' => 'Availability', 'Kërko dhoma të lira' => 'Find available rooms', 'Data e mbërritjes' => 'Check-in date', 'Data e largimit' => 'Check-out date', 'Mysafirë' => 'Guests', 'Kërko' => 'Search', 'Kërko disponueshmërinë' => 'Check availability',
            'Rezervo qëndrimin' => 'Book your stay', 'Kontrollo datat' => 'Check dates', 'Dhomat tona' => 'Our rooms', 'Elegancë në çdo detaj.' => 'Elegance in every detail.', 'Shiko disponueshmërinë' => 'Check availability', 'Rezervo' => 'Book',
            'Përvojë e përzgjedhur' => 'A curated experience', 'Më shumë se një qëndrim.' => 'More than a stay.', 'Shërbime premium' => 'Premium services', 'Momente të Hotel Erdi.' => 'Moments at Hotel Erdi.', 'Planifikoni me qetësi.' => 'Plan with confidence.', 'Pyetje të shpeshta' => 'Frequently asked questions',
            'Raportet' => 'Reports', 'Vlerësimet' => 'Reviews', 'Vlerësimet e mysafirëve' => 'Guest reviews', 'Dashboard' => 'Dashboard', 'Rezervimet' => 'Reservations', 'Llojet e dhomave' => 'Room types', 'Stafi' => 'Staff',
            'Detajet' => 'Details', 'Rezervo qëndrimin →' => 'Book your stay →', 'Kontrollo disponueshmërinë' => 'Check availability', 'Fillo bisedë të re' => 'Start a new chat',
            'Shërbimet shtesë' => 'Extra services', 'Paneli' => 'Dashboard', 'Nga data' => 'From date', 'Deri më' => 'Through date', 'Përditëso' => 'Update', 'Eksporto Excel (CSV)' => 'Export Excel (CSV)', 'Shkarko PDF' => 'Download PDF',
            'Rezervime të nisura në periudhë' => 'Reservations starting in period', 'Pagesa të pranuara' => 'Payments received', 'Zënia e dhomave' => 'Room occupancy', 'Pagesat sipas muajit' => 'Payments by month', 'Paguar' => 'Paid', 'Bilanci i mbetur' => 'Balance due',
            'Asistenti AI' => 'AI assistant', 'Shkruani mesazhin…' => 'Write a message…',
            'Zgjidhni periudhë të vlefshme deri në një vit.' => 'Choose a valid date range of up to one year.',
            'Ofertat speciale' => 'Special offers', 'Lista e pritjes' => 'Waiting list',
            'Kërkesat e mysafirëve' => 'Guest requests',
            'Raportime aktive' => 'Open reports', 'VONUAR' => 'OVERDUE', 'Urgjente' => 'Urgent',
            'Mesatarja e zgjidhjes' => 'Average resolution', 'Dhoma jo gati' => 'Rooms not ready',
            'Afatet fillestare: urgjente 2 ore, e larte 8 ore, normale 24 ore, e ulet 72 ore. Mesatarja llogaritet nga raportimi deri te zgjidhja.' => 'Default targets: urgent 2 hours, high 8 hours, normal 24 hours, low 72 hours. Average is measured from report to resolution.',
            'Te gjitha' => 'All', 'Statusi' => 'Status', 'Perparesia' => 'Priority', 'Punonjesi' => 'Staff member',
            'Deri me' => 'To date', 'Vetem te vonuarat' => 'Overdue only', 'Filtro' => 'Filter',
            'Afati' => 'Deadline', 'Dhoma bllokohet per rezervim' => 'Room is blocked from booking',
            'Shenime teknike' => 'Technician notes', 'Ndrysho prioritetin, afatin ose pergjegjesin' => 'Edit priority, deadline, or assignee',
            'Pa caktim' => 'Unassigned', 'Ruaj' => 'Save', 'E hapur' => 'Open', 'Ne proces' => 'In progress',
            'E zgjidhur' => 'Resolved', 'E anuluar' => 'Cancelled', 'Urgjente' => 'Urgent', 'E larte' => 'High', 'Normale' => 'Normal', 'E ulet' => 'Low',
            'Historiku i mirembajtjes' => 'Maintenance history', 'Ende nuk ka ndryshime ne historik.' => 'No maintenance changes have been recorded yet.',
            'Veprimi' => 'Action', 'Ndryshoi' => 'Changed by', 'Koha' => 'Time',
            'created' => 'Created', 'details_changed' => 'Details changed', 'technician_notes' => 'Technician notes', 'status_changed' => 'Status changed',
            'ANALITIKA E HOTELIT' => 'HOTEL ANALYTICS',
            'Raporti Hotel Erdi' => 'Hotel Erdi report', 'Periudha' => 'Period', 'Gjeneruar më' => 'Generated at', 'Valuta' => 'Currency',
            'Raportet bazohen në pagesat dhe rezervimet e regjistruara.' => 'Reports use recorded payments and reservations.',
            'PERIUDHA E RAPORTIT' => 'REPORTING PERIOD', 'Zgjidh periudhën' => 'Choose a period',
            'Përmbledhja' => 'Summary', 'Rezervime gjithsej' => 'Total reservations', 'Pagesa gjithsej' => 'Total payments',
            'Të ardhura të pranuara' => 'Payments received', 'Pagesa të regjistruara në periudhë' => 'Payments recorded in period',
            'në pritje' => 'pending', 'të anuluara' => 'cancelled', 'netë dhome' => 'room nights',
            'TË ARDHURAT' => 'REVENUE', 'Të ardhurat sipas muajit' => 'Revenue by month', 'Nuk ka pagesa të regjistruara në këtë periudhë.' => 'No payments were recorded in this period.',
            'REZERVIMET' => 'RESERVATIONS', 'Rezervimet sipas statusit' => 'Reservations by status', 'Numri' => 'Count',
            'Në pritje' => 'Pending', 'E konfirmuar' => 'Confirmed', 'Në hotel' => 'Checked in', 'E përfunduar' => 'Checked out', 'Nuk u paraqit' => 'No-show',
            'ARKËTIMET' => 'PAYMENTS', 'Pagesat sipas mënyrës' => 'Payments by method', 'Mënyra e pagesës' => 'Payment method',
            'Shuma' => 'Amount', 'Pagesa' => 'Payment', 'Numri i pagesave' => 'Payment count', 'Muaji' => 'Month',
            'SHËRBIMET' => 'SERVICES', 'Shërbimet më të përdorura' => 'Most used services',
            'Sipas datës kur shërbimi u shtua në faturë.' => 'Based on the date the service was added to the invoice.',
            'Shërbimi' => 'Service', 'Sasia' => 'Quantity', 'Të ardhura' => 'Revenue', 'Rreshta fature' => 'Invoice lines',
            'Nuk ka rezervime në këtë periudhë.' => 'No reservations were recorded in this period.',
            'Nuk ka shërbime të regjistruara në këtë periudhë.' => 'No services were recorded in this period.',
            'Para në dorë' => 'Cash', 'Kartë' => 'Card', 'Transfer bankar' => 'Bank transfer', 'Kupon dhuratë' => 'Gift voucher',
            'pagesa' => 'payments', '6 të parat' => 'top 6',
            'Afati opsional; nese lihet bosh caktohet sipas urgjences' => 'Optional deadline; when left blank it is set by priority',
            'Gjuha e email-eve të rezervimit' => 'Reservation email language',
            'Shqip' => 'Albanian',
            'Mbërritjet e sotme' => "Today's arrivals",
            'Largimet e sotme' => "Today's departures",
            'Hap rezervimin' => 'Open reservation',
            'Konfirmo rezervimin' => 'Confirm reservation',
            'Përfundo check-in' => 'Complete check-in',
            'Përfundo check-out' => 'Complete check-out',
            'Kërkesat e veçanta' => 'Special requests',
            'Gjendja e dhomës' => 'Room condition',
            'Regjistri i qëndrimit' => 'Stay log',
            'Check-in' => 'Check-in',
            'Check-out' => 'Check-out',
            'Llogaria në momentin e largimit' => 'Account at check-out',
            'Gjendja e dhomës pas largimit' => 'Room condition after departure',
            'Nuk ka hyrje ose dalje të regjistruara.' => 'No check-in or check-out events recorded.',
            'Nuk mund të kryhet check-in: dhoma duhet të jetë e lirë dhe gati për mysafirin.' => 'Check-in cannot be completed: the room must be available and ready for the guest.',
            'Check-in lejohet nga data e mbërritjes deri para datës së largimit.' => 'Check-in is allowed from the arrival date until the departure date.',
            'Dhoma' => 'Room',
            'Punonjësi' => 'Staff member',
            'Shënime' => 'Notes',
            'Pasqyra e ditës' => "Today's overview",
            'Rezervim i ri' => 'New reservation',
            'Veprime të shpejta' => 'Quick actions',
            'kërkesa në pritje' => 'pending requests',
            'Shiko rezervimet në pritje' => 'Review pending reservations',
            'Gjendja e dhomave' => 'Room status',
            'Menaxho pastrimin dhe mirëmbajtjen' => 'Manage housekeeping and maintenance',
            'Kontrollo datat' => 'Check dates',
            'Gjej dhoma të lira për mysafirët' => 'Find available rooms for guests',
            'Dhoma të zëna' => 'Occupied rooms',
            'zënie' => 'occupancy',
            'në mirëmbajtje' => 'under maintenance',
            'Mbërritje sot' => 'Arrivals today',
            'rezervime presin konfirmim' => 'reservations awaiting confirmation',
            'Largime sot' => 'Departures today',
            'me vonesë pa check-out' => 'overdue without check-out',
            'Asnjë vonesë' => 'No overdue departures',
            'Të ardhurat e muajit' => 'Revenue this month',
            'Nga pagesat e regjistruara' => 'From recorded payments',
            'Nuk ka mbërritje sot.' => 'No arrivals today.',
            'Nuk ka largime sot.' => 'No departures today.',
            'Vonesë që nga' => 'Overdue since',
            'Të ardhurat (6 muajt e fundit)' => 'Revenue (last 6 months)',
            'Ende pa pagesa.' => 'No payments yet.',
            'Rregullat e çmimeve' => 'Pricing rules',
            'Tarifat zbatohen për çdo natë; përputhjet zgjidhen sipas përparësisë më të lartë.' => 'Rates apply per night; when rules overlap, the highest priority wins.',
            'Krijo rregull tarife' => 'Create a rate rule',
            'Fillon (periudha/sezoni)' => 'Starts (period/season)',
            'Mënyra e tarifimit' => 'Pricing method',
            'Vendos çmim fiks për natë' => 'Set a fixed nightly price',
            'Rrit çmimin bazë me përqindje' => 'Increase the base price by a percentage',
            'Ul çmimin bazë me përqindje' => 'Decrease the base price by a percentage',
            'Çmimi ose përqindja' => 'Price or percentage',
            'Ditët kur zbatohet' => 'Applicable weekdays',
            'Përparësia (0–1000)' => 'Priority (0–1000)',
            'Përparësia' => 'Priority',
            'Për çdo natë zbatohet vetëm një rregull: ai me përparësinë më të lartë. Rregulli tarifor dhe zbritjet nuk bashkohen; pas tarifimit zgjidhet zbritja më e madhe mes ofertës dhe mysafirit të kthyer.' => 'Only one rate rule applies per night: the matching rule with the highest priority. Rate rules do not combine with discounts; after rates are applied, the larger of the promotion or returning guest discount is used.',
            'Ruaj rregullin' => 'Save rule',
            'Rregullat ekzistuese' => 'Existing rules',
            'Nuk ka rregulla tarifore.' => 'No pricing rules have been created.',
            'Çmim fiks për natë' => 'Fixed nightly rate',
            'Rritje e çmimit bazë' => 'Base price increase',
            'Ulja e çmimit bazë' => 'Base price decrease',
            'Çaktivizo' => 'Deactivate',
            'Aktivizo' => 'Activate',
            'Ndrysho' => 'Edit',
            'Ruaj ndryshimet' => 'Save changes',
            'E hënë' => 'Monday', 'E martë' => 'Tuesday', 'E mërkurë' => 'Wednesday', 'E enjte' => 'Thursday', 'E premte' => 'Friday', 'E shtunë' => 'Saturday', 'E diel' => 'Sunday',
            'Përmbledhja e çmimit' => 'Price summary',
            'Përllogaritja e qëndrimit' => 'Stay price breakdown',
            'Data' => 'Date',
            'Çmimi bazë' => 'Base price',
            'Çmimi për natë' => 'Price per night',
            'Rregulli' => 'Rule',
            'Nëntotali para zbritjes' => 'Subtotal before discount',
            'Zbritja' => 'Discount',
            'Totali për dhomën' => 'Room total',
            'Aplikohet vetëm një zbritje: oferta ose zbritja e mysafirit të kthyer, cilado që është më e madhe.' => 'Only one discount applies: the promotion or returning guest discount, whichever is higher.',
            'Aktive' => 'Active',
            'Çaktivizuar' => 'Inactive',
            'Lloji i dhomës' => 'Room type',
            'Të gjitha llojet' => 'All room types',
            'Emri' => 'Name',
            'Zbritje për mysafir të kthyer (10%)' => 'Returning guest discount (10%)',
            'Emri është i detyrueshëm (maksimumi 120 karaktere).' => 'Name is required (maximum 120 characters).',
            'Zgjidh një periudhë të vlefshme.' => 'Choose a valid date range.',
            'Zgjidh mënyrën e çmimit.' => 'Choose a pricing method.',
            'Shkruaj çmim të vlefshëm me maksimum dy shifra dhjetore.' => 'Enter a valid price with up to two decimal places.',
            'Ulja duhet të jetë mbi 0% dhe jo më shumë se 100%.' => 'Decrease must be greater than 0% and no more than 100%.',
            'Rritja duhet të jetë mbi 0% dhe jo më shumë se 500%.' => 'Increase must be greater than 0% and no more than 500%.',
            'Çmimi fiks nuk mund të jetë negativ.' => 'Fixed price cannot be negative.',
            'Përparësia duhet të jetë numër nga 0 deri në 1000.' => 'Priority must be a number from 0 to 1000.',
            'Zgjidh të paktën një ditë të javës.' => 'Select at least one weekday.',
            'Rregulli i çmimit nuk u gjet.' => 'Pricing rule not found.',
            'Nuk keni leje për të menaxhuar çmimet.' => 'You are not allowed to manage pricing.',
            'Lloji i dhomës nuk është i vlefshëm.' => 'Room type is invalid.',
            'ADMINISTRIMI' => 'ADMINISTRATION',
            'Mbaron' => 'Ends',
            'netë' => 'nights',
        ];
        return $dictionary[$text] ?? $text;
    }
}

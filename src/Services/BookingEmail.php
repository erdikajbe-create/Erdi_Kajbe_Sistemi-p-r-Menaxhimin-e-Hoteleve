<?php

declare(strict_types=1);

namespace HotelHub\Services;

use DateTimeImmutable;

final readonly class BookingEmail
{
    private function __construct(
        public string $subject,
        public string $text,
        public string $html,
    ) {}

    public function send(EmailSender $mailer, string $recipient): void
    {
        if ($mailer instanceof HtmlEmailSender) {
            $mailer->sendHtml($recipient, $this->subject, $this->text, $this->html);
        } else {
            $mailer->send($recipient, $this->subject, $this->text);
        }
    }

    public static function compose(array $booking, string $event, bool $hall = false): self
    {
        $en = ($booking['booking_language'] ?? 'sq') === 'en';
        $lang = $en ? 'en' : 'sq';
        $t = static fn (string $sq, string $english): string => $en ? $english : $sq;
        $date = static function (string $value, bool $time = false) use ($en): string {
            $d = new DateTimeImmutable($value);
            $months = ['', 'janar', 'shkurt', 'mars', 'prill', 'maj', 'qershor', 'korrik', 'gusht', 'shtator', 'tetor', 'nëntor', 'dhjetor'];
            $day = $en ? $d->format('j F Y') : $d->format('j') . ' ' . $months[(int) $d->format('n')] . ' ' . $d->format('Y');
            return $day . ($time ? ' · ' . $d->format('H:i') : '');
        };

        $code = (string) $booking['code'];
        $name = trim((string) ($booking[$hall ? 'organizer_name' : 'first_name'] ?? ''));
        $greeting = $t('Përshëndetje', 'Hello') . ($name === '' ? '' : ' ' . $name) . ',';
        $title = match ($event) {
            'confirmed' => $hall ? $t('Rezervimi i sallës u konfirmua', 'Hall booking confirmed') : $t('Rezervimi i dhomës u konfirmua', 'Room reservation confirmed'),
            'rejected' => $hall ? $t('Kërkesa për sallën u refuzua', 'Hall booking request declined') : $t('Kërkesa për dhomën u refuzua', 'Room reservation request declined'),
            'cancelled' => $hall ? $t('Rezervimi i sallës u anulua', 'Hall booking cancelled') : $t('Rezervimi i dhomës u anulua', 'Room reservation cancelled'),
        };
        $message = match ($event) {
            'confirmed' => $hall
                ? $t('Faleminderit që zgjodhët Hotel Erdi për eventin tuaj. Salla është rezervuar për orarin e mëposhtëm.', 'Thank you for choosing Hotel Erdi for your event. We have reserved the hall for the times shown below.')
                : $t('Faleminderit që zgjodhët Hotel Erdi. Kemi kënaqësinë t’ju konfirmojmë qëndrimin tuaj.', 'Thank you for choosing Hotel Erdi. We are delighted to confirm your stay.'),
            'rejected' => $hall
                ? $t('Faleminderit për interesimin tuaj. Na vjen keq që nuk mund ta rezervojmë sallën për eventin tuaj në orarin e kërkuar.', 'Thank you for your interest in Hotel Erdi. We are sorry we cannot accommodate your event at the requested time.')
                : $t('Faleminderit për interesimin tuaj. Na vjen keq që nuk mund t’ju mirëpresim në datat e kërkuara.', 'Thank you for your interest in Hotel Erdi. We are sorry we cannot accommodate your stay on the requested dates.'),
            'cancelled' => $t('Ju njoftojmë se rezervimi i mëposhtëm është anuluar.', 'The reservation shown below has been cancelled.'),
        };
        $reason = $event === 'rejected' ? trim((string) $booking['rejection_reason']) : '';
        $reasonLabel = $t('Arsyeja e refuzimit', 'Reason for declining your request');
        $rows = [$t('Kodi i rezervimit', 'Booking reference') => $code];
        if ($hall) {
            $rows += [
                $t('Eventi', 'Event') => $booking['title'],
                $t('Salla', 'Hall') => $booking['space_name'],
                $t('Fillimi', 'Start') => $date($booking['starts_at'], true),
                $t('Përfundimi', 'End') => $date($booking['ends_at'], true),
                $t('Pjesëmarrës', 'Attendees') => $booking['attendees'],
            ];
        } else {
            $rows += [
                $t('Dhoma', 'Room') => trim($booking['room_number'] . ' · ' . $booking['room_type_name']),
                $t('Mbërritja', 'Check-in') => $date($booking['check_in']) . $t(' · nga ora 14:00', ' · from 14:00'),
                $t('Largimi', 'Check-out') => $date($booking['check_out']) . $t(' · deri në 11:00', ' · by 11:00'),
                $t('Mysafirë', 'Guests') => (int) $booking['adults'] + (int) $booking['children'],
            ];
        }
        if ($event === 'confirmed' && (float) $booking['total_amount'] > 0) {
            $rows[$hall ? $t('Totali i eventit', 'Event total') : $t('Totali i qëndrimit', 'Stay total')] =
                number_format((float) $booking['total_amount'], 2, $en ? '.' : ',', $en ? ',' : '.') . ' EUR';
        }
        $help = $event === 'rejected'
            ? $t('Nëse dëshironi të shqyrtojmë data ose mundësi të tjera, përgjigjuni këtij emaili. Ekipi ynë do t’ju ndihmojë me kënaqësi.', 'Please reply to this email if you would like us to check other dates or suggest alternatives. Our team will be happy to help.')
            : $t('Për çdo pyetje, përgjigjuni këtij emaili duke përmendur kodin e rezervimit.', 'If you have any questions, please reply to this email with your booking reference.');
        $regards = $t('Me respekt,', 'Kind regards,');
        $team = $t('Recepsioni i Hotel Erdi', 'Hotel Erdi Reception');
        $text = "$greeting\n\n$title\n$message\n\n";
        if ($reason !== '') $text .= "$reasonLabel\n$reason\n\n";
        foreach ($rows as $label => $value) $text .= "$label: $value\n";
        $text .= "\n$help\n\n$regards\n$team\n";

        $escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ob_start();
        require dirname(__DIR__, 2) . '/views/emails/booking.php';
        return new self("$title · $code | Hotel Erdi", $text, (string) ob_get_clean());
    }
}

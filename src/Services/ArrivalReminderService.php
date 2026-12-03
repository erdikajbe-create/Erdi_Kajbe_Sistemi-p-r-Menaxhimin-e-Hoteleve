<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\ArrivalReminderRepository;
use RuntimeException;
use Throwable;

final readonly class ArrivalReminderService
{
    public function __construct(private ArrivalReminderRepository $reminders, private SmtpMailer $mailer, private string $hotelAddress = 'Hotel Erdi') {}

    /** @return array{sent:int,failed:int} */
    public function sendDue(?string $today = null): array
    {
        $arrival = (new \DateTimeImmutable($today ?? 'today'))->modify('+1 day')->format('Y-m-d');
        $sent = 0;
        $failed = 0;
        foreach ($this->reminders->due($arrival) as $row) {
            $id = (int) $row['id'];
            $recipient = trim((string) ($row['email'] ?? ''));
            if (!$this->reminders->claim($id, $recipient)) continue;
            try {
                if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException('Guest email address is invalid.');
                }
                $english = ($row['email_language'] ?? 'sq') === 'en';
                $subject = $english ? 'A reminder about your arrival at Hotel Erdi' : 'Kujtesë për mbërritjen tuaj në Hotel Erdi';
                $body = $english
                    ? sprintf("Hello %s,\n\nWe look forward to welcoming you tomorrow at Hotel Erdi.\nBooking code: %s\nRoom: %s\nArrival: %s\nDeparture: %s\nAddress: %s\nFor directions, please contact reception.\n", $row['first_name'], $row['code'], $row['room_number'], $row['check_in'], $row['check_out'], $this->hotelAddress)
                    : sprintf("Përshëndetje %s,\n\nJu presim nesër në Hotel Erdi.\nKodi i rezervimit: %s\nDhoma: %s\nMbërritja: %s\nLargimi: %s\nAdresa: %s\nPër udhëzime, kontaktoni recepsionin.\n", $row['first_name'], $row['code'], $row['room_number'], $row['check_in'], $row['check_out'], $this->hotelAddress);
                $this->mailer->send($recipient, $subject, $body);
                $this->reminders->complete($id);
                $sent++;
            } catch (Throwable $exception) {
                $this->reminders->fail($id, $exception->getMessage());
                error_log('HotelHub arrival reminder failed (reservation ' . $id . ').');
                $failed++;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }
}

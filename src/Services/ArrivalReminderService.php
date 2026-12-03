<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\ArrivalReminderRepository;
use Throwable;

final readonly class ArrivalReminderService
{
    public function __construct(private ArrivalReminderRepository $reminders, private SmtpMailer $mailer, private string $hotelAddress = 'Hotel Erdi')
    {
    }

    public function sendDue(?string $today = null): array
    {
        $arrival = (new \DateTimeImmutable($today ?? 'today'))->modify('+1 day')->format('Y-m-d');
        $sent = 0;
        $failed = 0;
        foreach ($this->reminders->due($arrival) as $row) {
            if (!$this->reminders->claim((int) $row['id'])) continue;
            try {
                $this->mailer->send(
                    (string) $row['email'],
                    'Kujtesë për mbërritjen tuaj në Hotel Erdi',
                    sprintf(
                        "Përshëndetje %s,\n\nJu presim nesër në Hotel Erdi.\nKodi: %s\nDhoma: %s\nMbërritja: %s\nLargimi: %s\nAdresa: %s\nPër udhëzime shtesë kontaktoni recepsionin.\n",
                        $row['first_name'], $row['code'], $row['room_number'], $row['check_in'], $row['check_out'], $this->hotelAddress,
                    ),
                );
                $this->reminders->complete((int) $row['id']);
                $sent++;
            } catch (Throwable $exception) {
                $this->reminders->fail((int) $row['id'], $exception->getMessage());
                error_log('HotelHub arrival reminder failed for reservation ' . $row['id'] . ': ' . $exception->getMessage());
                $failed++;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }
}

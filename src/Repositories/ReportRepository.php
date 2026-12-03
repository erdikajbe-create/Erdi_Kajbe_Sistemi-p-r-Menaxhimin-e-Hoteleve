<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class ReportRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array{reservations: int, pending: int, cancelled: int, revenue: string, occupied_nights: int, room_nights: int} */
    public function summary(string $from, string $to, int $days): array
    {
        $statement = $this->pdo->prepare(
            "SELECT "
            . '(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_a AND check_in <= :to_a) AS reservations, '
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_b AND check_in <= :to_b AND status = 'pending') AS pending, "
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_c AND check_in <= :to_c AND status = 'cancelled') AS cancelled, "
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_n AND check_in <= :to_n AND status = 'no_show') AS no_shows, "
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_all AND check_in <= :to_all AND status IN ('confirmed','checked_in','checked_out','cancelled','no_show')) AS eligible, "
            . '(SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= :from_ts AND paid_at < :to_ts) AS revenue, '
            . "(SELECT COALESCE(SUM(DATEDIFF(LEAST(check_out, DATE_ADD(:to_d, INTERVAL 1 DAY)), GREATEST(check_in, :from_d))), 0) FROM reservations WHERE status NOT IN ('cancelled','no_show') AND check_in < DATE_ADD(:to_e, INTERVAL 1 DAY) AND check_out > :from_e) AS occupied_nights, "
            . "(SELECT COUNT(*) FROM rooms WHERE status <> 'maintenance') * :days AS room_nights",
        );
        $statement->execute([
            'from_a' => $from, 'to_a' => $to, 'from_b' => $from, 'to_b' => $to,
            'from_c' => $from, 'to_c' => $to, 'from_n' => $from, 'to_n' => $to,
            'from_all' => $from, 'to_all' => $to, 'from_ts' => $from . ' 00:00:00',
            'to_ts' => (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            'to_d' => $to, 'from_d' => $from, 'to_e' => $to, 'from_e' => $from, 'days' => $days,
        ]);
        $row = $statement->fetch();
        return [
            'reservations' => (int) $row['reservations'], 'pending' => (int) $row['pending'],
            'cancelled' => (int) $row['cancelled'], 'revenue' => (string) $row['revenue'],
            'no_shows' => (int) $row['no_shows'], 'eligible' => (int) $row['eligible'],
            'occupied_nights' => (int) $row['occupied_nights'], 'room_nights' => (int) $row['room_nights'],
        ];
    }

    /** @return list<array{month: string, amount: string, count: int}> */
    public function revenueByMonth(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS month, SUM(amount) AS amount, COUNT(*) AS count "
            . 'FROM payments WHERE paid_at >= :from_ts AND paid_at < :to_ts GROUP BY month ORDER BY month',
        );
        $statement->execute([
            'from_ts' => $from . ' 00:00:00',
            'to_ts' => (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
        ]);
        return $statement->fetchAll();
    }
}

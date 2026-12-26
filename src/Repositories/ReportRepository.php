<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class ReportRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array{summary:array<string,int|string>,rows:list<array<string,mixed>>} */
    public function receivablesOverview(int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $summary = $this->pdo->query(
            "SELECT COUNT(*) AS open_count, COALESCE(SUM(i.balance), 0) AS open_total, "
            . "COALESCE(SUM(r.check_out < CURRENT_DATE), 0) AS overdue_count, "
            . "COALESCE(SUM(IF(r.check_out < CURRENT_DATE, i.balance, 0)), 0) AS overdue_total, "
            . "COALESCE(SUM(IF(DATEDIFF(CURRENT_DATE, r.check_out) BETWEEN 1 AND 7, 1, 0)), 0) AS age_1_7_count, "
            . "COALESCE(SUM(IF(DATEDIFF(CURRENT_DATE, r.check_out) BETWEEN 1 AND 7, i.balance, 0)), 0) AS age_1_7_total, "
            . "COALESCE(SUM(IF(DATEDIFF(CURRENT_DATE, r.check_out) BETWEEN 8 AND 30, 1, 0)), 0) AS age_8_30_count, "
            . "COALESCE(SUM(IF(DATEDIFF(CURRENT_DATE, r.check_out) BETWEEN 8 AND 30, i.balance, 0)), 0) AS age_8_30_total, "
            . "COALESCE(SUM(IF(DATEDIFF(CURRENT_DATE, r.check_out) > 30, 1, 0)), 0) AS age_30_plus_count, "
            . "COALESCE(SUM(IF(DATEDIFF(CURRENT_DATE, r.check_out) > 30, i.balance, 0)), 0) AS age_30_plus_total "
            . "FROM v_invoice i JOIN reservations r ON r.id = i.reservation_id "
            . "WHERE i.balance > 0 AND r.status IN ('confirmed','checked_in','checked_out')",
        )->fetch() ?: [];
        $rows = $this->pdo->query(
            "SELECT r.id AS reservation_id, r.code, r.check_in, r.check_out, r.status, "
            . "CONCAT(g.first_name, ' ', g.last_name) AS guest_name, rm.number AS room_number, i.balance, "
            . "(r.check_out < CURRENT_DATE) AS is_overdue "
            . "FROM v_invoice i JOIN reservations r ON r.id = i.reservation_id "
            . "JOIN guests g ON g.id = r.guest_id JOIN rooms rm ON rm.id = r.room_id "
            . "WHERE i.balance > 0 AND r.status IN ('confirmed','checked_in','checked_out') "
            . "ORDER BY (r.check_out < CURRENT_DATE) DESC, r.check_out ASC, i.balance DESC LIMIT {$limit}",
        )->fetchAll();

        return [
            'summary' => [
                'count' => (int) ($summary['open_count'] ?? 0), 'total' => (string) ($summary['open_total'] ?? '0.00'),
                'overdue_count' => (int) ($summary['overdue_count'] ?? 0), 'overdue_total' => (string) ($summary['overdue_total'] ?? '0.00'),
                'age_1_7_count' => (int) ($summary['age_1_7_count'] ?? 0), 'age_1_7_total' => (string) ($summary['age_1_7_total'] ?? '0.00'),
                'age_8_30_count' => (int) ($summary['age_8_30_count'] ?? 0), 'age_8_30_total' => (string) ($summary['age_8_30_total'] ?? '0.00'),
                'age_30_plus_count' => (int) ($summary['age_30_plus_count'] ?? 0), 'age_30_plus_total' => (string) ($summary['age_30_plus_total'] ?? '0.00'),
            ],
            'rows' => $rows,
        ];
    }

    /** @return array{reservations:int,pending:int,cancelled:int,no_shows:int,eligible:int,revenue:string,payment_count:int,occupied_nights:int,room_nights:int} */
    public function summary(string $from, string $to, int $days): array
    {
        $statement = $this->pdo->prepare(
            'SELECT '
            . '(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_a AND check_in <= :to_a) AS reservations, '
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_b AND check_in <= :to_b AND status = 'pending') AS pending, "
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_c AND check_in <= :to_c AND status = 'cancelled') AS cancelled, "
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_n AND check_in <= :to_n AND status = 'no_show') AS no_shows, "
            . "(SELECT COUNT(*) FROM reservations WHERE check_in >= :from_all AND check_in <= :to_all AND status IN ('confirmed','checked_in','checked_out','cancelled','no_show')) AS eligible, "
            . '(SELECT COALESCE(SUM(amount), 0) FROM net_payments WHERE paid_at >= :from_ts AND paid_at < :to_ts) AS revenue, '
            . '(SELECT COUNT(*) FROM net_payments WHERE paid_at >= :from_count AND paid_at < :to_count) AS payment_count, '
            . "(SELECT COALESCE(SUM(DATEDIFF(LEAST(check_out, DATE_ADD(:to_d, INTERVAL 1 DAY)), GREATEST(check_in, :from_d))), 0) FROM reservations WHERE status IN ('confirmed','checked_in','checked_out') AND check_in < DATE_ADD(:to_e, INTERVAL 1 DAY) AND check_out > :from_e) AS occupied_nights, "
            . '(SELECT COUNT(*) FROM rooms) * :days AS room_nights',
        );
        $statement->execute([
            'from_a' => $from, 'to_a' => $to,
            'from_b' => $from, 'to_b' => $to,
            'from_c' => $from, 'to_c' => $to,
            'from_n' => $from, 'to_n' => $to,
            'from_all' => $from, 'to_all' => $to,
            'from_ts' => $from . ' 00:00:00',
            'to_ts' => (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            'from_count' => $from . ' 00:00:00',
            'to_count' => (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            'to_d' => $to, 'from_d' => $from,
            'to_e' => $to, 'from_e' => $from, 'days' => $days,
        ]);
        $row = $statement->fetch() ?: [];

        return [
            'reservations' => (int) ($row['reservations'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
            'cancelled' => (int) ($row['cancelled'] ?? 0),
            'revenue' => (string) ($row['revenue'] ?? '0.00'),
            'no_shows' => (int) ($row['no_shows'] ?? 0),
            'eligible' => (int) ($row['eligible'] ?? 0),
            'payment_count' => (int) ($row['payment_count'] ?? 0),
            'occupied_nights' => (int) ($row['occupied_nights'] ?? 0),
            'room_nights' => (int) ($row['room_nights'] ?? 0),
        ];
    }

    /** @return list<array{status:string,count:int}> */
    public function reservationsByStatus(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            'SELECT status, COUNT(*) AS count FROM reservations '
            . 'WHERE check_in >= :from_date AND check_in <= :to_date '
            . "GROUP BY status ORDER BY FIELD(status, 'pending','confirmed','checked_in','checked_out','cancelled','no_show')",
        );
        $statement->execute(['from_date' => $from, 'to_date' => $to]);

        return array_map(static fn (array $row): array => [
            'status' => (string) $row['status'], 'count' => (int) $row['count'],
        ], $statement->fetchAll());
    }

    /** @return list<array{method:string,amount:string,count:int}> */
    public function paymentsByMethod(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            'SELECT method, SUM(amount) AS amount, COUNT(*) AS count FROM net_payments '
            . 'WHERE paid_at >= :from_ts AND paid_at < :to_ts GROUP BY method ORDER BY amount DESC, method',
        );
        $statement->execute([
            'from_ts' => $from . ' 00:00:00',
            'to_ts' => (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
        ]);

        return array_map(static fn (array $row): array => [
            'method' => (string) $row['method'], 'amount' => (string) $row['amount'], 'count' => (int) $row['count'],
        ], $statement->fetchAll());
    }

    /** @return list<array{name:string,quantity:int,revenue:string,line_items:int}> */
    public function popularServices(string $from, string $to, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $statement = $this->pdo->prepare(
            'SELECT s.name, SUM(rs.quantity) AS quantity, '
            . 'SUM(rs.quantity * rs.unit_price) AS revenue, COUNT(*) AS line_items '
            . 'FROM reservation_service rs JOIN services s ON s.id = rs.service_id '
            . 'WHERE rs.added_at >= :from_ts AND rs.added_at < :to_ts '
            . 'GROUP BY s.id, s.name ORDER BY quantity DESC, revenue DESC, s.name LIMIT ' . $limit,
        );
        $statement->execute([
            'from_ts' => $from . ' 00:00:00',
            'to_ts' => (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
        ]);

        return array_map(static fn (array $row): array => [
            'name' => (string) $row['name'], 'quantity' => (int) $row['quantity'],
            'revenue' => (string) $row['revenue'], 'line_items' => (int) $row['line_items'],
        ], $statement->fetchAll());
    }

    /** @return list<array{month:string,amount:string,count:int}> */
    public function revenueByMonth(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS month, SUM(amount) AS amount, COUNT(*) AS count "
            . 'FROM net_payments WHERE paid_at >= :from_ts AND paid_at < :to_ts GROUP BY month ORDER BY month',
        );
        $statement->execute([
            'from_ts' => $from . ' 00:00:00',
            'to_ts' => (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
        ]);

        return array_map(static fn (array $row): array => [
            'month' => (string) $row['month'], 'amount' => (string) $row['amount'], 'count' => (int) $row['count'],
        ], $statement->fetchAll());
    }
}

<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use DateTimeImmutable;
use PDO;

final readonly class EventFinancialRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function eventTypes(): array
    {
        return $this->pdo->query('SELECT DISTINCT event_type FROM event_bookings ORDER BY event_type')->fetchAll(PDO::FETCH_COLUMN);
    }

    public function report(array $filters): array
    {
        [$where, $params] = $this->where($filters);
        $toExclusive = (new DateTimeImmutable($filters['to']))->modify('+1 day')->format('Y-m-d 00:00:00');
        $params += ['from_ts' => $filters['from'] . ' 00:00:00', 'to_ts' => $toExclusive];

        $bookings = $this->pdo->prepare(
            "SELECT COUNT(*) AS event_count, "
            . "SUM(b.status='cancelled') AS cancellations, "
            . "SUM(b.status='inquiry') AS inquiries, SUM(b.status='offered') AS offered, "
            . "SUM(b.status='pending') AS pending, SUM(b.status='confirmed') AS confirmed, "
            . "SUM(b.status='in_progress') AS in_progress, SUM(b.status='completed') AS completed, "
            . "SUM(IF(b.status IN ('confirmed','in_progress','completed'), b.total_amount, 0)) AS revenue "
            . 'FROM event_bookings b ' . $where,
        );
        $bookings->execute($params);
        $statusSummary = $bookings->fetch() ?: [];

        $payments = $this->pdo->prepare('SELECT COALESCE(SUM(p.amount),0) FROM event_booking_payments p JOIN event_bookings b ON b.id=p.booking_id ' . $where);
        $payments->execute($params);
        $collected = (string) $payments->fetchColumn();

        $advances = $this->pdo->prepare(
            'SELECT COALESCE(SUM(p.amount),0) FROM event_booking_payments p JOIN event_bookings b ON b.id=p.booking_id '
            . $where . ' AND p.paid_at < b.starts_at',
        );
        $advances->execute($params);
        $advanceAmount = (string) $advances->fetchColumn();

        $costs = $this->pdo->prepare('SELECT COALESCE(SUM(c.amount),0) FROM event_costs c JOIN event_bookings b ON b.id=c.booking_id ' . $where);
        $costs->execute($params);
        $costTotal = (string) $costs->fetchColumn();

        $overdue = $this->pdo->prepare(
            "SELECT COUNT(*) AS count, COALESCE(SUM(i.amount),0) AS amount FROM event_payment_installments i "
            . 'JOIN event_bookings b ON b.id=i.booking_id ' . $where . " AND i.status='due' AND i.due_date<CURRENT_DATE",
        );
        $overdue->execute($params);
        $overdueSummary = $overdue->fetch() ?: ['count' => 0, 'amount' => '0.00'];

        $balanceParams = $params;
        $balanceParams['paid_from_ts'] = $filters['from'] . ' 00:00:00';
        $balanceParams['paid_to_ts'] = $toExclusive;
        $spacePaidJoin = "LEFT JOIN (SELECT booking_id,SUM(amount) paid_amount FROM event_booking_payments GROUP BY booking_id) p ON p.booking_id=b.id ";
        $balanceSql = "SELECT COALESCE(SUM(GREATEST(b.total_amount-COALESCE(p.paid_amount,0),0)),0) FROM event_bookings b "
            . $spacePaidJoin . $where . " AND b.status IN ('confirmed','in_progress','completed')";
        $balanceQuery = $this->pdo->prepare($balanceSql);
        $balanceQuery->execute($params);
        $openBalance = (string) $balanceQuery->fetchColumn();

        $bySpaceQuery = $this->pdo->prepare(
            "SELECT s.id AS space_id,s.name AS space_name,COUNT(b.id) AS event_count, "
            . "COALESCE(SUM(IF(b.status IN ('confirmed','in_progress','completed'),b.total_amount,0)),0) AS revenue, "
            . 'COALESCE(SUM(p.paid_amount),0) AS collected '
            . 'FROM event_spaces s LEFT JOIN event_bookings b ON b.space_id=s.id AND ' . $this->bookingConditions($filters) . ' '
            . $spacePaidJoin . 'GROUP BY s.id ORDER BY revenue DESC,s.name',
        );
        $bySpaceQuery->execute($params + ['from_ts' => $filters['from'] . ' 00:00:00', 'to_ts' => $toExclusive]);
        $bySpace = $bySpaceQuery->fetchAll();

        $byMonthQuery = $this->pdo->prepare(
            "SELECT DATE_FORMAT(b.starts_at,'%Y-%m') AS month, "
            . "SUM(IF(b.status IN ('confirmed','in_progress','completed'),b.total_amount,0)) AS revenue, COUNT(*) AS event_count "
            . 'FROM event_bookings b ' . $where . ' GROUP BY month ORDER BY month',
        );
        $byMonthQuery->execute($params);
        $byMonth = $byMonthQuery->fetchAll();

        $paidPerBooking = '(SELECT booking_id,SUM(amount) AS paid_amount FROM event_booking_payments GROUP BY booking_id) p';
        $topQuery = $this->pdo->prepare(
            'SELECT b.id,b.code,b.title,b.event_type,b.status,b.starts_at,b.total_amount,s.name AS space_name,COALESCE(p.paid_amount,0) AS collected '
            . 'FROM event_bookings b JOIN event_spaces s ON s.id=b.space_id LEFT JOIN ' . $paidPerBooking . ' ON p.booking_id=b.id '
            . $where . " AND b.status IN ('confirmed','in_progress','completed') ORDER BY b.total_amount DESC,b.starts_at DESC LIMIT 10",
        );
        $topQuery->execute($params);
        $topEvents = $topQuery->fetchAll();

        $balancesQuery = $this->pdo->prepare(
            'SELECT b.id,b.code,b.title,b.event_type,b.status,b.starts_at,b.total_amount,s.name AS space_name,COALESCE(p.paid_amount,0) AS collected, '
            . 'GREATEST(b.total_amount-COALESCE(p.paid_amount,0),0) AS balance '
            . 'FROM event_bookings b JOIN event_spaces s ON s.id=b.space_id LEFT JOIN ' . $paidPerBooking . ' ON p.booking_id=b.id '
            . $where . " AND b.status IN ('confirmed','in_progress','completed') AND b.total_amount>COALESCE(p.paid_amount,0) "
            . 'ORDER BY balance DESC,b.starts_at LIMIT 100',
        );
        $balancesQuery->execute($params);
        $openBalances = $balancesQuery->fetchAll();

        $activeSpaceQuery = $this->pdo->prepare('SELECT COUNT(*) FROM event_spaces s WHERE s.status=\'active\'' . (isset($filters['space_id']) ? ' AND s.id=:space_id' : ''));
        $activeSpaceQuery->execute(isset($filters['space_id']) ? ['space_id' => $filters['space_id']] : []);
        $activeSpaces = (int) $activeSpaceQuery->fetchColumn();
        $days = (int) (new DateTimeImmutable($filters['from']))->diff(new DateTimeImmutable($filters['to']))->format('%a') + 1;
        $periodHours = $activeSpaces * $days * 24;
        $usedHoursQuery = $this->pdo->prepare(
            "SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE,GREATEST(b.starts_at,:clip_from),LEAST(b.ends_at,:clip_to)))/60,0) "
            . 'FROM event_bookings b ' . $this->overlapWhere($filters),
        );
        $usedHoursQuery->execute($params + ['clip_from' => $filters['from'] . ' 00:00:00', 'clip_to' => $toExclusive]);
        $usedHours = (float) $usedHoursQuery->fetchColumn();

        return [
            'summary' => [
                'event_count' => (int) ($statusSummary['event_count'] ?? 0),
                'revenue' => (string) ($statusSummary['revenue'] ?? '0.00'),
                'collected' => $collected,
                'open_balance' => $openBalance,
                'advance_amount' => $advanceAmount,
                'overdue_installment_count' => (int) ($overdueSummary['count'] ?? 0),
                'overdue_installment_amount' => (string) ($overdueSummary['amount'] ?? '0.00'),
                'cost_total' => $costTotal,
                'net_profit' => number_format((float) ($statusSummary['revenue'] ?? 0) - (float) $costTotal, 2, '.', ''),
                'cancellations' => (int) ($statusSummary['cancellations'] ?? 0),
                'occupancy_percent' => $periodHours > 0 ? round(min(100, $usedHours / $periodHours * 100), 1) : 0.0,
                'used_hours' => round($usedHours, 1),
                'available_hours' => $periodHours,
            ],
            'statuses' => $statusSummary,
            'spaces' => $bySpace,
            'months' => $byMonth,
            'top_events' => $topEvents,
            'open_balances' => $openBalances,
        ];
    }

    private function where(array $filters): array
    {
        return ['WHERE ' . $this->bookingConditions($filters), array_filter([
            'from_ts' => $filters['from'] . ' 00:00:00',
            'to_ts' => (new DateTimeImmutable($filters['to']))->modify('+1 day')->format('Y-m-d 00:00:00'),
            'space_id' => $filters['space_id'] ?? null,
            'status' => $filters['status'] ?? null,
            'event_type' => $filters['event_type'] ?? null,
        ], static fn (mixed $value): bool => $value !== null)];
    }

    private function bookingConditions(array $filters): string
    {
        $clauses = ['b.starts_at >= :from_ts', 'b.starts_at < :to_ts'];
        if (isset($filters['space_id'])) $clauses[] = 'b.space_id = :space_id';
        if (isset($filters['status'])) $clauses[] = 'b.status = :status';
        if (isset($filters['event_type'])) $clauses[] = 'b.event_type = :event_type';
        return implode(' AND ', $clauses);
    }

    private function overlapWhere(array $filters): string
    {
        $clauses = ['b.starts_at < :to_ts', 'b.ends_at > :from_ts', "b.status IN ('confirmed','in_progress','completed')"];
        if (isset($filters['space_id'])) $clauses[] = 'b.space_id = :space_id';
        if (isset($filters['event_type'])) $clauses[] = 'b.event_type = :event_type';
        if (isset($filters['status'])) $clauses[] = 'b.status = :status';
        return 'WHERE ' . implode(' AND ', $clauses);
    }
}

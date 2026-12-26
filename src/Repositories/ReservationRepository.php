<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class ReservationRepository
{
    private const SELECT_DETAILS = 'SELECT res.id, res.confirm_by, res.code, res.guest_id, res.room_id, res.created_by, res.rejection_reason, '
        . "COALESCE(res.booking_language, gp.email_language, 'sq') AS booking_language, "
        . 'res.check_in, res.check_out, res.adults, res.children, res.status, res.total_amount, '
        . 'res.subtotal_amount, res.discount_percent, res.discount_amount, res.promotion_id, res.promotion_name, res.notes, '
        . 'res.created_at,res.is_vip,res.vip_reason,g.vip_status,g.first_name,g.last_name,g.email AS guest_email,g.phone AS guest_phone, '
        . 'g.document_number, g.user_id AS guest_user_id, r.number AS room_number, r.status AS room_status, '
        . "COALESCE(h.status, 'ready') AS housekeeping_status, "
        . 'rt.name AS room_type_name, rt.base_price, u.name AS created_by_name '
        . 'FROM reservations res '
        . 'JOIN guests g ON g.id = res.guest_id '
        . 'LEFT JOIN guest_preferences gp ON gp.user_id = g.user_id '
        . 'JOIN rooms r ON r.id = res.room_id '
        . 'LEFT JOIN room_housekeeping h ON h.room_id = r.id '
        . 'JOIN room_types rt ON rt.id = r.room_type_id '
        . 'LEFT JOIN users u ON u.id = res.created_by ';

    public function __construct(private PDO $pdo)
    {
    }

    public function countOverlaps(int $roomId, string $checkIn, string $checkOut, ?int $exceptId = null): int
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM reservations WHERE room_id = :room_id AND status NOT IN ('cancelled','no_show') "
            . 'AND check_in < :check_out AND check_out > :check_in AND id <> :except_id',
        );
        $statement->execute([
            'room_id' => $roomId,
            'check_out' => $checkOut,
            'check_in' => $checkIn,
            'except_id' => $exceptId ?? 0,
        ]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array{code: string, guest_id: int, room_id: int, created_by: ?int, check_in: string,
     *     check_out: string, adults: int, children: int, status: string, total_amount: string,
     *     subtotal_amount?: string, discount_percent?: string, discount_amount?: string,
     *     promotion_id?: ?int, promotion_name?: ?string, notes: ?string} $data
     */
    public function insert(array $data): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO reservations (code, guest_id, room_id, created_by, check_in, check_out, adults, '
            . 'children, status, subtotal_amount, discount_percent, discount_amount, promotion_id, promotion_name, total_amount, notes, booking_language) '
            . 'VALUES (:code, :guest_id, :room_id, :created_by, :check_in, :check_out, :adults, :children, '
            . ':status, :subtotal_amount, :discount_percent, :discount_amount, :promotion_id, :promotion_name, :total_amount, :notes, :booking_language)',
        );
        $statement->execute($data + [
            'subtotal_amount' => $data['total_amount'],
            'discount_percent' => '0.00',
            'discount_amount' => '0.00',
            'promotion_id' => null,
            'promotion_name' => null,
            'booking_language' => null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare(self::SELECT_DETAILS . 'WHERE res.id = :id');
        $statement->execute(['id' => $id]);
        $reservation = $statement->fetch();

        return $reservation === false ? null : $reservation;
    }

    public function arrivalForRoom(int $roomId, string $date): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT res.id, res.code, res.status, res.check_in, g.first_name, g.user_id AS guest_user_id, '
            . 'g.email AS guest_email, g.phone AS guest_phone, r.number AS room_number '
            . 'FROM reservations res JOIN guests g ON g.id = res.guest_id JOIN rooms r ON r.id = res.room_id '
            . "LEFT JOIN room_housekeeping h ON h.room_id = r.id WHERE res.room_id = :room_id AND res.check_in = :check_in AND res.status = 'confirmed' "
            . "AND r.status = 'available' AND COALESCE(h.status, 'ready') = 'ready' LIMIT 1",
        );
        $statement->execute(['room_id' => $roomId, 'check_in' => $date]);
        $reservation = $statement->fetch();
        return $reservation === false ? null : $reservation;
    }

    /**
     * Bllokon rreshtin e rezervimit që dy veprime paralele (p.sh. check-out dhe pagesë)
     * të mos lexojnë të njëjtin status/bilanc.
     */
    public function lock(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT res.id, res.confirm_by, res.room_id, r.room_type_id, res.status, res.adults, res.children, res.check_in, res.check_out, res.total_amount, '
            . 'res.subtotal_amount, res.discount_percent, res.discount_amount, res.promotion_id, res.promotion_name, '
            . 'g.user_id AS guest_user_id FROM reservations res JOIN guests g ON g.id = res.guest_id '
            . 'JOIN rooms r ON r.id = res.room_id '
            . 'WHERE res.id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $id]);
        $reservation = $statement->fetch();

        return $reservation === false ? null : $reservation;
    }

    public function updateStatus(int $id, string $status, ?string $cancellationReason = null, ?string $rejectionReason = null): void
    {
        $statement = $this->pdo->prepare('UPDATE reservations SET status = :status, cancellation_reason = :reason, rejection_reason = :rejection WHERE id = :id');
        $statement->execute(['status' => $status, 'reason' => $cancellationReason, 'rejection' => $rejectionReason, 'id' => $id]);
    }

    public function update(int $id, int $roomId, string $checkIn, string $checkOut, int $adults, int $children, string $subtotalAmount, string $discountPercent, string $discountAmount, string $totalAmount, ?string $notes, ?int $promotionId = null, ?string $promotionName = null): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE reservations SET room_id = :room_id, check_in = :check_in, check_out = :check_out, '
            . 'adults = :adults, children = :children, subtotal_amount = :subtotal_amount, '
            . 'discount_percent = :discount_percent, discount_amount = :discount_amount, '
            . 'total_amount = :total_amount, promotion_id = :promotion_id, promotion_name = :promotion_name, notes = :notes WHERE id = :id',
        );
        $statement->execute([
            'room_id' => $roomId,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => $adults,
            'children' => $children,
            'subtotal_amount' => $subtotalAmount,
            'discount_percent' => $discountPercent,
            'discount_amount' => $discountAmount,
            'total_amount' => $totalAmount,
            'notes' => $notes,
            'promotion_id' => $promotionId,
            'promotion_name' => $promotionName,
            'id' => $id,
        ]);
    }

    /**
     * @param array{status?: string, date?: string, q?: string, vip?: string} $filters
     * @return list<array<string, mixed>>
     */
    public function search(array $filters, ?int $guestUserId = null, ?int $limit = null, int $offset = 0): array
    {
        $where = [];
        $params = [];

        if ($guestUserId !== null) {
            $where[] = 'g.user_id = :guest_user_id';
            $params['guest_user_id'] = $guestUserId;
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'res.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['date'] ?? '') !== '') {
            // qëndrimet që përfshijnë datën: mbërrin atë ditë, është brenda ose largohet atë ditë
            $where[] = 'res.check_in <= :date_in AND res.check_out >= :date_out';
            $params['date_in'] = $filters['date'];
            $params['date_out'] = $filters['date'];
        }
        if (($filters['q'] ?? '') !== '') {
            $term = trim((string) $filters['q']);
            $escaped = str_replace(['\\\\', '%', '_'], ['\\\\\\\\', '\\\\%', '\\\\_'], $term);
            $where[] = "(res.code LIKE :q_code ESCAPE '\\\\' OR CONCAT(g.first_name, ' ', g.last_name) LIKE :q_name ESCAPE '\\\\' OR CAST(res.id AS CHAR) = :q_id OR r.number LIKE :q_room ESCAPE '\\\\')";
            $params['q_code'] = '%' . $escaped . '%';
            $params['q_name'] = '%' . $escaped . '%';
            $params['q_id'] = ctype_digit($term) ? (int) $term : -1;
            $params['q_room'] = '%' . $escaped . '%';
        }
        if (($filters['vip'] ?? '') === '1') {
            $where[] = '(res.is_vip = 1 OR g.vip_status = 1)';
        } elseif (($filters['vip'] ?? '') === '0') {
            $where[] = '(COALESCE(res.is_vip, 0) = 0 AND COALESCE(g.vip_status, 0) = 0)';
        }

        $sql = self::SELECT_DETAILS
            . ($where === [] ? '' : 'WHERE ' . implode(' AND ', $where) . ' ')
            . 'ORDER BY res.check_in DESC, res.id DESC';
        if ($limit !== null) $sql .= ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public function accountStats(int $userId): array
    {
        $statement = $this->pdo->prepare("SELECT COUNT(*) AS total,
            COALESCE(SUM(status='pending'),0) AS pending,
            COALESCE(SUM(check_in>=CURDATE() AND status NOT IN ('cancelled','no_show')),0) AS upcoming,
            COALESCE(SUM(paid),0) AS paid,
            COALESCE(SUM(IF(status='cancelled',0,GREATEST(total_amount+extras-paid,0))),0) AS balance
            FROM (SELECT r.status, r.check_in, r.total_amount,
                COALESCE((SELECT SUM(amount) FROM net_payments WHERE reservation_id=r.id),0) AS paid,
                COALESCE((SELECT SUM(quantity*unit_price) FROM reservation_service WHERE reservation_id=r.id),0) AS extras
                FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE g.user_id=?) summary");
        $statement->execute([$userId]);
        return $statement->fetch();
    }

    // ---- shërbimet (rreshtat e faturës) ----

    public function addService(int $reservationId, int $serviceId, int $quantity, string $unitPrice, int $userId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO reservation_service (reservation_id, service_id, quantity, unit_price, added_by) '
            . 'VALUES (:reservation_id, :service_id, :quantity, :unit_price, :added_by)',
        );
        $statement->execute([
            'reservation_id' => $reservationId,
            'service_id' => $serviceId,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'added_by' => $userId,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function services(int $reservationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT rs.id, s.name, rs.quantity, rs.unit_price, rs.quantity * rs.unit_price AS line_total, '
            . 'rs.added_at FROM reservation_service rs JOIN services s ON s.id = rs.service_id '
            . 'WHERE rs.reservation_id = :id ORDER BY rs.added_at, rs.id',
        );
        $statement->execute(['id' => $reservationId]);

        return $statement->fetchAll();
    }

    // ---- pagesat ----

    public function addPayment(int $reservationId, string $amount, string $method, ?string $reference, int $userId, ?string $idempotencyKey = null): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO payments (reservation_id, amount, method, reference, received_by, idempotency_key) '
            . 'VALUES (:reservation_id, :amount, :method, :reference, :received_by, :idempotency_key)',
        );
        $statement->execute([
            'reservation_id' => $reservationId,
            'amount' => $amount,
            'method' => $method,
            'reference' => $reference,
            'received_by' => $userId,
            'idempotency_key' => $idempotencyKey,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function paymentByIdempotencyKey(string $key): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, reservation_id, amount, method, reference, received_by FROM payments WHERE idempotency_key = :key LIMIT 1');
        $statement->execute(['key' => $key]);
        $payment = $statement->fetch();
        return $payment === false ? null : $payment;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function payments(int $reservationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.amount, p.method, p.reference, p.paid_at, u.name AS received_by_name, f.status AS refund_status '
            . 'FROM payments p LEFT JOIN payment_refunds f ON f.payment_id=p.id LEFT JOIN users u ON u.id = p.received_by '
            . 'WHERE p.reservation_id = :id ORDER BY p.paid_at, p.id',
        );
        $statement->execute(['id' => $reservationId]);

        return $statement->fetchAll();
    }

    /**
     * Shumat llogariten në MySQL me DECIMAL, pa float në PHP.
     *
     * @return array{services_total: string, paid_total: string}
     */
    public function totals(int $reservationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT '
            . '(SELECT COALESCE(SUM(quantity * unit_price), 0) FROM reservation_service WHERE reservation_id = :id_s) '
            . 'AS services_total, '
            . '(SELECT COALESCE(SUM(amount), 0) FROM net_payments WHERE reservation_id = :id_p) AS paid_total',
        );
        $statement->execute(['id_s' => $reservationId, 'id_p' => $reservationId]);
        $row = $statement->fetch();

        return [
            'services_total' => (string) $row['services_total'],
            'paid_total' => (string) $row['paid_total'],
        ];
    }
}

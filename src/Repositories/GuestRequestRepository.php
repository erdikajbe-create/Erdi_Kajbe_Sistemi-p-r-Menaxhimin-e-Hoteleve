<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class GuestRequestRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(int $userId, int $reservationId, string $category, string $message): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO guest_requests (user_id, reservation_id, category, message) '
            . 'VALUES (:user_id, :reservation_id, :category, :message)',
        );
        $statement->execute(['user_id' => $userId, 'reservation_id' => $reservationId, 'category' => $category, 'message' => $message]);
        return (int) $this->pdo->lastInsertId();
    }

    public function all(?int $userId = null): array
    {
        $sql = 'SELECT gr.*, u.name AS guest_name, r.code AS reservation_code, rm.number AS room_number '
            . 'FROM guest_requests gr JOIN users u ON u.id = gr.user_id '
            . 'JOIN reservations r ON r.id = gr.reservation_id JOIN rooms rm ON rm.id = r.room_id ';
        if ($userId !== null) $sql .= 'WHERE gr.user_id = :user_id ';
        $sql .= 'ORDER BY gr.created_at DESC, gr.id DESC LIMIT 300';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($userId === null ? [] : ['user_id' => $userId]);
        return $statement->fetchAll();
    }

    public function update(int $id, string $status, string $response, ?int $assignedTo): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE guest_requests SET status = :status, staff_response = :response, assigned_to = :assigned_to, '
            . "resolved_at = IF(:resolved = 1, CURRENT_TIMESTAMP, NULL) WHERE id = :id",
        );
        $statement->execute([
            'status' => $status, 'response' => $response === '' ? null : $response,
            'assigned_to' => $assignedTo, 'resolved' => $status === 'resolved' ? 1 : 0, 'id' => $id,
        ]);
        if ($statement->rowCount() > 0) return true;
        $check = $this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM guest_requests WHERE id = :id)');
        $check->execute(['id' => $id]);
        return (bool) $check->fetchColumn();
    }
}

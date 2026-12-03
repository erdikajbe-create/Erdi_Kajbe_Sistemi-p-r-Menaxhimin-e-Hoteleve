<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class ReviewRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function existsForReservation(int $reservationId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM reviews WHERE reservation_id = :id');
        $statement->execute(['id' => $reservationId]);
        return $statement->fetchColumn() !== false;
    }

    public function forReservations(array $reservationIds): array
    {
        if ($reservationIds === []) return [];
        $placeholders = implode(',', array_fill(0, count($reservationIds), '?'));
        $statement = $this->pdo->prepare(
            'SELECT reservation_id, rating, comment, approved, created_at FROM reviews WHERE reservation_id IN (' . $placeholders . ')',
        );
        $statement->execute(array_values($reservationIds));
        $reviews = [];
        foreach ($statement->fetchAll() as $review) $reviews[(int) $review['reservation_id']] = $review;
        return $reviews;
    }

    public function submit(int $reservationId, int $rating, string $comment): void
    {
        $statement = $this->pdo->prepare('INSERT INTO reviews (reservation_id, rating, comment) VALUES (:reservation_id, :rating, :comment)');
        $statement->execute(['reservation_id' => $reservationId, 'rating' => $rating, 'comment' => $comment]);
    }

    public function approve(int $id, int $moderatorId): void
    {
        $statement = $this->pdo->prepare('UPDATE reviews SET approved = 1, moderated_by = :moderator, moderated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $statement->execute(['moderator' => $moderatorId, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function all(bool $approvedOnly = false, int $limit = 100): array
    {
        $statement = $this->pdo->prepare(
            'SELECT rv.id, rv.reservation_id, rv.rating, rv.comment, rv.approved, rv.created_at, '
            . 'g.first_name, g.last_name, r.number AS room_number, res.check_out '
            . 'FROM reviews rv JOIN reservations res ON res.id = rv.reservation_id '
            . 'JOIN guests g ON g.id = res.guest_id JOIN rooms r ON r.id = res.room_id '
            . ($approvedOnly ? 'WHERE rv.approved = 1 ' : '') . 'ORDER BY rv.created_at DESC LIMIT :limit',
        );
        $statement->bindValue('limit', max(1, min($limit, 100)), PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }
}

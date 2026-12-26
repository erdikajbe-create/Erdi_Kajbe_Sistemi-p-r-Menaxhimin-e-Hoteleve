<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class GiftVoucherRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(string $code, string $amount, ?string $expiresOn, int $actorId): string
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO gift_vouchers (code, initial_amount, balance, expires_on, created_by) '
            . 'VALUES (:code, :amount, :balance, :expires_on, :actor)',
        );
        $statement->execute(['code' => $code, 'amount' => $amount, 'balance' => $amount, 'expires_on' => $expiresOn, 'actor' => $actorId]);
        return $code;
    }

    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM gift_vouchers ORDER BY created_at DESC LIMIT 300')->fetchAll();
    }

    public function lockByCode(string $code): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM gift_vouchers WHERE code = :code FOR UPDATE');
        $statement->execute(['code' => $code]);
        $voucher = $statement->fetch();
        return $voucher === false ? null : $voucher;
    }

    public function updateBalance(int $id, string $balance, string $status): void
    {
        $statement = $this->pdo->prepare('UPDATE gift_vouchers SET balance = :balance, status = :status WHERE id = :id');
        $statement->execute(['balance' => $balance, 'status' => $status, 'id' => $id]);
    }

    public function recordRedemption(int $voucherId, int $reservationId, int $paymentId, string $amount, int $userId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO gift_voucher_redemptions (voucher_id, reservation_id, payment_id, amount, redeemed_by) '
            . 'VALUES (:voucher, :reservation, :payment, :amount, :user)',
        );
        $statement->execute(['voucher' => $voucherId, 'reservation' => $reservationId, 'payment' => $paymentId, 'amount' => $amount, 'user' => $userId]);
    }
}

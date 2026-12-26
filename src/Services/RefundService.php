<?php
declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Exceptions\AppException;
use PDO;

final readonly class RefundService
{
    public function __construct(private PDO $pdo) {}

    /** Called inside the same transaction that locks and cancels the reservation. */
    public function enqueue(int $reservationId): void
    {
        $this->pdo->prepare("INSERT INTO payment_refunds (payment_id,status)
            SELECT p.id, IF(p.method='stripe','queued','manual') FROM payments p
            LEFT JOIN payment_refunds f ON f.payment_id=p.id
            WHERE p.reservation_id=? AND f.payment_id IS NULL")->execute([$reservationId]);

        $this->pdo->prepare("UPDATE gift_vouchers v
            JOIN (SELECT r.voucher_id, SUM(r.amount) AS credit FROM gift_voucher_redemptions r
                  JOIN payment_refunds f ON f.payment_id=r.payment_id
                  WHERE r.reservation_id=? AND f.status='manual' GROUP BY r.voucher_id) x ON x.voucher_id=v.id
            SET v.balance=v.balance+x.credit, v.status=IF(v.status='exhausted','active',v.status)")->execute([$reservationId]);
        $this->pdo->prepare("UPDATE payment_refunds f JOIN gift_voucher_redemptions r ON f.payment_id=r.payment_id
            SET f.status='succeeded', f.processed_at=NOW() WHERE r.reservation_id=? AND f.status='manual'")->execute([$reservationId]);
    }

    public function confirmManual(int $id, int $payment, int $actor): void
    {
        $update = $this->pdo->prepare("UPDATE payment_refunds f JOIN payments p ON p.id=f.payment_id
            SET f.status='succeeded', f.processed_at=NOW(), f.processed_by=?
            WHERE p.reservation_id=? AND p.id=? AND f.status='manual' AND p.method IN ('cash','card','bank_transfer')");
        $update->execute([$actor, $id, $payment]);
        if (!$update->rowCount()) throw new AppException('Nuk ka rimbursim manual në pritje.', 409);
    }

    /** No transaction or row lock spans a Stripe call. Retries reuse the payment intent. */
    public function process(StripeClient $client): int
    {
        $jobs = $this->pdo->query("SELECT f.*, p.amount, p.reference FROM payment_refunds f
            JOIN payments p ON p.id=f.payment_id WHERE f.status IN ('queued','pending')
            ORDER BY f.last_attempt_at, f.created_at LIMIT 100")->fetchAll();
        $failed = 0;
        foreach ($jobs as $job) {
            $this->pdo->prepare('UPDATE payment_refunds SET last_attempt_at=NOW() WHERE payment_id=?')->execute([$job['payment_id']]);
            $intent = $job['reference'];
            $cents = (int) bcmul($job['amount'], '100', 0);
            $refundId = $job['refund_id'];
            $status = 'review';
            if (is_string($intent) && str_starts_with($intent, 'pi_')) {
                try {
                    $result = $refundId
                        ? $client->request('refunds/' . rawurlencode($refundId))
                        : $client->request('refunds', ['payment_intent' => $intent, 'amount' => (string) $cents], 'hh-refund-' . $intent);
                    if (($result['payment_intent'] ?? null) === $intent && ($result['amount'] ?? null) === $cents && !empty($result['id'])) {
                        $refundId = $result['id'];
                        $status = match ($result['status'] ?? '') {
                            'succeeded' => 'succeeded',
                            'pending' => 'pending',
                            default => 'review',
                        };
                    }
                } catch (AppException $error) {
                    error_log('Stripe refund failed for payment ' . $job['payment_id']);
                    $failed++;
                    if ($error->getErrorCode() !== 'STRIPE_REFUND_REVIEW') continue;
                }
            }
            $this->pdo->prepare("UPDATE payment_refunds SET status=?, refund_id=?, processed_at=IF(?='succeeded',NOW(),NULL)
                WHERE payment_id=? AND status=?")->execute([$status, $refundId, $status, $job['payment_id'], $job['status']]);
        }
        return $failed;
    }
}

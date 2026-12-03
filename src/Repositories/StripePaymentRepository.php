<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use HotelHub\Core\Money;
use HotelHub\Repositories\AuditLogRepository;
use PDO;

final readonly class StripePaymentRepository
{
    public function __construct(private PDO $pdo, private ?AuditLogRepository $auditLogs = null)
    {
    }

    public function openForReservation(int $reservationId): ?array
    {
        $statement = $this->pdo->prepare("SELECT session_id, checkout_url, amount FROM stripe_checkout_sessions WHERE reservation_id = :id AND status = 'pending' AND expires_at > CURRENT_TIMESTAMP ORDER BY id DESC LIMIT 1");
        $statement->execute(['id' => $reservationId]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function saveSession(int $reservationId, string $sessionId, string $url, string $amount, string $currency, string $expiresAt): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO stripe_checkout_sessions (reservation_id, session_id, checkout_url, amount, currency, status, expires_at) "
            . "VALUES (:reservation_id, :session_id, :checkout_url, :amount, :currency, 'pending', :expires_at) "
            . "ON DUPLICATE KEY UPDATE session_id = VALUES(session_id), checkout_url = VALUES(checkout_url), "
            . "amount = VALUES(amount), currency = VALUES(currency), status = 'pending', expires_at = VALUES(expires_at), payment_intent_id = NULL, paid_at = NULL",
        );
        $statement->execute([
            'reservation_id' => $reservationId, 'session_id' => $sessionId, 'checkout_url' => $url,
            'amount' => $amount, 'currency' => $currency, 'expires_at' => $expiresAt,
        ]);
    }

    public function applyWebhook(string $eventId, string $eventType, array $session, int $amountCents, string $currency): ?int
    {
        $this->pdo->beginTransaction();
        try {
            $event = $this->pdo->prepare('INSERT IGNORE INTO stripe_webhook_events (event_id, event_type) VALUES (:id, :type)');
            $event->execute(['id' => $eventId, 'type' => $eventType]);
            if ($event->rowCount() === 0) {
                $this->pdo->commit();
                return null;
            }
            $statement = $this->pdo->prepare('SELECT * FROM stripe_checkout_sessions WHERE session_id = :session_id FOR UPDATE');
            $statement->execute(['session_id' => (string) ($session['id'] ?? '')]);
            $checkout = $statement->fetch();
            if ($checkout === false || $checkout['status'] !== 'pending'
                || strtolower($currency) !== strtolower($checkout['currency'])
                || Money::compare((string) $checkout['amount'], bcdiv((string) $amountCents, '100', 2)) !== 0
                || (int) ($session['metadata']['reservation_id'] ?? 0) !== (int) $checkout['reservation_id']) {
                $this->pdo->commit();
                return null;
            }

            $reservation = $this->pdo->prepare('SELECT status FROM reservations WHERE id = :id FOR UPDATE');
            $reservation->execute(['id' => $checkout['reservation_id']]);
            $status = $reservation->fetchColumn();
            if (!is_string($status) || !in_array($status, ['pending', 'confirmed', 'checked_in'], true)) {
                $this->pdo->prepare("UPDATE stripe_checkout_sessions SET status = 'failed' WHERE id = :id")
                    ->execute(['id' => $checkout['id']]);
                $this->pdo->commit();
                return null;
            }

            $amount = bcdiv((string) $amountCents, '100', 2);
            $paid = $this->pdo->prepare('INSERT INTO payments (reservation_id, amount, method, reference, received_by) VALUES (:reservation_id, :amount, \'stripe\', :reference, NULL)');
            $paid->execute([
                'reservation_id' => $checkout['reservation_id'], 'amount' => $amount,
                'reference' => is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null,
            ]);
            $paymentId = (int) $this->pdo->lastInsertId();
            $this->auditLogs?->record(null, 'payment.stripe_succeeded', 'payment', $paymentId, null, [
                'reservation_id' => (int) $checkout['reservation_id'],
                'amount' => $amount,
                'method' => 'stripe',
            ]);
            if ($status === 'pending') {
                $this->pdo->prepare("UPDATE reservations SET status = 'confirmed' WHERE id = :id")
                    ->execute(['id' => $checkout['reservation_id']]);
                $this->auditLogs?->record(null, 'reservation.status_changed', 'reservation', (int) $checkout['reservation_id'], [
                    'status' => 'pending',
                ], [
                    'status' => 'confirmed',
                ]);
            }
            $this->pdo->prepare("UPDATE stripe_checkout_sessions SET status = 'paid', payment_intent_id = :payment_intent, paid_at = CURRENT_TIMESTAMP WHERE id = :id")
                ->execute(['payment_intent' => is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null, 'id' => $checkout['id']]);
            $this->pdo->commit();
            return (int) $checkout['reservation_id'];
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function expireSession(string $sessionId): void
    {
        $this->changeSessionStatus($sessionId, 'expired');
    }

    public function failSession(string $sessionId): void
    {
        $this->changeSessionStatus($sessionId, 'failed');
    }

    public function hasPending(int $reservationId): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM stripe_checkout_sessions WHERE reservation_id = :id AND status = 'pending' AND expires_at > CURRENT_TIMESTAMP LIMIT 1");
        $statement->execute(['id' => $reservationId]);
        return $statement->fetchColumn() !== false;
    }

    private function changeSessionStatus(string $sessionId, string $status): void
    {
        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare(
                "SELECT id, reservation_id, amount, status FROM stripe_checkout_sessions "
                . 'WHERE session_id = :session_id FOR UPDATE',
            );
            $select->execute(['session_id' => $sessionId]);
            $session = $select->fetch();
            if ($session === false || $session['status'] !== 'pending') {
                $this->pdo->commit();
                return;
            }

            $this->pdo->prepare(
                'UPDATE stripe_checkout_sessions SET status = :status WHERE id = :id',
            )->execute(['status' => $status, 'id' => $session['id']]);
            $this->auditLogs?->record(null, 'payment.stripe_' . $status, 'stripe_checkout_session', (int) $session['id'], [
                'reservation_id' => (int) $session['reservation_id'],
                'status' => 'pending',
                'amount' => (string) $session['amount'],
            ], [
                'reservation_id' => (int) $session['reservation_id'],
                'status' => $status,
                'amount' => (string) $session['amount'],
            ]);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}

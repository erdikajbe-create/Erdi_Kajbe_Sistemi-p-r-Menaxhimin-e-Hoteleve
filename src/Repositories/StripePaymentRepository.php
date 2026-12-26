<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use HotelHub\Core\Money;
use HotelHub\Repositories\AuditLogRepository;
use PDO;
use HotelHub\Exceptions\AppException;

final readonly class StripePaymentRepository
{
    public function __construct(private PDO $pdo, private ?AuditLogRepository $auditLogs = null)
    {
    }

    /** Persist a stable Stripe request before leaving the transaction for network I/O. */
    public function claim(int $id, string $amount, string $currency, array $fields): array
    {
        $this->pdo->beginTransaction();
        try {
            $repo = new ReservationRepository($this->pdo);
            $reservation = $repo->lock($id);
            if (!$reservation || !in_array($reservation['status'], ['pending','confirmed','checked_in'], true)
                || ($reservation['status'] === 'pending' && $reservation['confirm_by'] && strtotime($reservation['confirm_by']) <= time())) {
                throw new AppException('Rezervimi nuk është aktiv.', 409);
            }
            $totals = $repo->totals($id);
            $balance = Money::sub(Money::add($reservation['total_amount'], $totals['services_total']), $totals['paid_total']);
            if (Money::compare($balance, $amount) !== 0) {
                throw new AppException('Bilanci ka ndryshuar. Rifreskoni faqen.', 409);
            }
            $this->pdo->prepare("UPDATE stripe_checkout_sessions SET status='expired', request_body=NULL
                WHERE active_reservation=? AND expires_at<=NOW() AND processing=0")->execute([$id]);
            $select = $this->pdo->prepare('SELECT *, claimed_until > NOW() AS busy FROM stripe_checkout_sessions WHERE active_reservation=? FOR UPDATE');
            $select->execute([$id]);
            $attempt = $select->fetch();
            if ($attempt) {
                if ($attempt['busy'] || $attempt['processing'] || $attempt['currency'] !== $currency || Money::compare($attempt['amount'], $amount) !== 0) {
                    throw new AppException('Ka një pagesë online në proces.', 409, null, 'ONLINE_PAYMENT_PENDING');
                }
                if ($attempt['checkout_url'] === '') {
                    $this->pdo->prepare('UPDATE stripe_checkout_sessions SET claimed_until=NOW()+INTERVAL 35 SECOND WHERE id=?')->execute([$attempt['id']]);
                }
            } else {
                $key = bin2hex(random_bytes(16));
                $body = json_encode($fields, JSON_THROW_ON_ERROR);
                $this->pdo->prepare("INSERT INTO stripe_checkout_sessions
                    (reservation_id, session_id, checkout_url, amount, currency, expires_at, attempt_key, request_body, claimed_until)
                    VALUES (?, ?, '', ?, ?, FROM_UNIXTIME(?), ?, ?, NOW()+INTERVAL 35 SECOND)")
                    ->execute([$id, 'creating_' . $key, $amount, $currency, $fields['expires_at'], $key, $body]);
                $attempt = ['attempt_key' => $key, 'request_body' => $body, 'checkout_url' => ''];
            }
            $this->pdo->commit();
            return $attempt;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function completeClaim(string $key, string $sessionId, string $url): void
    {
        $save = $this->pdo->prepare("UPDATE stripe_checkout_sessions SET session_id=?, checkout_url=?, request_body=NULL, claimed_until=NULL
            WHERE attempt_key=? AND status='pending' AND checkout_url=''");
        $save->execute([$sessionId, $url, $key]);
        if (!$save->rowCount()) throw new AppException('Tentativa e pagesës nuk është aktive.', 409);
    }

    public function releaseClaim(string $key): void
    {
        $this->pdo->prepare('UPDATE stripe_checkout_sessions SET claimed_until=NULL WHERE attempt_key=?')->execute([$key]);
    }

    public function markProcessing(string $sessionId): void
    {
        $this->pdo->prepare("UPDATE stripe_checkout_sessions SET processing=1 WHERE session_id=? AND status='pending'")->execute([$sessionId]);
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
            $id = (int) ($session['metadata']['reservation_id'] ?? 0);
            $reservation = (new ReservationRepository($this->pdo))->lock($id);
            $status = $reservation['status'] ?? null;
            $statement = $this->pdo->prepare('SELECT * FROM stripe_checkout_sessions WHERE session_id = :session_id FOR UPDATE');
            $statement->execute(['session_id' => (string) ($session['id'] ?? '')]);
            $checkout = $statement->fetch();
            if ($checkout === false || $checkout['status'] === 'paid' || !$reservation
                || strtolower($currency) !== strtolower($checkout['currency'])
                || Money::compare((string) $checkout['amount'], bcdiv((string) $amountCents, '100', 2)) !== 0
                || (int) ($session['metadata']['reservation_id'] ?? 0) !== (int) $checkout['reservation_id']) {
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
            $late = $status === 'pending' && $reservation['confirm_by'] && strtotime($reservation['confirm_by']) <= time();
            $refund = $late || !in_array($status, ['pending','confirmed','checked_in'], true) || $checkout['status'] !== 'pending';
            if ($refund) {
                $this->pdo->prepare("INSERT INTO payment_refunds (payment_id,status) VALUES (?, 'queued')")->execute([$paymentId]);
            } elseif ($status === 'pending') {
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
            return $refund ? null : (int) $checkout['reservation_id'];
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
        $statement = $this->pdo->prepare("SELECT 1 FROM stripe_checkout_sessions WHERE reservation_id = :id AND status = 'pending' AND (processing=1 OR expires_at > CURRENT_TIMESTAMP) LIMIT 1");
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
                'UPDATE stripe_checkout_sessions SET status = :status, request_body = NULL, claimed_until = NULL WHERE id = :id',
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

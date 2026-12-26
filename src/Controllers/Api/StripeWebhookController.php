<?php
declare(strict_types=1);
namespace HotelHub\Controllers\Api;

use HotelHub\Core\Response;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Services\ReservationNotificationService;

final readonly class StripeWebhookController
{
    public function __construct(private array $config, private StripePaymentRepository $payments, private ?ReservationNotificationService $notifications = null) {}

    public function handle(): never
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        $signature = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
        $body = file_get_contents('php://input');
        if ($secret === '' || !is_string($body) || strlen($body) > 1048576 || !$this->validSignature($body, $signature, $secret)) {
            Response::json(['received' => false], 400);
        }
        $event = json_decode($body, true);
        if (!is_array($event) || !is_array($event['data']['object'] ?? null)) Response::json(['received' => false], 400);
        $type = (string) ($event['type'] ?? '');
        $session = $event['data']['object'];
        if ($type === 'checkout.session.expired') {
            $this->payments->expireSession((string) ($session['id'] ?? ''));
        } elseif ($type === 'checkout.session.completed' && ($session['payment_status'] ?? '') === 'unpaid') {
            $this->payments->markProcessing((string) ($session['id'] ?? ''));
        } elseif ($type === 'checkout.session.async_payment_failed') {
            $this->payments->failSession((string) ($session['id'] ?? ''));
        } elseif (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
            && ($session['payment_status'] ?? '') === 'paid'
            && is_int($session['amount_total'] ?? null)) {
            $reservationId = $this->payments->applyWebhook((string) ($event['id'] ?? ''), $type, $session, $session['amount_total'], (string) ($session['currency'] ?? ''));
            if ($reservationId !== null) {
                $this->notifications?->reservationChanged($reservationId, 'paid');
                $this->notifications?->reservationChanged($reservationId, 'confirmed');
            }
        }
        Response::json(['received' => true]);
    }

    private function validSignature(string $body, string $header, string $secret): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $piece) { $pair = explode('=', trim($piece), 2); if (count($pair) === 2) $parts[$pair[0]][] = $pair[1]; }
        $timestamp = (int) ($parts['t'][0] ?? 0);
        if ($timestamp < 1 || abs(time() - $timestamp) > 300) return false;
        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        foreach ($parts['v1'] ?? [] as $candidate) if (hash_equals($expected, $candidate)) return true;
        return false;
    }
}

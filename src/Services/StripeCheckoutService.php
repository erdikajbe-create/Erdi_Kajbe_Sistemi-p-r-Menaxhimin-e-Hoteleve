<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Logger;
use HotelHub\Core\Money;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\StripePaymentRepository;
use RuntimeException;

final readonly class StripeCheckoutService
{
    /** @param array{secret_key?: string, currency?: string} $config */
    public function __construct(private array $config, private string $appUrl, private StripePaymentRepository $payments)
    {
    }

    /** @param array<string, mixed> $reservation @param array<string, mixed> $invoice */
    public function checkout(array $reservation, array $invoice): string
    {
        $secret = trim((string) ($this->config['secret_key'] ?? ''));
        if ($secret === '') {
            throw new AppException('Pagesa online nuk është konfiguruar ende.', 503, null, 'STRIPE_NOT_CONFIGURED');
        }
        if ($this->payments->hasPending((int) $reservation['id'])) {
            $existing = $this->payments->openForReservation((int) $reservation['id']);
            if ($existing !== null) {
                return $existing['checkout_url'];
            }
        }
        $balance = Money::normalize((string) $invoice['balance']);
        if (Money::compare($balance, '0') <= 0) {
            throw new AppException('Nuk ka bilanc për t’u paguar.', 422, null, 'NO_BALANCE_DUE');
        }
        $currency = strtolower((string) ($this->config['currency'] ?? 'eur'));
        if (!preg_match('/^[a-z]{3}$/', $currency)) {
            throw new AppException('Valuta e Stripe nuk është e vlefshme.', 503, null, 'STRIPE_CURRENCY_INVALID');
        }
        $cents = (string) ((int) bcmul($balance, '100', 0));
        $expires = time() + 86400;
        $reservationId = (int) $reservation['id'];
        $base = rtrim($this->appUrl, '/');
        if (!preg_match('#^https?://#i', $base)) {
            throw new AppException('APP_URL duhet të jetë një adresë absolute për Stripe Checkout.', 503, null, 'APP_URL_INVALID');
        }
        $fields = [
            'mode' => 'payment',
            'success_url' => $base . '/reservations/' . $reservationId . '?payment=success',
            'cancel_url' => $base . '/reservations/' . $reservationId . '?payment=cancelled',
            'client_reference_id' => (string) $reservation['code'],
            'expires_at' => (string) $expires,
            'line_items[0][quantity]' => '1',
            'line_items[0][price_data][currency]' => $currency,
            'line_items[0][price_data][unit_amount]' => $cents,
            'line_items[0][price_data][product_data][name]' => 'Hotel Erdi · rezervimi ' . $reservation['code'],
            'metadata[reservation_id]' => (string) $reservationId,
            'payment_intent_data[metadata][reservation_id]' => (string) $reservationId,
        ];
        if (filter_var($reservation['guest_email'] ?? null, FILTER_VALIDATE_EMAIL) !== false) {
            $fields['customer_email'] = $reservation['guest_email'];
        }
        $response = $this->stripeRequest($secret, $fields, hash('sha256', 'hotelhub:' . $reservationId . ':' . $balance . ':' . gmdate('YmdHis')));
        $url = $response['url'] ?? '';
        $sessionId = $response['id'] ?? '';
        if (!is_string($url) || !str_starts_with($url, 'https://checkout.stripe.com/') || !is_string($sessionId) || $sessionId === '') {
            throw new AppException('Stripe nuk ktheu një adresë të vlefshme pagese.', 502, null, 'STRIPE_INVALID_RESPONSE');
        }
        $this->payments->saveSession($reservationId, $sessionId, $url, $balance, $currency, date('Y-m-d H:i:s', $expires));
        return $url;
    }

    /** @param array<string, string> $fields @return array<string, mixed> */
    private function stripeRequest(string $secret, array $fields, string $idempotencyKey): array
    {
        $handle = curl_init('https://api.stripe.com/v1/checkout/sessions');
        if ($handle === false) {
            throw new AppException('Stripe nuk është i disponueshëm në këtë server.', 503, null, 'STRIPE_CURL_UNAVAILABLE');
        }
        curl_setopt_array($handle, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $secret . ':', CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Idempotency-Key: ' . $idempotencyKey],
        ]);
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        if (!is_string($raw) || $status < 200 || $status >= 300) {
            Logger::instance()->error('Stripe Checkout request failed.', ['http_status' => $status]);
            throw new AppException('Pagesa nuk mund të niset tani. Provojeni përsëri më vonë.', 502, null, 'STRIPE_CHECKOUT_FAILED');
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            throw new AppException('Përgjigjja e Stripe nuk u lexua.', 502, null, 'STRIPE_INVALID_RESPONSE');
        }
        return $payload;
    }
}

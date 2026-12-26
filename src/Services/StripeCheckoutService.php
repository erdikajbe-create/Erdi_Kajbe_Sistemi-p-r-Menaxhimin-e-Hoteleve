<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Money;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\StripePaymentRepository;

final readonly class StripeCheckoutService
{
    /** @param array{secret_key?: string, currency?: string} $config */
    public function __construct(
        private array $config,
        private string $appUrl,
        private StripePaymentRepository $payments,
        private ?StripeClient $client = null,
    ) {
    }

    /** @param array<string, mixed> $reservation @param array<string, mixed> $invoice */
    public function checkout(array $reservation, array $invoice): string
    {
        $secret = trim((string) ($this->config['secret_key'] ?? ''));
        if ($secret === '') {
            throw new AppException('Pagesa online nuk është konfiguruar ende.', 503, null, 'STRIPE_NOT_CONFIGURED');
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
        $expires = time() + 3600;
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
        $attempt = $this->payments->claim($reservationId, $balance, $currency, $fields);
        if ($attempt['checkout_url'] !== '') return $attempt['checkout_url'];

        $key = $attempt['attempt_key'];
        $client = $this->client ?? new StripeClient($secret);
        try {
            $response = $client->request('checkout/sessions', json_decode($attempt['request_body'], true, 32, JSON_THROW_ON_ERROR), $key);
            $url = $response['url'] ?? '';
            $sessionId = $response['id'] ?? '';
            if (!is_string($url) || !str_starts_with($url, 'https://checkout.stripe.com/') || !is_string($sessionId) || $sessionId === '') {
                throw new AppException('Stripe nuk ktheu një adresë të vlefshme pagese.', 502, null, 'STRIPE_INVALID_RESPONSE');
            }
            $this->payments->completeClaim($key, $sessionId, $url);
            return $url;
        } catch (\Throwable $error) {
            if ($error instanceof AppException && $error->getErrorCode() === 'STRIPE_INVALID_REQUEST') {
                $this->payments->failSession('creating_' . $key);
            } else {
                $this->payments->releaseClaim($key);
            }
            throw $error;
        }
    }
}

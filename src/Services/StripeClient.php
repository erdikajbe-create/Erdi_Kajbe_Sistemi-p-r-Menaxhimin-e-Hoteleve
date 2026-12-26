<?php
declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Exceptions\AppException;

final readonly class StripeClient
{
    public function __construct(private string $secret, private ?\Closure $transport = null) {}

    /** @param array<string, string> $fields @return array<string, mixed> */
    public function request(string $path, array $fields = [], ?string $idempotencyKey = null): array
    {
        if ($this->transport) return ($this->transport)($path, $fields, $idempotencyKey);
        $secret = trim($this->secret);
        if ($secret === '') throw new AppException('Stripe nuk është konfiguruar.', 503);
        $handle = curl_init('https://api.stripe.com/v1/' . $path);
        if ($handle === false) {
            throw new AppException('Stripe nuk është i disponueshëm në këtë server.', 503, null, 'STRIPE_CURL_UNAVAILABLE');
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $secret . ':', CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        ] + ($idempotencyKey === null ? [] : [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_HTTPHEADER => ['Idempotency-Key: ' . $idempotencyKey],
        ]));
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if (!is_string($raw) || $status < 200 || $status >= 300) {
            if ($status === 400 && $path === 'checkout/sessions') {
                throw new AppException('Stripe e refuzoi kërkesën e pagesës.', 422, null, 'STRIPE_INVALID_REQUEST');
            }
            if ($status === 400 && $path === 'refunds') {
                throw new AppException('Rimbursimi kërkon kontroll.', 409, null, 'STRIPE_REFUND_REVIEW');
            }
            error_log('HotelHub Stripe request failed (HTTP ' . $status . ').');
            throw new AppException('Pagesa nuk mund të niset tani. Provojeni përsëri më vonë.', 502, null, 'STRIPE_CHECKOUT_FAILED');
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            throw new AppException('Përgjigjja e Stripe nuk u lexua.', 502, null, 'STRIPE_INVALID_RESPONSE');
        }
        return $payload;
    }
}

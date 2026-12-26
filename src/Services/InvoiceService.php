<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Money;
use HotelHub\Core\StayRules;
use HotelHub\Enums\PaymentMethod;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\PricingRuleRepository;

/**
 * KF19: fatura e rezervimit — netët, shërbimet, pagesat dhe bilanci.
 */
final readonly class InvoiceService
{
    public function __construct(private ReservationRepository $reservations, private ?PricingRuleRepository $pricingRules = null)
    {
    }

    /**
     * @param array<string, mixed> $reservation rreshti nga ReservationRepository::find()
     * @return array<string, mixed>
     */
    public function forReservation(array $reservation): array
    {
        $id = (int) $reservation['id'];
        $nights = StayRules::nights($reservation['check_in'], $reservation['check_out']);
        $nightsTotal = Money::normalize((string) $reservation['total_amount']);

        $services = array_map(static fn (array $line): array => [
            'id' => (int) $line['id'],
            'name' => $line['name'],
            'quantity' => (int) $line['quantity'],
            'unit_price' => Money::normalize((string) $line['unit_price']),
            'line_total' => Money::normalize((string) $line['line_total']),
            'added_at' => $line['added_at'],
        ], $this->reservations->services($id));

        $payments = array_map(static fn (array $payment): array => [
            'id' => (int) $payment['id'],
            'amount' => Money::normalize((string) $payment['amount']),
            'method' => $payment['method'],
            'refund_status' => $payment['refund_status'],
            'method_label' => PaymentMethod::tryFrom($payment['method'])?->label() ?? $payment['method'],
            'reference' => $payment['reference'],
            'paid_at' => $payment['paid_at'],
            'received_by' => $payment['received_by_name'],
        ], $this->reservations->payments($id));

        $servicesTotal = Money::add(...array_column($services, 'line_total'));
        $paidTotal = Money::add(...array_column(array_filter($payments, static fn ($p) => $p['refund_status'] !== 'succeeded'), 'amount'));
        $grandTotal = Money::add($nightsTotal, $servicesTotal);
        $nightlyRates = array_map(static fn (array $line): array => [
            'date' => $line['stay_date'],
            'base_rate' => Money::normalize((string) $line['base_rate']),
            'rate' => Money::normalize((string) $line['applied_rate']),
            'rule_name' => $line['rule_name_snapshot'],
        ], $this->pricingRules?->nightlyRates($id) ?? []);

        return [
            'reservation_id' => $id,
            'code' => $reservation['code'],
            'nights' => $nights,
            'nightly_rates' => $nightlyRates,
            'price_per_night' => $nights > 0 ? bcdiv((string) ($reservation['subtotal_amount'] ?? $nightsTotal), (string) $nights, 2) : $nightsTotal,
            'subtotal_amount' => Money::normalize((string) ($reservation['subtotal_amount'] ?? $nightsTotal)),
            'discount_percent' => Money::normalize((string) ($reservation['discount_percent'] ?? '0')),
            'discount_amount' => Money::normalize((string) ($reservation['discount_amount'] ?? '0')),
            'promotion_name' => $reservation['promotion_name'] ?? null,
            'nights_total' => $nightsTotal,
            'services' => $services,
            'services_total' => $servicesTotal,
            'payments' => $payments,
            'grand_total' => $grandTotal,
            'paid_total' => $paidTotal,
            'balance' => $reservation['status'] === 'cancelled' ? '0.00' : Money::sub($grandTotal, $paidTotal),
        ];
    }
}

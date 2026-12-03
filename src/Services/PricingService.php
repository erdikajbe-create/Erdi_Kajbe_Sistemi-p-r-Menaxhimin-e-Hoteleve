<?php

declare(strict_types=1);

namespace HotelHub\Services;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use HotelHub\Core\Money;
use HotelHub\Repositories\PricingRuleRepository;
use HotelHub\Repositories\PromotionRepository;

final readonly class PricingService
{
    public function __construct(private PricingRuleRepository $rules, private PromotionRepository $promotions) {}

    /** @return array<string, mixed> */
    public function quote(int $roomTypeId, string $baseRate, string $checkIn, string $checkOut, bool $returningGuest = false): array
    {
        if ($checkOut <= $checkIn) throw new InvalidArgumentException('The departure date must be after arrival.');
        $baseRate = Money::normalize($baseRate);
        $nights = (int) (new DateTimeImmutable($checkIn))->diff(new DateTimeImmutable($checkOut))->days;
        $candidates = $this->rules->candidatesForStay($roomTypeId, $checkIn, $checkOut);
        $rates = [];
        $baseSubtotal = '0.00';
        $subtotal = '0.00';
        $date = new DateTimeImmutable($checkIn);
        for ($index = 0; $index < $nights; $index++) {
            $day = $date->format('Y-m-d');
            $weekday = (int) $date->format('N');
            $rule = null;
            foreach ($candidates as $candidate) {
                $dayBit = 1 << ($weekday - 1);
                if ($candidate['starts_on'] <= $day && $candidate['ends_on'] >= $day
                    && (((int) $candidate['weekdays_mask'] & $dayBit) !== 0)) {
                    $rule = $candidate;
                    break;
                }
            }

            $rate = $baseRate;
            if ($rule !== null) {
                $value = Money::normalize((string) $rule['price_value']);
                $rate = match ($rule['pricing_mode']) {
                    'fixed' => $value,
                    'increase_percent' => bcdiv(bcmul($baseRate, bcadd('100.00', $value, 2), 2), '100.00', 2),
                    'decrease_percent' => bcdiv(bcmul($baseRate, bcsub('100.00', $value, 2), 2), '100.00', 2),
                    default => $baseRate,
                };
            }
            $baseSubtotal = Money::add($baseSubtotal, $baseRate);
            $subtotal = Money::add($subtotal, $rate);
            $rates[] = [
                'date' => $day,
                'base_rate' => $baseRate,
                'rate' => $rate,
                'rule_id' => $rule === null ? null : (int) $rule['id'],
                'rule_name' => $rule === null ? null : (string) $rule['name'],
                'rule_mode' => $rule === null ? null : (string) $rule['pricing_mode'],
                'rule_value' => $rule === null ? null : Money::normalize((string) $rule['price_value']),
                'rule_priority' => $rule === null ? null : (int) $rule['priority'],
            ];
            $date = $date->add(new DateInterval('P1D'));
        }

        $discountAmount = $returningGuest ? bcdiv(bcmul($subtotal, '10.00', 2), '100.00', 2) : '0.00';
        $discountPercent = $returningGuest ? '10.00' : '0.00';
        $discountLabel = $returningGuest ? 'Zbritje për mysafir të kthyer (10%)' : null;
        $promotion = $this->promotions->bestForStay($roomTypeId, $checkIn, $checkOut, $subtotal);
        if ($promotion !== null && Money::compare($promotion['discount_amount'], $discountAmount) > 0) {
            $discountAmount = $promotion['discount_amount'];
            $discountPercent = $promotion['discount_percent'];
            $discountLabel = (string) $promotion['name'];
        } else {
            $promotion = null;
        }

        return [
            'nights' => $nights,
            'base_subtotal' => $baseSubtotal,
            'subtotal' => $subtotal,
            'discount' => Money::normalize($discountAmount),
            'percent' => Money::normalize($discountPercent),
            'discount_label' => $discountLabel,
            'promotion_id' => $promotion === null ? null : $promotion['id'],
            'promotion_name' => $promotion === null ? null : $promotion['name'],
            'total' => Money::sub($subtotal, $discountAmount),
            'nightly_rates' => $rates,
        ];
    }

    /** @param list<array<string, mixed>> $nightlyRates */
    public function saveReservationRates(int $reservationId, array $nightlyRates): void
    {
        $this->rules->replaceReservationRates($reservationId, $nightlyRates);
    }
}

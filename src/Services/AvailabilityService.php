<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Validator;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\AvailabilityRepository;

final readonly class AvailabilityService
{
    public function __construct(private AvailabilityRepository $availability, private ?PricingService $pricing = null)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, int|string>>
     */
    public function search(array $input): array
    {
        $validated = self::validateCriteria($input);

        $rows = $this->availability->search(
            $validated['check_in'],
            $validated['check_out'],
            (int) $validated['guests'],
        );
        return $this->addPricing($rows, $validated['check_in'], $validated['check_out']);
    }

    public function roomsForDates(array $input): array
    {
        $validated = self::validateCriteria($input);
        $rows = $this->availability->roomsForDates(
            $validated['check_in'], $validated['check_out'], (int) $validated['guests'],
        );
        return $this->addPricing($rows, $validated['check_in'], $validated['check_out']);
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function addPricing(array $rows, string $checkIn, string $checkOut): array
    {
        if ($this->pricing === null) return $rows;
        $quotes = [];
        foreach ($rows as &$row) {
            $key = (int) $row['room_type_id'] . '|' . (string) $row['base_price'];
            $quote = $quotes[$key] ??= $this->pricing->quote((int) $row['room_type_id'], (string) $row['base_price'], $checkIn, $checkOut);
            $row['total_amount'] = $quote['total'];
            $row['subtotal_amount'] = $quote['subtotal'];
            $row['discount_amount'] = $quote['discount'];
            $row['discount_label'] = $quote['discount_label'];
            $row['nightly_rates'] = $quote['nightly_rates'];
        }
        unset($row);
        return $rows;
    }

    /**
     * Validon kriteret e kërkimit dhe rezervimit me të njëjtat rregulla.
     *
     * @param array<string, mixed> $input
     * @return array{check_in: string, check_out: string, guests: string}
     */
    public static function validateCriteria(array $input, ?string $today = null): array
    {
        $validated = Validator::validate($input, [
            'check_in' => 'required|date',
            'check_out' => 'required|date|after:check_in',
            'guests' => 'required|integer|positive|max_value:6',
        ]);

        $today ??= (new \DateTimeImmutable('today'))->format('Y-m-d');
        if ($validated['check_in'] < $today) {
            throw new ValidationException(['check_in' => 'Data e mbërritjes nuk mund të jetë në të kaluarën.']);
        }

        return $validated;
    }
}

<?php

declare(strict_types=1);

namespace HotelHub\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case GiftVoucher = 'gift_voucher';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Para n? dor?',
            self::Card => 'Kart? (terminal fizik)',
            self::BankTransfer => 'Transfer bankar',
            self::GiftVoucher => 'Kupon dhurat?',
        };
    }
}

<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Money;
use HotelHub\Core\Response;
use HotelHub\Core\StayRules;
use HotelHub\Core\View;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\PromotionRepository;
use HotelHub\Repositories\RoomTypeRepository;

final readonly class PromotionController
{
    public function __construct(private PromotionRepository $promotions, private RoomTypeRepository $roomTypes)
    {
    }

    public function index(): void
    {
        Auth::requireRole('admin');
        Response::html(View::render('promotions/index', [
            'title' => 'Ofertat speciale', 'promotions' => $this->promotions->all(),
            'roomTypes' => $this->roomTypes->all(), 'errors' => [], 'old' => [],
        ]));
    }

    public function create(): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $input = Input::safeValues($_POST);
        $errors = [];
        $name = trim(Input::string($_POST, 'name'));
        $type = Input::string($_POST, 'discount_type');
        $value = trim(Input::string($_POST, 'discount_value'));
        $from = Input::string($_POST, 'starts_on');
        $to = Input::string($_POST, 'ends_on');
        $nights = Input::string($_POST, 'min_nights');
        $roomType = trim(Input::string($_POST, 'room_type_id'));

        if ($name === '' || mb_strlen($name) > 120) $errors['name'] = 'Shkruani emrin (deri në 120 karaktere).';
        if (!in_array($type, ['percent', 'fixed'], true)) $errors['discount_type'] = 'Zgjidhni llojin e zbritjes.';
        if (!Money::isValid($value) || Money::compare($value, '0') <= 0 || ($type === 'percent' && Money::compare($value, '100') > 0)) {
            $errors['discount_value'] = 'Vlera e zbritjes nuk është e vlefshme.';
        }
        if (!StayRules::isValidDate($from) || !StayRules::isValidDate($to) || $to < $from) $errors['starts_on'] = 'Zgjidhni periudhë të vlefshme.';
        if (filter_var($nights, FILTER_VALIDATE_INT) === false || (int) $nights < 1 || (int) $nights > 365) $errors['min_nights'] = 'Netët minimale duhet të jenë 1–365.';
        if ($roomType !== '') {
            $allowedTypeIds = array_map(static fn (array $type): int => (int) $type['id'], $this->roomTypes->all());
            if (filter_var($roomType, FILTER_VALIDATE_INT) === false || !in_array((int) $roomType, $allowedTypeIds, true)) {
                $errors['room_type_id'] = 'Lloji i dhomës nuk është i vlefshëm.';
            }
        }

        if ($errors !== []) {
            Response::html(View::render('promotions/index', [
                'title' => 'Ofertat speciale', 'promotions' => $this->promotions->all(),
                'roomTypes' => $this->roomTypes->all(), 'errors' => $errors, 'old' => $input,
            ]), 422);
        }

        $id = $this->promotions->create([
            'name' => $name, 'discount_type' => $type, 'discount_value' => Money::normalize($value),
            'starts_on' => $from, 'ends_on' => $to, 'min_nights' => (int) $nights,
            'room_type_id' => $roomType === '' ? null : (int) $roomType,
        ], (int) $user['id']);
        Flash::add('success', 'Oferta u krijua.');
        Response::redirect('/admin/promotions');
    }

    public function toggle(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verifyRequest();
        $this->promotions->toggle((int) $id);
        Flash::add('success', 'Statusi i ofertës u përditësua.');
        Response::redirect('/admin/promotions');
    }
}

<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use DateTimeImmutable;
use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\HotelOperationsRepository;
use HotelHub\Repositories\RoomRepository;

final readonly class HotelOperationsController
{
    public function __construct(private HotelOperationsRepository $operations, private RoomRepository $rooms)
    {
    }

    public function index(): void
    {
        Auth::requirePermission('operations.view');
        Response::html(View::render('operations/inventory', [
            'title' => 'Inventari dhe sendet e gjetura', 'items' => $this->operations->inventory(),
            'lostFound' => $this->operations->lostFound(), 'rooms' => $this->rooms->all(),
        ]));
    }

    public function saveInventory(): void
    {
        $user = Auth::requirePermission('housekeeping.manage');
        Csrf::verifyRequest();
        $id = trim(Input::string($_POST, 'id'));
        $roomId = filter_var(Input::string($_POST, 'room_id'), FILTER_VALIDATE_INT);
        $name = trim(Input::string($_POST, 'item_name'));
        $quantity = filter_var(Input::string($_POST, 'quantity'), FILTER_VALIDATE_INT);
        $condition = Input::string($_POST, 'item_condition');
        $rooms = $this->rooms->all();
        $room = null;
        foreach ($rooms as $candidate) if ($roomId !== false && (int) $candidate['id'] === $roomId) $room = $candidate;
        if ($id !== '' && (filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1)
            || $room === null || $name === '' || mb_strlen($name) > 120
            || $quantity === false || $quantity < 0 || $quantity > 999
            || !in_array($condition, ['good','damaged','missing'], true)) {
            Flash::add('error', 'Kontrolloni dhomën, pajisjen, sasinë dhe gjendjen.');
            Response::redirect('/operations/inventory');
        }
        try {
            $this->operations->saveInventory($id === '' ? null : (int) $id, (int) $room['id'], (string) $room['number'], $name, $quantity, $condition, (int) $user['id']);
            Flash::add('success', 'Inventari u përditësua dhe ndryshimi u ruajt në histori.');
        } catch (\Throwable $exception) {
            Flash::add('error', 'Nuk u ruajt inventari. Kontrolloni nëse pajisja ekziston tashmë në dhomën e zgjedhur.');
        }
        Response::redirect('/operations/inventory');
    }

    public function reportLostFound(): void
    {
        $user = Auth::requirePermission('lost_found.manage');
        Csrf::verifyRequest();
        $type = Input::string($_POST, 'item_type');
        $description = trim(Input::string($_POST, 'description'));
        $location = trim(Input::string($_POST, 'location'));
        $when = Input::string($_POST, 'found_at');
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $when);
        if (!in_array($type, ['lost','found'], true) || $description === '' || mb_strlen($description) > 3000
            || $location === '' || mb_strlen($location) > 150 || $date === false) {
            Flash::add('error', 'Plotësoni përshkrimin, lokacionin dhe datën e saktë.');
            Response::redirect('/operations/inventory');
        }
        $this->operations->reportLostFound($type, $description, $location, $date->format('Y-m-d H:i:s'), (int) $user['id']);
        Flash::add('success', 'Raportimi i sendit u regjistrua.');
        Response::redirect('/operations/inventory');
    }

    public function updateLostFound(string $id): void
    {
        $user = Auth::requirePermission('lost_found.manage');
        Csrf::verifyRequest();
        $status = Input::string($_POST, 'status');
        $claimant = trim(Input::string($_POST, 'claimant_name'));
        if (!in_array($status, ['active','claimed','returned','closed'], true) || mb_strlen($claimant) > 120) {
            Flash::add('error', 'Statusi ose emri i pronarit nuk është i vlefshëm.');
            Response::redirect('/operations/inventory');
        }
        $ok = $this->operations->changeLostFoundStatus((int) $id, $status, $claimant === '' ? null : $claimant, (int) $user['id']);
        Flash::add($ok ? 'success' : 'error', $ok ? 'Statusi u ruajt.' : 'Sendi nuk u gjet.');
        Response::redirect('/operations/inventory');
    }
}

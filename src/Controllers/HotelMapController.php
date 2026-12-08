<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Repositories\HotelMapRepository;

final readonly class HotelMapController
{
    public function __construct(private HotelMapRepository $maps, private array $hotelLocation = [])
    {
    }

    public function index(): void
    {
        Response::html(View::render('map/index', [
            'title' => 'Harta e hotelit', 'locations' => $this->maps->all(),
            'hotelLocation' => $this->hotelLocation,
            'manage' => Auth::user() !== null && Auth::user()['role'] === 'admin',
            'allLocations' => Auth::user() !== null && Auth::user()['role'] === 'admin' ? $this->maps->all(true) : [],
        ]));
    }

    public function save(): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $idValue = trim(Input::string($_POST, 'id'));
        $id = $idValue === '' ? null : filter_var($idValue, FILTER_VALIDATE_INT);
        $title = trim(Input::string($_POST, 'title'));
        $description = trim(Input::string($_POST, 'description'));
        $floor = trim(Input::string($_POST, 'floor_label'));
        $x = Input::string($_POST, 'x_percent');
        $y = Input::string($_POST, 'y_percent');
        $icon = Input::string($_POST, 'icon');
        $public = isset($_POST['is_public']) ? 1 : 0;
        if (($idValue !== '' && ($id === false || $id < 1)) || $title === '' || mb_strlen($title) > 100
            || $description === '' || mb_strlen($description) > 300 || $floor === '' || mb_strlen($floor) > 30
            || !is_numeric($x) || (float) $x < 0 || (float) $x > 100 || !is_numeric($y) || (float) $y < 0 || (float) $y > 100
            || !in_array($icon, ['location','food','parking','accessibility','help','spa'], true)) {
            Flash::add('error', 'Kontrolloni emrin, përshkrimin, katin dhe koordinatat 0–100.');
            Response::redirect('/map');
        }
        $this->maps->save($id === false ? null : $id, [
            'title' => $title, 'description' => $description, 'floor' => $floor,
            'x' => number_format((float) $x, 2, '.', ''), 'y' => number_format((float) $y, 2, '.', ''),
            'icon' => $icon, 'public' => $public,
        ], (int) $user['id']);
        Flash::add('success', 'Lokacioni u ruajt në hartë.');
        Response::redirect('/map');
    }

    public function delete(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verifyRequest();
        $this->maps->delete((int) $id);
        Flash::add('success', 'Lokacioni u fshi.');
        Response::redirect('/map');
    }
}

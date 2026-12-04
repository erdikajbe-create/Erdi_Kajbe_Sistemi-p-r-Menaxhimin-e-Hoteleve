<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Services\RoomManagementService;
use HotelHub\Services\RoomImageStorage;

final readonly class RoomTypeController
{
    public function __construct(
        private RoomManagementService $rooms,
        private RoomTypeRepository $types,
        private RoomImageStorage $images,
    ) {
    }

    public function index(): void
    {
        Auth::requireRole('admin');
        Response::html(View::render('rooms/types', [
            'title' => 'Llojet e dhomave',
            'types' => $this->types->all(),
            'amenities' => $this->types->amenities(),
            'errors' => [],
            'old' => [],
            'formType' => null,
            'scripts' => ['/js/collection-search.js', '/js/forms.js'],
        ]));
    }

    public function create(): void
    {
        Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        $imagePath = null;
        try {
            $imagePath = $this->images->store($_FILES['image'] ?? null);
            $this->rooms->createType($_POST, $imagePath);
        } catch (ValidationException $exception) {
            $this->images->delete($imagePath);
            $this->renderForm($exception->errors(), $_POST, 422);
        } catch (AppException $exception) {
            $this->images->delete($imagePath);
            $this->renderForm(['name' => $exception->getMessage()], $_POST, $exception->getStatusCode());
        }
        Flash::add('success', 'Lloji i dhomës u krijua.');
        Response::redirect('/admin/room-types');
    }

    public function update(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        $imagePath = null;
        $before = $this->types->find((int) $id);
        $removeImage = Input::string($_POST, 'remove_image') === '1';
        try {
            $imagePath = $this->images->store($_FILES['image'] ?? null);
            $this->rooms->updateType((int) $id, $_POST, $imagePath, $removeImage);
        } catch (ValidationException $exception) {
            $this->images->delete($imagePath);
            $this->renderForm($exception->errors(), $_POST, 422);
        } catch (AppException $exception) {
            $this->images->delete($imagePath);
            $this->renderForm(['name' => $exception->getMessage()], $_POST, $exception->getStatusCode());
        }
        if ($before !== null && ($imagePath !== null || $removeImage)) {
            $this->images->delete($before['image_path'] ?? null);
        }
        Flash::add('success', 'Lloji i dhomës u përditësua.');
        Response::redirect('/admin/room-types');
    }

    public function delete(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        $this->rooms->deleteType((int) $id);
        Flash::add('success', 'Lloji i dhomës u fshi.');
        Response::redirect('/admin/room-types');
    }

    public function createAmenity(): void
    {
        Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->rooms->createAmenity($_POST);
        } catch (ValidationException $exception) {
            $errors = [];
            if (isset($exception->errors()['name'])) {
                $errors['amenity_name'] = $exception->errors()['name'];
            }
            if (isset($exception->errors()['name_en'])) {
                $errors['amenity_name_en'] = $exception->errors()['name_en'];
            }
            $this->renderForm($errors, $_POST, 422);
        } catch (AppException $exception) {
            $this->renderForm(['amenity_name' => $exception->getMessage()], $_POST, $exception->getStatusCode());
        }
        Flash::add('success', 'Pajisja u shtua.');
        Response::redirect('/admin/room-types');
    }

    public function deleteAmenity(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        $this->rooms->deleteAmenity((int) $id);
        Flash::add('success', 'Pajisja u fshi.');
        Response::redirect('/admin/room-types');
    }

    public function updateAmenity(string $id): void
    {
        Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->rooms->updateAmenity((int) $id, $_POST);
        } catch (ValidationException $exception) {
            $errors = [];
            if (isset($exception->errors()['name'])) {
                $errors['amenity_name_' . $id] = $exception->errors()['name'];
            }
            if (isset($exception->errors()['name_en'])) {
                $errors['amenity_name_en_' . $id] = $exception->errors()['name_en'];
            }
            $this->renderForm($errors, $_POST, 422);
        } catch (AppException $exception) {
            $this->renderForm(['amenity_name_' . $id => $exception->getMessage()], $_POST, $exception->getStatusCode());
        }
        Flash::add('success', 'Pajisja u përditësua.');
        Response::redirect('/admin/room-types');
    }

    private function renderForm(array $errors, array $input, int $status): never
    {
        Response::html(View::render('rooms/types', [
            'title' => 'Llojet e dhomave',
            'types' => $this->types->all(),
            'amenities' => $this->types->amenities(),
            'errors' => $errors,
            'old' => Input::safeValues($input),
            'formType' => Input::string($input, 'id') !== '' ? (int) Input::string($input, 'id') : null,
            'scripts' => ['/js/collection-search.js', '/js/forms.js'],
        ]), $status);
    }
}

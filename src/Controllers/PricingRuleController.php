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
use HotelHub\Repositories\PricingRuleRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Services\PricingRuleService;

final readonly class PricingRuleController
{
    public function __construct(
        private PricingRuleService $service,
        private PricingRuleRepository $rules,
        private RoomTypeRepository $roomTypes,
    ) {}

    public function index(): void
    {
        Auth::requireRole('admin');
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $editingId = $editId === false ? null : $editId;
        $defaults = $editingId === null ? ['weekdays' => ['1','2','3','4','5','6','7'], 'priority' => '100'] : [];
        $this->render([], $defaults, $editingId, 200);
    }

    public function create(): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $input = Input::safeValues($_POST);
        try {
            $this->service->create($input, $user);
        } catch (ValidationException $exception) {
            $this->render($exception->errors(), $input, null, 422);
        }
        Flash::add('success', 'Rregulli i çmimit u krijua.');
        Response::redirect('/admin/pricing');
    }

    public function update(string $id): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $input = Input::safeValues($_POST);
        try {
            $this->service->update((int) $id, $input, $user);
        } catch (ValidationException $exception) {
            $this->render($exception->errors(), $input, (int) $id, 422);
        } catch (AppException $exception) {
            if ($exception->getStatusCode() !== 404) throw $exception;
            Flash::add('error', $exception->getMessage());
            Response::redirect('/admin/pricing');
        }
        Flash::add('success', 'Rregulli i çmimit u përditësua.');
        Response::redirect('/admin/pricing');
    }

    public function toggle(string $id): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $this->service->toggle((int) $id, $user);
        Flash::add('success', 'Statusi i rregullit u përditësua.');
        Response::redirect('/admin/pricing');
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    private function render(array $errors, array $old, ?int $editingId, int $status): never
    {
        Response::html(View::render('pricing/index', [
            'title' => 'Rregullat e çmimeve',
            'rules' => $this->rules->all(),
            'roomTypes' => $this->roomTypes->all(),
            'errors' => $errors,
            'old' => $old,
            'editingId' => $editingId,
        ]), $status);
    }
}

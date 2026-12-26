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
use HotelHub\Repositories\UserRepository;
use HotelHub\Services\AuthService;

final readonly class AuthController
{
    public function __construct(
        private AuthService $auth,
        private UserRepository $users,
    ) {
    }

    public function registerForm(): void
    {
        Response::html(View::render('auth/register', [
            'title' => 'Regjistrimi',
            'errors' => [],
            'old' => [],
        ]));
    }

    public function register(): void
    {
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->auth->registerGuest($_POST);
        } catch (ValidationException $exception) {
            Response::html(View::render('auth/register', [
                'title' => 'Regjistrimi',
                'errors' => $exception->errors(),
                'old' => Input::safeValues($_POST),
            ]), 422);
        } catch (AppException $exception) {
            Response::html(View::render('auth/register', [
                'title' => 'Regjistrimi',
                'errors' => ['email' => $exception->getMessage()],
                'old' => Input::safeValues($_POST),
            ]), $exception->getStatusCode());
        }

        Flash::add('success', 'Kontrolloni emailin për të verifikuar llogarinë brenda 60 minutave.');
        Response::redirect('/login');
    }

    public function verifyEmail(): void
    {
        $verified = $this->auth->verifyEmail(Input::string($_GET, 'token'));
        Flash::add($verified ? 'success' : 'error', $verified
            ? 'Emaili u verifikua. Tani mund të hyni.'
            : 'Lidhja ka skaduar ose është përdorur. Provoni të hyni për ta ridërguar.');
        Response::redirect('/login');
    }

    public function updateStaff(string $id): void
    {
        $actor = Auth::requireRole('admin');
        Csrf::verifyRequest();
        try {
            $this->auth->updateStaff((int) $id, $_POST, (int) $actor['id']);
            Flash::add('success', 'Llogaria u përditësua dhe sesionet aktive u mbyllën.');
        } catch (AppException $error) {
            Flash::add('error', $error->getMessage());
        }
        Response::redirect('/admin/staff');
    }

    public function loginForm(): void
    {
        Response::html(View::render('auth/login', [
            'title' => 'Hyrja',
            'error' => null,
            'old' => [],
        ]));
    }

    public function login(): void
    {
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->auth->authenticate(
                Input::string($_POST, 'email'),
                Input::string($_POST, 'password'),
                \HotelHub\Core\Request::ip(),
            );
        } catch (AppException $exception) {
            Response::html(View::render('auth/login', [
                'title' => 'Hyrja',
                'error' => $exception->getMessage(),
                'old' => Input::safeValues($_POST),
            ]), $exception->getStatusCode());
        }

        Response::redirect(Auth::pullIntended() ?? Auth::homeFor(Auth::user()['role']));
    }

    public function logout(): void
    {
        Csrf::verify($_POST['_csrf'] ?? null);
        Auth::requireLogin();
        Auth::logout();
        Response::redirect('/');
    }

    public function staffIndex(): void
    {
        Auth::requireRole('admin');
        Response::html(View::render('auth/staff', [
            'title' => 'Menaxhimi i stafit',
            'staff' => $this->users->listStaff(),
            'roles' => $this->staffRoles(),
            'errors' => [],
            'old' => [],
        ]));
    }

    public function createStaff(): void
    {
        $actor = Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);

        try {
            $this->auth->createStaff($_POST, (int) $actor['id']);
        } catch (ValidationException $exception) {
            $this->renderStaffForm($exception->errors(), $_POST, 422);
        } catch (AppException $exception) {
            $this->renderStaffForm(['email' => $exception->getMessage()], $_POST, $exception->getStatusCode());
        }

        Flash::add('success', 'Llogaria e stafit u krijua.');
        Response::redirect('/admin/staff');
    }

    private function renderStaffForm(array $errors, array $input, int $status): never
    {
        Response::html(View::render('auth/staff', [
            'title' => 'Menaxhimi i stafit',
            'staff' => $this->users->listStaff(),
            'roles' => $this->staffRoles(),
            'errors' => $errors,
            'old' => Input::safeValues($input),
        ]), $status);
    }

    private function staffRoles(): array
    {
        return array_values(array_filter(
            \HotelHub\Enums\UserRole::cases(),
            static fn (\HotelHub\Enums\UserRole $role): bool => !in_array(
                $role,
                [\HotelHub\Enums\UserRole::Admin, \HotelHub\Enums\UserRole::Guest],
                true,
            ),
        ));
    }
}

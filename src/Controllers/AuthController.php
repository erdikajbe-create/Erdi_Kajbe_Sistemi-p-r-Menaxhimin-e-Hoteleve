<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Enums\UserRole;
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

        Flash::add('success', 'Llogaria u krijua me sukses. Tani mund të hyni.');
        Response::redirect('/login');
    }

    public function loginForm(): void
    {
        $selectedRole = Input::string($_GET, 'role');
        if (UserRole::tryFrom($selectedRole) === null) {
            $selectedRole = '';
        }
        Response::html(View::render('auth/login', [
            'title' => 'Hyrja',
            'error' => null,
            'old' => [],
            'selectedRole' => $selectedRole,
            'roles' => UserRole::cases(),
        ]));
    }

    public function login(): void
    {
        Csrf::verify($_POST['_csrf'] ?? null);
        $selectedRole = Input::string($_POST, 'role');
        if (UserRole::tryFrom($selectedRole) === null) {
            Response::html(View::render('auth/login', [
                'title' => 'Hyrja',
                'error' => 'Zgjidhni rolin e llogarisë suaj.',
                'old' => Input::safeValues($_POST),
                'selectedRole' => '',
                'roles' => UserRole::cases(),
            ]), 422);
        }

        try {
            $this->auth->authenticate(
                Input::string($_POST, 'email'),
                Input::string($_POST, 'password'),
                \HotelHub\Core\Request::ip(),
                $selectedRole,
            );
        } catch (AppException $exception) {
            Response::html(View::render('auth/login', [
                'title' => 'Hyrja',
                'error' => $exception->getMessage(),
                'old' => Input::safeValues($_POST),
                'selectedRole' => $selectedRole,
                'roles' => UserRole::cases(),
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

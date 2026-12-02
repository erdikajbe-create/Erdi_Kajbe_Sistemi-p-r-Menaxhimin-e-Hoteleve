<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Enums\ReservationStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\ReviewRepository;
use HotelHub\Services\ReservationService;
use PDOException;

final readonly class ReviewController
{
    public function __construct(private ReviewRepository $reviews, private ReservationService $reservations)
    {
    }

    public function index(): void
    {
        Auth::requireRole('admin');
        Response::html(View::render('reviews/index', ['title' => 'Vlerësimet', 'reviews' => $this->reviews->all()]));
    }

    public function submit(string $id): never
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservation = $this->reservations->findVisible((int) $id, $user);
        if ($reservation['status'] !== ReservationStatus::CheckedOut->value) {
            throw new AppException('Vlerësim mund të dërgohet pas përfundimit të qëndrimit.', 422, null, 'REVIEW_STAY_NOT_COMPLETE');
        }
        $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT);
        $comment = trim(Input::string($_POST, 'comment'));
        $errors = [];
        if ($rating === false || $rating < 1 || $rating > 5) {
            $errors['rating'] = 'Zgjidhni notë nga 1 deri në 5.';
        }
        if (mb_strlen($comment) < 10 || mb_strlen($comment) > 1200) {
            $errors['comment'] = 'Komenti duhet të jetë 10–1,200 karaktere.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        try {
            $this->reviews->submit((int) $id, (int) $rating, $comment);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new AppException('Keni dërguar tashmë vlerësim për këtë qëndrim.', 409, $exception, 'REVIEW_ALREADY_EXISTS');
            }
            throw $exception;
        }
        Flash::add('success', 'Faleminderit! Vlerësimi do të shfaqet pasi të miratohet.');
        Response::redirect('/reservations/' . (int) $id);
    }

    public function approve(string $id): never
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $this->reviews->approve((int) $id, (int) $user['id']);
        Flash::add('success', 'Vlerësimi u miratua për publikim.');
        Response::redirect('/admin/reviews');
    }
}

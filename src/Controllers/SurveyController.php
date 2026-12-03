<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\ReviewRepository;
use HotelHub\Repositories\SurveyRepository;
use PDO;

final readonly class SurveyController
{
    public function __construct(private PDO $pdo, private SurveyRepository $surveys, private ReviewRepository $reviews) {}

    public function show(string $token): void
    {
        if ($this->surveys->reservationIdFor($token) === null) throw new AppException('Lidhja e pyetësorit është e pavlefshme, e përdorur ose ka skaduar.', 404, null, 'SURVEY_LINK_INVALID');
        Response::html(View::render('surveys/form', ['title' => 'Vlerëso qëndrimin', 'token' => $token]));
    }

    public function submit(string $token): never
    {
        Csrf::verifyRequest();
        $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT);
        $comment = trim(Input::string($_POST, 'comment'));
        $errors = [];
        if ($rating === false || $rating < 1 || $rating > 5) $errors['rating'] = 'Zgjidhni notë nga 1 deri në 5.';
        if (mb_strlen($comment) < 10 || mb_strlen($comment) > 1200) $errors['comment'] = 'Komenti duhet të jetë 10–1,200 karaktere.';
        if ($errors !== []) throw new ValidationException($errors);
        $this->pdo->beginTransaction();
        try {
            $reservationId = $this->surveys->reservationIdFor($token, true);
            if ($reservationId === null) throw new AppException('Lidhja e pyetësorit është përdorur ose ka skaduar.', 409, null, 'SURVEY_LINK_INVALID');
            $this->reviews->submit($reservationId, (int) $rating, $comment);
            $this->surveys->complete($token, $reservationId);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if ($e instanceof AppException) throw $e;
            throw new AppException('Nuk mund të ruhet pyetësori; mund të jetë dërguar më herët.', 409, $e, 'SURVEY_ALREADY_SUBMITTED');
        }
        Flash::add('success', 'Faleminderit për vlerësimin! Ai publikohet vetëm pas miratimit.');
        Response::redirect('/');
    }
}

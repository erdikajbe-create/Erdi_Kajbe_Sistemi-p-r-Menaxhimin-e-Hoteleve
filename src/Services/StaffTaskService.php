<?php

declare(strict_types=1);

namespace HotelHub\Services;

use DateTimeImmutable;
use HotelHub\Core\Input;
use HotelHub\Enums\RolePermissions;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\StaffTaskRepository;
use HotelHub\Repositories\UserRepository;

final readonly class StaffTaskService
{
    public function __construct(private StaffTaskRepository $tasks, private RoomRepository $rooms, private UserRepository $users)
    {
    }

    public function createTask(array $input, array $actor): int
    {
        if (!RolePermissions::allows($actor['role'], 'operations.tasks.manage')) throw new AppException('Nuk keni leje për caktimin e detyrave.', 403);
        $title = trim(Input::string($input, 'title'));
        $type = Input::string($input, 'task_type');
        $priority = Input::string($input, 'priority') ?: 'normal';
        $details = trim(Input::string($input, 'details'));
        $roomId = trim(Input::string($input, 'room_id'));
        $assigneeId = trim(Input::string($input, 'assigned_to'));
        $due = trim(Input::string($input, 'due_at'));
        $errors = [];
        if ($title === '' || mb_strlen($title) > 120) $errors['title'] = 'Titulli duhet të jetë 1–120 karaktere.';
        if (!in_array($type, ['housekeeping', 'maintenance', 'custom'], true)) $errors['task_type'] = 'Lloji i detyrës nuk është i vlefshëm.';
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) $errors['priority'] = 'Prioriteti nuk është i vlefshëm.';
        if (mb_strlen($details) > 4000) $errors['details'] = 'Përshkrimi është shumë i gjatë.';
        $allowedRooms = array_map(static fn (array $room): int => (int) $room['id'], $this->rooms->all());
        if ($roomId !== '' && (filter_var($roomId, FILTER_VALIDATE_INT) === false || !in_array((int) $roomId, $allowedRooms, true))) $errors['room_id'] = 'Dhoma nuk ekziston.';
        $staff = $this->users->listOperationalStaff();
        $assignee = null;
        foreach ($staff as $person) if ($assigneeId !== '' && (int) $person['id'] === (int) $assigneeId) $assignee = $person;
        if ($assigneeId !== '' && ($assignee === null || filter_var($assigneeId, FILTER_VALIDATE_INT) === false)) $errors['assigned_to'] = 'Punonjësi nuk ekziston.';
        if ($assignee !== null && (($type === 'housekeeping' && $assignee['role'] !== 'housekeeping') || ($type === 'maintenance' && $assignee['role'] !== 'maintenance'))) {
            $errors['assigned_to'] = 'Caktojeni detyrën te roli përkatës.';
        }
        $dueAt = null;
        if ($due !== '') {
            $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $due);
            if ($date === false || $date->format('Y-m-d\TH:i') !== $due) $errors['due_at'] = 'Afati nuk është i vlefshëm.';
            else $dueAt = $date->format('Y-m-d H:i:s');
        }
        if ($errors !== []) throw new ValidationException($errors);
        return $this->tasks->createTask([
            'room_id' => $roomId === '' ? null : (int) $roomId, 'task_type' => $type, 'title' => $title,
            'details' => $details === '' ? null : $details, 'priority' => $priority, 'due_at' => $dueAt,
            'assigned_to' => $assignee === null ? null : (int) $assignee['id'], 'created_by' => (int) $actor['id'],
        ]);
    }

    public function createShift(array $input, array $actor): int
    {
        if ($actor['role'] !== 'admin') throw new AppException('Vetëm administratori mund të planifikojë turne.', 403);
        $userId = Input::string($input, 'user_id');
        $starts = Input::string($input, 'starts_at');
        $ends = Input::string($input, 'ends_at');
        $staff = $this->users->listOperationalStaff();
        $userValid = false;
        foreach ($staff as $person) if ((string) $person['id'] === $userId) $userValid = true;
        $start = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $starts);
        $end = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $ends);
        if (!$userValid || $start === false || $end === false || $end <= $start) {
            throw new ValidationException(['shift' => 'Zgjidhni punonjës dhe interval të vlefshëm turni.']);
        }
        $id = $this->tasks->createShift([
            'user_id' => (int) $userId, 'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at' => $end->format('Y-m-d H:i:s'),
            'notes' => trim(Input::string($input, 'notes')) ?: null, 'created_by' => (int) $actor['id'],
        ]);
        if ($id === 0) throw new ValidationException(['shift' => 'Punonjësi ka tashmë turn në këtë interval.']);
        return $id;
    }
}

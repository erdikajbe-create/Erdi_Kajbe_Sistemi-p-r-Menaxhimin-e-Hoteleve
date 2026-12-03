<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Enums\HousekeepingStatus;
use HotelHub\Enums\MaintenanceStatus;
use HotelHub\Enums\RoomStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\AuditLogRepository;
use PDO;
use Throwable;

final readonly class RoomOperationsService
{
    public function __construct(
        private PDO $pdo,
        private RoomOperationsRepository $operations,
        private ?AuditLogRepository $auditLogs = null,
    ) {
    }

    public function changeHousekeepingStatus(int $roomId, string $status, int $actorId): void
    {
        $target = HousekeepingStatus::tryFrom($status);
        if ($target === null) {
            throw new ValidationException(['status' => 'Zgjidhni status të vlefshëm të pastrimit.']);
        }

        $this->transaction(function () use ($roomId, $target, $actorId): void {
            $room = $this->requireRoom($roomId);
            if ($room['status'] === RoomStatus::Occupied->value || $this->operations->hasActiveStay($roomId)) {
                throw new AppException('Statusi i pastrimit nuk mund të ndryshohet kur dhoma ka mysafir.', 409);
            }
            if ($target === HousekeepingStatus::Ready && $this->operations->hasActiveMaintenance($roomId)) {
                throw new AppException('Dhoma nuk mund të shënohet gati pa u zgjidhur mirëmbajtja aktive.', 409);
            }

            $previous = (string) $room['housekeeping_status'];
            if ($previous === $target->value) {
                return;
            }

            $this->operations->updateHousekeepingStatus($roomId, $target->value);
            $this->operations->recordHousekeepingChange(
                $roomId,
                (string) $room['number'],
                $previous,
                $target->value,
                $actorId,
                'Ndryshim manual nga stafi',
            );

            $nextRoomStatus = $room['status'] === RoomStatus::Maintenance->value
                ? RoomStatus::Maintenance
                : ($target === HousekeepingStatus::Ready ? RoomStatus::Available : RoomStatus::Cleaning);
            if ($room['status'] !== RoomStatus::Maintenance->value) {
                $this->operations->updateRoomStatus($roomId, $nextRoomStatus->value);
            }
            $this->auditLogs?->record($actorId, 'housekeeping.status_changed', 'room', $roomId, [
                'housekeeping_status' => $previous,
                'room_status' => $room['status'],
            ], [
                'housekeeping_status' => $target->value,
                'room_status' => $nextRoomStatus->value,
            ]);
        });
    }

    public function createMaintenanceIssue(array $input, int $actorId): void
    {
        $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT);
        $assignee = ($input['assigned_to'] ?? '') === ''
            ? null
            : filter_var($input['assigned_to'], FILTER_VALIDATE_INT);
        $description = trim(is_string($input['description'] ?? null) ? $input['description'] : '');
        $priority = is_string($input['priority'] ?? null) ? $input['priority'] : '';
        $errors = [];

        if ($roomId === false || $roomId < 1) {
            $errors['room_id'] = 'Zgjidhni dhomën.';
        }
        if ($description === '' || mb_strlen($description) > 4000) {
            $errors['description'] = 'Përshkrimi është i detyrueshëm dhe duhet të jetë deri në 4,000 karaktere.';
        }
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            $errors['priority'] = 'Zgjidhni urgjencë të vlefshme.';
        }
        if ($assignee !== null && ($assignee === false || $assignee < 1 || !$this->operations->isStaff((int) $assignee))) {
            $errors['assigned_to'] = 'Përgjegjësi duhet të jetë përdorues i stafit.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->transaction(function () use ($roomId, $description, $priority, $actorId, $assignee): void {
            $room = $this->requireRoom((int) $roomId);
            $issueId = $this->operations->createMaintenanceIssue(
                (int) $roomId,
                $description,
                $priority,
                $actorId,
                $assignee === null ? null : (int) $assignee,
            );
            if ($room['status'] !== RoomStatus::Occupied->value) {
                $this->operations->updateRoomStatus((int) $roomId, RoomStatus::Maintenance->value);
            }
            $nextRoomStatus = $room['status'] === RoomStatus::Occupied->value
                ? RoomStatus::Occupied->value
                : RoomStatus::Maintenance->value;
            $this->auditLogs?->record($actorId, 'maintenance.issue_created', 'maintenance_issue', $issueId, [
                'room_status' => $room['status'],
            ], [
                'room_id' => (int) $roomId,
                'priority' => $priority,
                'assigned_to' => $assignee === null ? null : (int) $assignee,
                'status' => MaintenanceStatus::Open->value,
                'room_status' => $nextRoomStatus,
            ]);
        });
    }

    public function changeMaintenanceStatus(int $issueId, string $status, int $actorId): void
    {
        $target = MaintenanceStatus::tryFrom($status);
        if ($target === null) {
            throw new ValidationException(['status' => 'Zgjidhni status të vlefshëm të mirëmbajtjes.']);
        }

        $this->transaction(function () use ($issueId, $target, $actorId): void {
            $issue = $this->operations->lockMaintenanceIssue($issueId);
            if ($issue === null) {
                throw new AppException('Raportimi i mirëmbajtjes nuk u gjet.', 404);
            }
            $room = $this->requireRoom((int) $issue['room_id']);
            $current = MaintenanceStatus::from((string) $issue['status']);
            if (!$current->canTransitionTo($target)) {
                throw new AppException('Ky kalim i statusit të mirëmbajtjes nuk lejohet.', 409);
            }

            $this->operations->updateMaintenanceStatus($issueId, $target->value);
            $this->operations->recordMaintenanceStatusChange(
                $issueId,
                $actorId,
                $current->value,
                $target->value,
            );
            $this->auditLogs?->record($actorId, 'maintenance.status_changed', 'maintenance_issue', $issueId, [
                'status' => $current->value,
            ], [
                'status' => $target->value,
            ]);

            if ($room['status'] !== RoomStatus::Occupied->value && !$this->operations->hasActiveMaintenance((int) $room['id'])) {
                $nextRoomStatus = $room['housekeeping_status'] === HousekeepingStatus::Ready->value
                    ? RoomStatus::Available
                    : RoomStatus::Cleaning;
                $this->operations->updateRoomStatus((int) $room['id'], $nextRoomStatus->value);
                if ($room['status'] !== $nextRoomStatus->value) {
                    $this->auditLogs?->record($actorId, 'room.status_changed', 'room', (int) $room['id'], [
                        'status' => $room['status'],
                    ], [
                        'status' => $nextRoomStatus->value,
                    ]);
                }
            }
        });
    }

    private function requireRoom(int $roomId): array
    {
        $room = $this->operations->lockRoom($roomId);
        if ($room === null) {
            throw new AppException('Dhoma nuk u gjet.', 404);
        }

        return $room;
    }

    private function transaction(callable $callback): void
    {
        $this->pdo->beginTransaction();
        try {
            $callback();
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}

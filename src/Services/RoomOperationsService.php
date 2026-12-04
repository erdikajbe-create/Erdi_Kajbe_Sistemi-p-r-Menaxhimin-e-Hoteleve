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
use DateTimeImmutable;
use HotelHub\Services\RoomReadyNotification;

final readonly class RoomOperationsService
{
    public function __construct(
        private PDO $pdo,
        private RoomOperationsRepository $operations,
        private ?AuditLogRepository $auditLogs = null,
        private ?RoomReadyNotification $roomReadyNotifications = null,
    ) {
    }

    public function changeHousekeepingStatus(int $roomId, string $status, int $actorId): void
    {
        $target = HousekeepingStatus::tryFrom($status);
        if ($target === null) {
            throw new ValidationException(['status' => 'Zgjidhni status të vlefshëm të pastrimit.']);
        }

        $becameReady = false;
        $this->transaction(function () use ($roomId, $target, $actorId, &$becameReady): void {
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
            $becameReady = $target === HousekeepingStatus::Ready;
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
        if ($becameReady) $this->roomReadyNotifications?->roomBecameReady($roomId);
    }

    public function createMaintenanceIssue(array $input, int $actorId, bool $isAdmin = false, ?int $selfAssign = null): void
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
        if ($assignee !== null && ($assignee === false || $assignee < 1 || !$this->operations->isMaintenanceStaff((int) $assignee))) {
            $errors['assigned_to'] = 'Përgjegjësi duhet të jetë përdorues i stafit.';
        }
        if (!$isAdmin && $selfAssign !== null) {
            if ($assignee !== null && (int) $assignee !== $selfAssign) $errors['assigned_to'] = 'Mund te caktoni vetem veten ne raportimin tuaj.';
            $assignee = $selfAssign;
        }
        $dueAt = $this->maintenanceDeadline($priority);
        $dueRaw = is_string($input['due_at'] ?? null) ? trim($input['due_at']) : '';
        if ($dueRaw !== '' && $isAdmin) {
            $due = DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $dueRaw);
            if ($due === false || $due->format('Y-m-d\\TH:i') !== $dueRaw) $errors['due_at'] = 'Afati nuk eshte i vlefshem.';
            else $dueAt = $due->format('Y-m-d H:i:s');
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $blocksRaw = $input['blocks_room'] ?? null;
        $blocksRoom = !array_key_exists('blocks_room', $input) || (is_string($blocksRaw) && in_array($blocksRaw, ['1', 'on', 'yes'], true));
        $this->transaction(function () use ($roomId, $description, $priority, $actorId, $assignee, $dueAt, $blocksRoom): void {
            $room = $this->requireRoom((int) $roomId);
            $issueId = $this->operations->createMaintenanceIssue(
                (int) $roomId,
                $description,
                $priority,
                $actorId,
                $assignee === null ? null : (int) $assignee,
                $dueAt,
                $blocksRoom,
            );
            $this->operations->recordMaintenanceDetailsChange($issueId, $actorId, 'created',
                ['status' => MaintenanceStatus::Open->value],
                ['status' => MaintenanceStatus::Open->value, 'priority' => $priority, 'assigned_to' => $assignee === null ? null : (int) $assignee, 'due_at' => $dueAt, 'blocks_room' => $blocksRoom]);
            if ($blocksRoom && $room['status'] !== RoomStatus::Occupied->value) {
                $this->operations->updateRoomStatus((int) $roomId, RoomStatus::Maintenance->value);
            }
            $nextRoomStatus = !$blocksRoom ? $room['status'] : ($room['status'] === RoomStatus::Occupied->value
                ? RoomStatus::Occupied->value
                : RoomStatus::Maintenance->value);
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

    public function changeMaintenanceStatus(int $issueId, string $status, int $actorId, ?int $assignedScope = null, ?string $technicianNotes = null): void
    {
        $target = MaintenanceStatus::tryFrom($status);
        if ($target === null) {
            throw new ValidationException(['status' => 'Zgjidhni status të vlefshëm të mirëmbajtjes.']);
        }

        if ($technicianNotes !== null && mb_strlen($technicianNotes) > 4000) throw new ValidationException(['technician_notes' => 'Shenimet jane shume te gjata.']);
        $this->transaction(function () use ($issueId, $target, $actorId, $assignedScope, $technicianNotes): void {
            $issue = $this->operations->lockMaintenanceIssue($issueId);
            if ($issue === null) {
                throw new AppException('Raportimi i mirëmbajtjes nuk u gjet.', 404);
            }
            if ($assignedScope !== null && (int) ($issue['assigned_to'] ?? 0) !== $assignedScope) throw new AppException('Mund te perditesoni vetem raportimet qe ju jane caktuar.', 403);
            $room = $this->requireRoom((int) $issue['room_id']);
            $current = MaintenanceStatus::from((string) $issue['status']);
            if (!$current->canTransitionTo($target)) {
                throw new AppException('Ky kalim i statusit të mirëmbajtjes nuk lejohet.', 409);
            }

            $this->operations->updateMaintenanceStatus($issueId, $target->value);
            if ($technicianNotes !== null) $this->operations->updateTechnicianNotes($issueId, trim($technicianNotes) === '' ? null : trim($technicianNotes));
            $this->operations->recordMaintenanceStatusChange(
                $issueId,
                $actorId,
                $current->value,
                $target->value,
            );
            if ($technicianNotes !== null) {
                $this->operations->recordMaintenanceDetailsChange($issueId, $actorId, 'technician_notes',
                    ['status' => $current->value, 'technician_notes' => $issue['technician_notes']],
                    ['status' => $target->value, 'technician_notes' => trim($technicianNotes) === '' ? null : trim($technicianNotes)]);
            }
            $this->auditLogs?->record($actorId, 'maintenance.status_changed', 'maintenance_issue', $issueId, [
                'status' => $current->value, 'technician_notes' => $issue['technician_notes'],
            ], [
                'status' => $target->value, 'technician_notes' => $technicianNotes === null ? $issue['technician_notes'] : (trim($technicianNotes) ?: null),
            ]);

            if ((int) $issue['blocks_room'] === 1 && $room['status'] !== RoomStatus::Occupied->value && !$this->operations->hasActiveMaintenance((int) $room['id'])) {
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

    public function updateMaintenanceIssue(int $issueId, array $input, int $actorId): void
    {
        $priority = is_string($input['priority'] ?? null) ? $input['priority'] : '';
        $assigneeRaw = trim(is_string($input['assigned_to'] ?? null) ? $input['assigned_to'] : '');
        $assignee = $assigneeRaw === '' ? null : filter_var($assigneeRaw, FILTER_VALIDATE_INT);
        $dueRaw = trim(is_string($input['due_at'] ?? null) ? $input['due_at'] : '');
        $due = DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $dueRaw);
        $errors = [];
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) $errors['priority'] = 'Zgjidhni prioritet te vlefshem.';
        if ($assigneeRaw !== '' && ($assignee === false || $assignee < 1 || !$this->operations->isMaintenanceStaff((int) $assignee))) $errors['assigned_to'] = 'Zgjidhni punonjes te mirembajtjes.';
        if ($due === false || $due->format('Y-m-d\\TH:i') !== $dueRaw) $errors['due_at'] = 'Afati nuk eshte i vlefshem.';
        if ($errors !== []) throw new ValidationException($errors);
        $blocksRaw = $input['blocks_room'] ?? null;
        $blocksRoom = !array_key_exists('blocks_room', $input) || (is_string($blocksRaw) && in_array($blocksRaw, ['1', 'on', 'yes'], true));
        $dueAt = $due->format('Y-m-d H:i:s');
        $this->transaction(function () use ($issueId, $priority, $assignee, $dueAt, $blocksRoom, $actorId): void {
            $issue = $this->operations->lockMaintenanceIssue($issueId);
            if ($issue === null) throw new AppException('Raportimi nuk u gjet.', 404);
            if (!in_array($issue['status'], ['open', 'in_progress'], true)) throw new AppException('Vetem raportimet aktive mund te ndryshohen.', 409);
            $room = $this->requireRoom((int) $issue['room_id']);
            $before = ['priority' => $issue['priority'], 'assigned_to' => $issue['assigned_to'], 'due_at' => $issue['due_at'], 'blocks_room' => (int) $issue['blocks_room'], 'status' => $issue['status']];
            $this->operations->updateMaintenanceDetails($issueId, $priority, $dueAt, $assignee === null ? null : (int) $assignee, $blocksRoom);
            $after = ['priority' => $priority, 'assigned_to' => $assignee === null ? null : (int) $assignee, 'due_at' => $dueAt, 'blocks_room' => $blocksRoom ? 1 : 0, 'status' => $issue['status']];
            $this->operations->recordMaintenanceDetailsChange($issueId, $actorId, 'details_changed', $before, $after);
            $this->auditLogs?->record($actorId, 'maintenance.issue_updated', 'maintenance_issue', $issueId, $before, $after);
            $this->syncMaintenanceRoom((int) $room['id'], $room, $actorId);
        });
    }

    public function maintenanceFilters(array $input): array
    {
        $filters = [];
        $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT);
        if ($roomId !== false && $roomId > 0) $filters['room_id'] = $roomId;
        if (in_array($input['status'] ?? '', ['open', 'in_progress', 'resolved', 'cancelled'], true)) $filters['status'] = $input['status'];
        if (in_array($input['priority'] ?? '', ['low', 'normal', 'high', 'urgent'], true)) $filters['priority'] = $input['priority'];
        $assignee = filter_var($input['assigned_to'] ?? null, FILTER_VALIDATE_INT);
        if ($assignee !== false && $assignee > 0) $filters['assigned_to'] = $assignee;
        foreach (['from', 'to'] as $key) {
            $date = is_string($input[$key] ?? null) ? $input[$key] : '';
            if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) $filters[$key] = $date;
        }
        if (($input['overdue'] ?? '') === '1') $filters['overdue'] = '1';
        if (isset($filters['from'], $filters['to']) && $filters['to'] < $filters['from']) unset($filters['from'], $filters['to']);
        return $filters;
    }

    private function syncMaintenanceRoom(int $roomId, array $room, int $actorId): void
    {
        $blocking = $this->operations->hasActiveMaintenance($roomId);
        if ($blocking) $next = $room['status'] === RoomStatus::Occupied->value ? RoomStatus::Occupied : RoomStatus::Maintenance;
        elseif ($room['status'] === RoomStatus::Maintenance->value) $next = $room['housekeeping_status'] === HousekeepingStatus::Ready->value ? RoomStatus::Available : RoomStatus::Cleaning;
        else return;
        if ($room['status'] !== $next->value) {
            $this->operations->updateRoomStatus($roomId, $next->value);
            $this->auditLogs?->record($actorId, 'room.status_changed', 'room', $roomId, ['status' => $room['status']], ['status' => $next->value]);
        }
    }

    private function maintenanceDeadline(string $priority): string
    {
        $hours = match ($priority) { 'urgent' => 2, 'high' => 8, 'low' => 72, default => 24 };
        return (new DateTimeImmutable('now'))->modify('+' . $hours . ' hours')->format('Y-m-d H:i:s');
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

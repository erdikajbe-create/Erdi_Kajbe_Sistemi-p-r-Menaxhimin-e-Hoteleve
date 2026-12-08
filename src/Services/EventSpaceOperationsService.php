<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Enums\MaintenanceStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use PDO;
use Throwable;

final readonly class EventSpaceOperationsService
{
    private const CATEGORIES = ['audio_visual','electrical','hvac','plumbing','furniture','structural','cleaning_damage','other'];
    private const PRIORITIES = ['low','normal','high','urgent'];

    public function __construct(
        private PDO $pdo,
        private EventSpaceOperationsRepository $operations,
        private ?AuditLogRepository $auditLogs = null,
    ) {
    }

    public function changeHousekeeping(int $spaceId, string $status, int $actorId, string $reason): void
    {
        if (!in_array($status, ['needs_cleaning','in_cleaning','ready'], true)) {
            throw new ValidationException(['status' => 'Zgjidhni status të vlefshëm të pastrimit.']);
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 180) {
            throw new ValidationException(['reason' => 'Shkruani një arsye deri në 180 karaktere.']);
        }

        $this->transaction(function () use ($spaceId, $status, $actorId, $reason): void {
            $space = $this->operations->lockSpaceHousekeeping($spaceId);
            if ($space === null) throw new AppException('Salla nuk u gjet.', 404);
            $previous = (string) $space['housekeeping_status'];
            if ($previous === $status) return;
            $allowed = ['needs_cleaning' => 'in_cleaning', 'in_cleaning' => 'ready'];
            if (($allowed[$previous] ?? null) !== $status) {
                throw new AppException('Ky kalim i statusit të pastrimit nuk lejohet.', 409);
            }
            $this->operations->updateHousekeeping($spaceId, $status, $actorId);
            $this->operations->recordHousekeepingChange($spaceId, (string) $space['name'], $previous, $status, $actorId, $reason);
            $this->auditLogs?->record($actorId, 'event_space.housekeeping_changed', 'event_space', $spaceId,
                ['housekeeping_status' => $previous], ['housekeeping_status' => $status, 'reason' => $reason]);
        });
    }

    public function markNeedsCleaningAfterPostEvent(int $bookingId, int $actorId): void
    {
        $booking = $this->operations->eventSpaceForBooking($bookingId);
        if ($booking === null) throw new AppException('Eventi nuk u gjet.', 404);
        $spaceId = (int) $booking['space_id'];
        $reason = 'Pas eventit #' . $booking['code'];
        $this->transaction(function () use ($spaceId, $actorId, $reason): void {
            $space = $this->operations->lockSpaceHousekeeping($spaceId);
            if ($space === null) return;
            $previous = (string) $space['housekeeping_status'];
            if ($previous === 'needs_cleaning') return;
            $this->operations->updateHousekeeping($spaceId, 'needs_cleaning', $actorId);
            $this->operations->recordHousekeepingChange($spaceId, (string) $space['name'], $previous, 'needs_cleaning', $actorId, $reason);
            $this->auditLogs?->record($actorId, 'event_space.housekeeping_after_event', 'event_space', $spaceId,
                ['housekeeping_status' => $previous], ['housekeeping_status' => 'needs_cleaning', 'reason' => $reason]);
        });
    }

    public function createDefect(array $input, int $actorId, bool $isAdmin = false, ?int $selfAssign = null): int
    {
        $spaceId = filter_var($input['space_id'] ?? null, FILTER_VALIDATE_INT);
        $bookingRaw = trim(is_string($input['event_booking_id'] ?? null) ? $input['event_booking_id'] : '');
        $bookingId = $bookingRaw === '' ? null : filter_var($bookingRaw, FILTER_VALIDATE_INT);
        $category = is_string($input['category'] ?? null) ? $input['category'] : '';
        $priority = is_string($input['priority'] ?? null) ? $input['priority'] : '';
        $description = trim(is_string($input['description'] ?? null) ? $input['description'] : '');
        $assigneeRaw = trim(is_string($input['assigned_to'] ?? null) ? $input['assigned_to'] : '');
        $assignee = $assigneeRaw === '' ? null : filter_var($assigneeRaw, FILTER_VALIDATE_INT);
        $errors = [];
        if ($spaceId === false || $spaceId < 1) $errors['space_id'] = 'Zgjidhni sallën e eventit.';
        if ($bookingRaw !== '' && ($bookingId === false || $bookingId < 1)) $errors['event_booking_id'] = 'Zgjidhni event të vlefshëm.';
        if (!in_array($category, self::CATEGORIES, true)) $errors['category'] = 'Zgjidhni kategorinë e defektit.';
        if (!in_array($priority, self::PRIORITIES, true)) $errors['priority'] = 'Zgjidhni prioritet të vlefshëm.';
        if ($description === '' || mb_strlen($description) > 4000) $errors['description'] = 'Përshkrimi është i detyrueshëm deri në 4,000 karaktere.';
        if ($assignee !== null && ($assignee === false || $assignee < 1 || !$this->operations->validAssignee((int) $assignee))) $errors['assigned_to'] = 'Caktoni administrator ose punonjës mirëmbajtjeje.';
        if (!$isAdmin && $selfAssign !== null) {
            if ($assignee !== null && (int) $assignee !== $selfAssign) $errors['assigned_to'] = 'Mund t’ia caktoni defektin vetëm vetes.';
            $assignee = $selfAssign;
        }
        if ($errors !== []) throw new ValidationException($errors);

        $spaceId = (int) $spaceId;
        $bookingId = $bookingId === null || $bookingId === false ? null : (int) $bookingId;
        $assignee = $assignee === null || $assignee === false ? null : (int) $assignee;
        return $this->transaction(function () use ($spaceId, $bookingId, $category, $description, $priority, $assignee, $actorId): int {
            if (!$this->operations->spaceExists($spaceId)) throw new AppException('Salla nuk u gjet.', 404);
            if ($bookingId !== null && !$this->operations->bookingBelongsToSpace($bookingId, $spaceId)) {
                throw new ValidationException(['event_booking_id' => 'Eventi i zgjedhur nuk i përket sallës.']);
            }
            $id = $this->operations->createDefect([
                'space' => $spaceId, 'booking' => $bookingId, 'category' => $category,
                'description' => $description, 'priority' => $priority, 'assignee' => $assignee,
            ], $actorId);
            $this->operations->recordDefectHistory($id, $actorId, 'created', null, 'open', ['category' => $category, 'priority' => $priority, 'assigned_to' => $assignee]);
            $this->auditLogs?->record($actorId, 'event_space.defect_created', 'event_space_defect', $id, null,
                ['space_id' => $spaceId, 'event_booking_id' => $bookingId, 'category' => $category, 'priority' => $priority]);
            return $id;
        });
    }

    public function updateDefect(int $defectId, string $status, string $assigneeRaw, int $actorId, ?int $assignedScope = null): void
    {
        $assignee = trim($assigneeRaw) === '' ? null : filter_var($assigneeRaw, FILTER_VALIDATE_INT);
        if (!in_array($status, ['open','in_progress','resolved','cancelled'], true)) throw new ValidationException(['status' => 'Zgjidhni status të vlefshëm.']);
        if ($assigneeRaw !== '' && ($assignee === false || $assignee < 1 || !$this->operations->validAssignee((int) $assignee))) throw new ValidationException(['assigned_to' => 'Caktoni administrator ose punonjës mirëmbajtjeje.']);
        if ($assignedScope !== null && $assignee !== null && (int) $assignee !== $assignedScope) throw new AppException('Mund t’ia caktoni defektin vetëm vetes.', 403);
        $assignee = $assignee === null || $assignee === false ? null : (int) $assignee;

        $this->transaction(function () use ($defectId, $status, $assignee, $actorId, $assignedScope): void {
            $defect = $this->operations->lockDefect($defectId);
            if ($defect === null) throw new AppException('Defekti nuk u gjet.', 404);
            if ($assignedScope !== null && (int) ($defect['assigned_to'] ?? 0) !== $assignedScope) throw new AppException('Mund të ndryshoni vetëm defektet që ju janë caktuar.', 403);
            $current = MaintenanceStatus::from((string) $defect['status']);
            $next = MaintenanceStatus::from($status);
            if ($current->value !== $next->value && !$current->canTransitionTo($next)) throw new AppException('Ky kalim i statusit të defektit nuk lejohet.', 409);
            $oldAssignee = $defect['assigned_to'] === null ? null : (int) $defect['assigned_to'];
            if ($current->value === $next->value && $oldAssignee === $assignee) return;
            $this->operations->updateDefect($defectId, $status, $assignee);
            $event = $current->value !== $status ? 'status_changed' : 'assignment_changed';
            $details = ['assigned_to' => ['before' => $oldAssignee, 'after' => $assignee]];
            $this->operations->recordDefectHistory($defectId, $actorId, $event, $current->value, $status, $details);
            $this->auditLogs?->record($actorId, 'event_space.defect_updated', 'event_space_defect', $defectId,
                ['status' => $current->value, 'assigned_to' => $oldAssignee], ['status' => $status, 'assigned_to' => $assignee]);
        });
    }

    public function defectFilters(array $input): array
    {
        $filters = [];
        $spaceId = filter_var($input['space_id'] ?? null, FILTER_VALIDATE_INT);
        if ($spaceId !== false && $spaceId > 0) $filters['space_id'] = (int) $spaceId;
        foreach (['status' => ['open','in_progress','resolved','cancelled'], 'priority' => self::PRIORITIES, 'category' => self::CATEGORIES] as $key => $values) {
            if (is_string($input[$key] ?? null) && in_array($input[$key], $values, true)) $filters[$key] = $input[$key];
        }
        if (($input['over_sla'] ?? '') === '1') $filters['over_sla'] = '1';
        return $filters;
    }

    private function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $value = $callback();
            $this->pdo->commit();
            return $value;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }
}

<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use HotelHub\Exceptions\AppException;
use PDO;
use Throwable;

final readonly class GuestExperienceRepository
{
    public function __construct(private PDO $pdo,private AuditLogRepository $audit,private GuestPreferenceRepository $preferences){}

    public function setReservationVip(int $id,bool $vip,string $reason,int $actor): void {$this->transaction(function()use($id,$vip,$reason,$actor):void{$q=$this->pdo->prepare('SELECT is_vip,vip_reason FROM reservations WHERE id=:id FOR UPDATE');$q->execute(['id'=>$id]);$before=$q->fetch();if(!$before)throw new AppException('Rezervimi nuk u gjet.',404);$this->pdo->prepare('UPDATE reservations SET is_vip=:vip,vip_reason=:reason,vip_marked_by=:actor,vip_marked_at=NOW() WHERE id=:id')->execute(['vip'=>$vip?1:0,'reason'=>$vip?$reason:null,'actor'=>$actor,'id'=>$id]);$this->audit->record($actor,'guest.reservation_vip_changed','reservation',$id,$before,['is_vip'=>$vip,'vip_reason'=>$vip?$reason:null]);});}
    public function setGuestVip(int $userId,bool $vip,string $reason,int $actor): void {$this->transaction(function()use($userId,$vip,$reason,$actor):void{$q=$this->pdo->prepare('SELECT id,vip_status,vip_reason FROM guests WHERE user_id=:id FOR UPDATE');$q->execute(['id'=>$userId]);$before=$q->fetch();if(!$before)throw new AppException('Profili i mysafirit nuk u gjet.',404);$this->pdo->prepare('UPDATE guests SET vip_status=:vip,vip_reason=:reason,vip_updated_by=:actor,vip_updated_at=NOW() WHERE user_id=:id')->execute(['vip'=>$vip?1:0,'reason'=>$vip?$reason:null,'actor'=>$actor,'id'=>$userId]);$this->audit->record($actor,'guest.profile_vip_changed','guest',(int)$before['id'],$before,['vip_status'=>$vip,'vip_reason'=>$vip?$reason:null]);});}
    public function vipForUser(int $userId): array {$q=$this->pdo->prepare('SELECT vip_status,vip_reason,vip_updated_at FROM guests WHERE user_id=:id');$q->execute(['id'=>$userId]);return $q->fetch()?:['vip_status'=>0,'vip_reason'=>null,'vip_updated_at'=>null];}
    public function logProfileView(int $userId,int $actor): void {$q=$this->pdo->prepare('SELECT id FROM guests WHERE user_id=:id');$q->execute(['id'=>$userId]);$id=$q->fetchColumn();if($id!==false)$this->audit->record($actor,'guest.vip_profile_viewed','guest',(int)$id,null,null);}
    public function logPreparationView(int $reservationId,int $actor): void {$this->audit->record($actor,'guest.preparation_viewed','reservation',$reservationId,null,null);}
    public function sharedPreferences(int $userId): array {return $this->preferences->forStaffPreparation($userId);}
    public function reservation(int $id): ?array {$q=$this->pdo->prepare('SELECT r.id,r.code,r.status,r.check_in,r.check_out,r.is_vip,r.vip_reason,g.user_id guest_user_id,g.first_name,g.last_name,g.vip_status,g.vip_reason profile_vip_reason,rm.number room_number FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id WHERE r.id=:id');$q->execute(['id'=>$id]);return $q->fetch()?:null;}
    public function upcomingVip(string $from,string $to,string $search=''): array {$sql='SELECT r.id,r.code,r.status,r.check_in,r.check_out,r.is_vip,r.vip_reason,g.vip_status,g.first_name,g.last_name,rm.number room_number FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id WHERE r.status IN (\'confirmed\',\'checked_in\') AND r.check_in BETWEEN :from AND :to AND (r.is_vip=1 OR g.vip_status=1)';$params=['from'=>$from,'to'=>$to];if($search!==''){$sql.=' AND (r.code LIKE :code OR g.first_name LIKE :first OR g.last_name LIKE :last OR rm.number LIKE :room)';$term='%'.$search.'%';$params+=['code'=>$term,'first'=>$term,'last'=>$term,'room'=>$term];}$sql.=' ORDER BY r.check_in,r.id LIMIT 200';$q=$this->pdo->prepare($sql);$q->execute($params);return $q->fetchAll();}
    public function preparationTasks(int $reservationId, ?int $assignee = null): array
    {
        $sql = 'SELECT t.*,u.name assignee_name FROM guest_preparation_tasks t '
            . 'LEFT JOIN users u ON u.id=t.assigned_to WHERE t.reservation_id=:id';
        $params = ['id' => $reservationId];
        if ($assignee !== null) {
            $sql .= ' AND t.assigned_to=:assignee';
            $params['assignee'] = $assignee;
        }
        $query = $this->pdo->prepare($sql . ' ORDER BY t.due_at,t.id');
        $query->execute($params);

        return $query->fetchAll();
    }

    public function hasAssignedPreparationTask(int $reservationId, int $assignee): bool
    {
        $query = $this->pdo->prepare(
            'SELECT EXISTS(SELECT 1 FROM guest_preparation_tasks WHERE reservation_id=:reservation AND assigned_to=:assignee)',
        );
        $query->execute(['reservation' => $reservationId, 'assignee' => $assignee]);

        return (bool) $query->fetchColumn();
    }

    public function workQueue(string $from, string $to, string $status = '', ?int $assignee = null): array
    {
        $sql = 'SELECT t.*,r.code,r.check_in,r.status reservation_status,g.first_name,g.last_name,'
            . 'rm.number room_number,u.name assignee_name FROM guest_preparation_tasks t '
            . 'JOIN reservations r ON r.id=t.reservation_id JOIN guests g ON g.id=r.guest_id '
            . 'JOIN rooms rm ON rm.id=r.room_id LEFT JOIN users u ON u.id=t.assigned_to '
            . 'WHERE r.check_in BETWEEN :from AND :to';
        $params = ['from' => $from, 'to' => $to];
        if ($status !== '') {
            $sql .= ' AND t.status=:status';
            $params['status'] = $status;
        }
        if ($assignee !== null) {
            $sql .= ' AND t.assigned_to=:assignee';
            $params['assignee'] = $assignee;
        }
        $query = $this->pdo->prepare($sql . ' ORDER BY t.due_at,t.id LIMIT 300');
        $query->execute($params);

        return $query->fetchAll();
    }
    public function generatePreparation(int $reservationId, int $actor): int
    {
        $count = $this->transaction(function () use ($reservationId, $actor): int {
            $query = $this->pdo->prepare(
                "SELECT r.id,r.status,r.check_in,g.user_id FROM reservations r "
                . 'JOIN guests g ON g.id=r.guest_id WHERE r.id=:id FOR UPDATE',
            );
            $query->execute(['id' => $reservationId]);
            $reservation = $query->fetch();
            if (
                $reservation === false
                || $reservation['status'] !== 'confirmed'
                || $reservation['check_in'] < date('Y-m-d')
            ) {
                throw new AppException('Lista mund të krijohet vetëm për rezervim të konfirmuar para mbërritjes.', 409);
            }
            if ($reservation['user_id'] === null) {
                throw new AppException('Mysafiri nuk ka preferenca të lidhura me llogari.', 422);
            }

            $preferences = $this->preferences->forStaffPreparation((int) $reservation['user_id']);
            if ($preferences === []) {
                throw new AppException('Mysafiri nuk ka lejuar ndarjen e preferencave me stafin.', 403);
            }

            $titles = [
                'food_preferences' => 'Preferencat ushqimore',
                'allergies' => 'Kontrollo alergjitë',
                'pillow_type' => 'Përgatit jastëkun e preferuar',
                'room_temperature' => 'Rregullo temperaturën e dhomës',
                'housekeeping_preference' => 'Përgatit udhëzimin e pastrimit',
                'service_schedule' => 'Planifiko orarin e shërbimit',
                'other_preferences' => 'Shqyrto kërkesat e tjera',
            ];
            $values = [];
            foreach ($titles as $key => $title) {
                $details = trim((string) ($preferences[$key] ?? ''));
                if ($details !== '') {
                    $values[$key] = ['title' => $title, 'details' => $details];
                }
            }

            $existingQuery = $this->pdo->prepare(
                "SELECT id,preference_key,status FROM guest_preparation_tasks "
                . "WHERE reservation_id=:reservation AND status='pending'",
            );
            $existingQuery->execute(['reservation' => $reservationId]);
            $existing = $existingQuery->fetchAll();
            $upsert = $this->pdo->prepare(
                'INSERT INTO guest_preparation_tasks(reservation_id,preference_key,title,details,created_by) '
                . 'VALUES(:reservation,:key,:title,:details,:actor) '
                . 'ON DUPLICATE KEY UPDATE title=IF(status=\'pending\',VALUES(title),title),'
                . 'details=IF(status=\'pending\',VALUES(details),details)',
            );
            foreach ($values as $key => $value) {
                $upsert->execute([
                    'reservation' => $reservationId,
                    'key' => $key,
                    'title' => $value['title'],
                    'details' => $value['details'],
                    'actor' => $actor,
                ]);
            }

            $removed = 0;
            $delete = $this->pdo->prepare(
                "DELETE FROM guest_preparation_tasks WHERE id=:id AND status='pending'",
            );
            foreach ($existing as $task) {
                if (!array_key_exists($task['preference_key'], $values)) {
                    $delete->execute(['id' => $task['id']]);
                    $removed += $delete->rowCount();
                }
            }

            $this->audit->record(
                $actor,
                'guest.preparation_generated',
                'reservation',
                $reservationId,
                null,
                ['task_count' => count($values), 'removed_pending_task_count' => $removed],
            );

            return count($values);
        });

        if ($count === 0) {
            throw new AppException('Nuk ka preferenca të reja për listë përgatitore.', 409);
        }

        return $count;
    }
    public function updatePreparationTask(
        int $taskId,
        string $status,
        ?int $assignee,
        ?string $due,
        string $note,
        int $actor,
        ?int $selfOnly = null,
    ): void {
        $this->transaction(function () use ($taskId, $status, $assignee, $due, $note, $actor, $selfOnly): void {
            $sql = 'SELECT * FROM guest_preparation_tasks WHERE id=:id';
            $params = ['id' => $taskId];
            if ($selfOnly !== null) {
                $sql .= ' AND assigned_to=:self';
                $params['self'] = $selfOnly;
            }
            $query = $this->pdo->prepare($sql . ' FOR UPDATE');
            $query->execute($params);
            $before = $query->fetch();
            if ($before === false) {
                throw new AppException('Detyra nuk u gjet ose nuk të është caktuar.', 404);
            }
            if (!in_array($status, ['pending', 'completed', 'unavailable'], true)) {
                throw new AppException('Statusi i detyrës nuk është i vlefshëm.', 422);
            }
            if (
                $selfOnly !== null
                && (($assignee !== null && $assignee !== $selfOnly) || $due !== null || $note !== '')
            ) {
                throw new AppException('Housekeeping mund të ndryshojë vetëm statusin e detyrës së vet.', 403);
            }

            if ($assignee !== null) {
                $staff = $this->pdo->prepare(
                    "SELECT id FROM users WHERE id=:id AND role IN ('admin','receptionist','housekeeping')",
                );
                $staff->execute(['id' => $assignee]);
                if ($staff->fetchColumn() === false) {
                    throw new AppException('Përgjegjësi duhet të jetë recepsion ose housekeeping.', 422);
                }
            }

            $effectiveAssignee = $selfOnly ?? $assignee;
            $effectiveDue = $selfOnly === null ? $due : $before['due_at'];
            if ($effectiveAssignee === null || $effectiveDue === null) {
                throw new AppException('Cakto përgjegjësin dhe afatin para përditësimit të detyrës.', 422);
            }

            $effectiveNote = $selfOnly === null ? ($note !== '' ? $note : null) : $before['staff_note'];
            $beforeAudit = [
                'status' => $before['status'],
                'assigned_to' => $before['assigned_to'] === null ? null : (int) $before['assigned_to'],
                'due_at' => $before['due_at'],
            ];
            $this->pdo->prepare(
                'UPDATE guest_preparation_tasks SET status=:status,assigned_to=:assigned,due_at=:due,staff_note=:note WHERE id=:id',
            )->execute([
                'status' => $status,
                'assigned' => $effectiveAssignee,
                'due' => $effectiveDue,
                'note' => $effectiveNote,
                'id' => $taskId,
            ]);

            $after = [
                'status' => $status,
                'assigned_to' => $effectiveAssignee,
                'due_at' => $effectiveDue,
            ];
            $this->pdo->prepare(
                'INSERT INTO guest_preparation_history(task_id,actor_id,action,before_data,after_data) '
                . 'VALUES(:task,:actor,\'updated\',:before,:after)',
            )->execute([
                'task' => $taskId,
                'actor' => $actor,
                'before' => json_encode($beforeAudit, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'after' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $this->audit->record(
                $actor,
                'guest.preparation_updated',
                'guest_preparation_task',
                $taskId,
                $beforeAudit,
                $after,
            );
        });
    }
    public function staff(): array
    {
        return $this->pdo->query(
            "SELECT id,name,role FROM users WHERE role IN ('admin','receptionist','housekeeping') ORDER BY name",
        )->fetchAll();
    }

    private function transaction(callable $fn): mixed {$this->pdo->beginTransaction();try{$result=$fn();$this->pdo->commit();return $result;}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}}
}

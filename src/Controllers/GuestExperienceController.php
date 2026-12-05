<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Enums\RolePermissions;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\GuestExperienceRepository;

final readonly class GuestExperienceController
{
    public function __construct(private GuestExperienceRepository $experience){}

    public function index(): void
    {
        $user = Auth::requirePermission('guest_experience.preparation.view');
        $today = date('Y-m-d');
        $to = (new \DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d');
        $from = Input::string($_GET, 'from') ?: $today;
        $until = Input::string($_GET, 'to') ?: $to;
        $status = Input::string($_GET, 'status');
        if (!$this->date($from) || !$this->date($until) || $from > $until
            || !in_array($status, ['', 'pending', 'completed', 'unavailable'], true)) {
            throw new AppException('Filtrat nuk janë validë.', 422);
        }

        $canManage = RolePermissions::allows($user['role'], 'guest_experience.manage');
        $assignee = $user['role'] === 'housekeeping' ? (int) $user['id'] : null;
        Response::html(View::render('guests/experience', [
            'title' => tr('VIP dhe përgatitja e mysafirit'),
            'user' => $user,
            'vipReservations' => $canManage
                ? $this->experience->upcomingVip($from, $until, trim(Input::string($_GET, 'q')))
                : [],
            'tasks' => $this->experience->workQueue($from, $until, $status, $assignee),
            'from' => $from,
            'to' => $until,
            'status' => $status,
            'canManage' => $canManage,
            'canUpdate' => RolePermissions::allows($user['role'], 'guest_experience.preparation.update'),
            'staff' => $canManage ? $this->experience->staff() : [],
        ]));
    }

    public function markReservationVip(string $id): void {$user=Auth::requirePermission('guest_experience.manage');Csrf::verifyRequest();$vip=Input::string($_POST,'is_vip')==='1';$reason=trim(Input::string($_POST,'vip_reason'));if($vip&&($reason===''||mb_strlen($reason)>250))throw new AppException('Shëno kategorinë ose arsyen e statusit VIP (deri 250 karaktere).',422);$this->experience->setReservationVip((int)$id,$vip,$reason,(int)$user['id']);Flash::add('success',$vip?'Rezervimi u shënua VIP.':'Shenja VIP u hoq nga rezervimi.');Response::redirect('/reservations/'.(int)$id);}
    public function markGuestVip(string $id): void {$user=Auth::requirePermission('guest_experience.manage');Csrf::verifyRequest();$vip=Input::string($_POST,'vip_status')==='1';$reason=trim(Input::string($_POST,'vip_reason'));if($vip&&($reason===''||mb_strlen($reason)>250))throw new AppException('Shëno kategorinë ose arsyen e statusit VIP.',422);$this->experience->setGuestVip((int)$id,$vip,$reason,(int)$user['id']);Flash::add('success','Profili VIP i mysafirit u përditësua.');Response::redirect('/admin/guests/'.(int)$id);}
    public function preparation(string $id): void
    {
        $user = Auth::requirePermission('guest_experience.preparation.view');
        $reservationId = (int) $id;
        $selfOnly = $user['role'] === 'housekeeping';
        if ($selfOnly && !$this->experience->hasAssignedPreparationTask($reservationId, (int) $user['id'])) {
            throw new AppException('Rezervimi nuk u gjet ose nuk të është caktuar.', 404);
        }
        $reservation = $this->experience->reservation($reservationId);
        if ($reservation === null) {
            throw new AppException('Rezervimi nuk u gjet.', 404);
        }

        $this->experience->logPreparationView($reservationId, (int) $user['id']);
        $canManage = RolePermissions::allows($user['role'], 'guest_experience.preparation.manage');
        $preferences = $canManage && $reservation['guest_user_id'] !== null
            ? $this->experiencePreferences((int) $reservation['guest_user_id'])
            : [];
        Response::html(View::render('guests/preparation', [
            'title' => tr('Përgatitja e qëndrimit'),
            'user' => $user,
            'reservation' => $reservation,
            'preferences' => $preferences,
            'tasks' => $this->experience->preparationTasks(
                $reservationId,
                $selfOnly ? (int) $user['id'] : null,
            ),
            'staff' => $canManage ? $this->experience->staff() : [],
            'canManage' => $canManage,
            'canUpdate' => RolePermissions::allows($user['role'], 'guest_experience.preparation.update'),
        ]));
    }
    private function experiencePreferences(int $userId): array {return $this->experience->sharedPreferences($userId);}
    public function generatePreparation(string $id): void {$user=Auth::requirePermission('guest_experience.preparation.manage');Csrf::verifyRequest();$count=$this->experience->generatePreparation((int)$id,(int)$user['id']);Flash::add('success',$count.' '.tr('preferenca u përfshinë në listën e përgatitjes.'));Response::redirect('/reservations/'.(int)$id.'/preparation');}
    public function updateTask(string $id): void {$user=Auth::requirePermission('guest_experience.preparation.update');Csrf::verifyRequest();$status=Input::string($_POST,'status');$assignee=Input::string($_POST,'assigned_to');$due=Input::string($_POST,'due_at');$note=trim(Input::string($_POST,'staff_note'));if(!in_array($status,['pending','completed','unavailable'],true)||($assignee!==''&&!ctype_digit($assignee))||mb_strlen($note)>500||($due!==''&&!$this->localDateTime($due)))throw new AppException('Të dhënat e detyrës nuk janë valide.',422);$selfOnly=$user['role']==='housekeeping'?(int)$user['id']:null;if($selfOnly!==null){$assignee='';$due='';$note='';}$this->experience->updatePreparationTask((int)$id,$status,$assignee===''?null:(int)$assignee,$due===''?null:str_replace('T',' ',$due).':00',$note,(int)$user['id'],$selfOnly);Flash::add('success','Detyra përgatitore u përditësua.');Response::redirect('/operations/guest-experience');}
    private function date(string $s): bool {$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d!==false&&$d->format('Y-m-d')===$s;}
    private function localDateTime(string $s): bool {$d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$s);return $d!==false&&$d->format('Y-m-d\TH:i')===$s;}
}

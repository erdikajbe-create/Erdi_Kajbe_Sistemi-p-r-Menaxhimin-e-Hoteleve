<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Input;
use HotelHub\Core\DomainEvents;
use HotelHub\Enums\RoomStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\RoomTypeRepository;
use PDO;
use PDOException;

final readonly class RoomManagementService
{
    public function __construct(
        private PDO $pdo,
        private RoomRepository $rooms,
        private RoomOperationsRepository $operations,
        private RoomTypeRepository $types,
        private DomainEvents $events,
    ) {
    }

    public function createType(array $input, ?string $imagePath = null, ?int $actorId = null): void
    {
        $data = $this->validateType($input);
        $amenityIds = $this->amenityIds($input);
        $this->pdo->beginTransaction();
        try {
            $id = $this->types->create(
                $data['name'],
                $data['name_en'] ?: null,
                $data['description'] ?: null,
                $data['description_en'] ?: null,
                $imagePath,
                $data['base_price'],
                (int) $data['capacity'],
            );
            $this->types->setAmenities($id, $amenityIds);
            $this->events->dispatch('room_type.created', ['id' => $id, 'actor_id' => $actorId, 'before' => null,
                'after' => $data + ['image_path' => $imagePath, 'amenity_ids' => $amenityIds]]);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback();
            $this->events->rolledBack();
            $this->translateConstraint($exception, 'Ky emër i llojit të dhomës ekziston tashmë.');
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->events->rolledBack();
            throw $exception;
        }
    }

    public function updateType(int $id, array $input, ?string $imagePath = null, bool $removeImage = false, ?int $actorId = null): void
    {
        $data = $this->validateType($input);
        $amenityIds = $this->amenityIds($input);
        $this->pdo->beginTransaction();
        try {
            $existing = $this->types->lock($id);
            if ($existing === null) throw new AppException('Lloji i dhomës nuk u gjet.', 404);
            $this->types->update(
                $id,
                $data['name'],
                $data['name_en'] ?: null,
                $data['description'] ?: null,
                $data['description_en'] ?: null,
                $removeImage ? null : ($imagePath ?? ($existing['image_path'] ?? null)),
                $data['base_price'],
                (int) $data['capacity'],
            );
            $this->types->setAmenities($id, $amenityIds);
            $this->events->dispatch('room_type.updated', ['id' => $id, 'actor_id' => $actorId,
                'before' => $this->typeEventData($existing),
                'after' => $data + ['image_path' => $removeImage ? null : ($imagePath ?? ($existing['image_path'] ?? null)), 'amenity_ids' => $amenityIds]]);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback();
            $this->events->rolledBack();
            $this->translateConstraint($exception, 'Ky emër i llojit të dhomës ekziston tashmë.');
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->events->rolledBack();
            throw $exception;
        }
    }

    public function deleteType(int $id, ?int $actorId = null): void
    {
        $this->pdo->beginTransaction();
        try {
            $existing = $this->types->lock($id);
            if ($existing === null) throw new AppException('Lloji i dhomës nuk u gjet.', 404);
            $lockedRooms = [];
            foreach ($this->rooms->idsForType($id) as $roomId) {
                $room = $this->rooms->lock($roomId);
                if ($room !== null) $lockedRooms[$roomId] = $room;
            }
            if ($this->rooms->typeHasReservations($id)) {
                throw new AppException('Lloji i dhomës nuk mund të fshihet sepse ka rezervime të lidhura.', 409);
            }
            foreach ($lockedRooms as $roomId => $room) {
                $this->events->dispatch('room.deleted', ['id' => $roomId, 'actor_id' => $actorId, 'before' => $room, 'after' => null]);
                $this->rooms->delete($roomId);
            }
            $this->events->dispatch('room_type.deleted', ['id' => $id, 'actor_id' => $actorId,
                'before' => $this->typeEventData($existing) + $this->types->typeDeletionImpact($id), 'after' => null]);
            $this->types->delete($id);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback();
            $this->events->rolledBack();
            if ($exception->getCode() === '23000') throw new AppException('Lloji i dhomës ka të dhëna të lidhura dhe nuk mund të fshihet.', 409, $exception);
            throw $exception;
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->events->rolledBack();
            throw $exception;
        }
    }

    public function createRoom(array $input, ?int $actorId = null): void
    {
        $data = $this->validateRoom($input);
        try {
            $this->pdo->beginTransaction();
            $id = $this->rooms->create((int) $data['room_type_id'], $data['number'], (int) $data['floor']);
            $this->events->dispatch('room.created', ['id' => $id, 'actor_id' => $actorId, 'before' => null,
                'after' => ['room_type_id' => (int) $data['room_type_id'], 'number' => $data['number'], 'floor' => (int) $data['floor'], 'status' => 'available']]);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback();
            $this->events->rolledBack();
            $this->translateConstraint($exception, 'Numri i dhomës ekziston ose lloji nuk është i vlefshëm.');
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->events->rolledBack();
            throw $exception;
        }
    }

    public function updateRoom(int $id, array $input, ?int $actorId = null): void
    {
        $data = $this->validateRoom($input);
        $this->pdo->beginTransaction();
        try {
            $before = $this->rooms->lock($id);
            if ($before === null) throw new AppException('Dhoma nuk u gjet.', 404);
            if ((int) $before['room_type_id'] !== (int) $data['room_type_id'] && $this->rooms->hasActiveOrUpcomingReservations($id)) {
                throw new AppException('Nuk mund të ndryshohet lloji i dhomës sepse dhoma ka rezervim aktiv ose të ardhshëm.', 409);
            }
            $this->rooms->update($id, (int) $data['room_type_id'], $data['number'], (int) $data['floor']);
            $this->events->dispatch('room.updated', ['id' => $id, 'actor_id' => $actorId, 'before' => $before,
                'after' => ['room_type_id' => (int) $data['room_type_id'], 'number' => $data['number'], 'floor' => (int) $data['floor'], 'status' => $before['status']]]);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback();
            $this->events->rolledBack();
            $this->translateConstraint($exception, 'Numri i dhomës ekziston ose lloji nuk është i vlefshëm.');
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->events->rolledBack();
            throw $exception;
        }
    }

    public function deleteRoom(int $id, ?int $actorId = null): void
    {
        $this->pdo->beginTransaction();
        try {
            $room = $this->rooms->lock($id);
            if ($room === null) throw new AppException('Dhoma nuk u gjet.', 404);
            if ($this->rooms->hasReservations($id)) throw new AppException('Dhoma nuk mund të fshihet sepse ka rezervime të lidhura.', 409);
            $this->events->dispatch('room.deleted', ['id' => $id, 'actor_id' => $actorId, 'before' => $room, 'after' => null]);
            $this->rooms->delete($id);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback();
            $this->events->rolledBack();
            if ($exception->getCode() === '23000') throw new AppException('Dhoma nuk mund të fshihet për shkak të të dhënave të lidhura.', 409, $exception);
            throw $exception;
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->events->rolledBack();
            throw $exception;
        }
    }

    public function changeRoomStatus(int $id, string $status, int $actorId): void
    {
        $target = RoomStatus::tryFrom($status);
        if ($target === null) throw new ValidationException(['status' => 'Zgjidhni një status të vlefshëm.']);
        if ($target === RoomStatus::Occupied) throw new ValidationException(['status' => 'Statusi "E zënë" vendoset automatikisht gjatë check-in.']);
        $this->pdo->beginTransaction();
        try {
            $room = $this->operations->lockRoom($id);
            if ($room === null) throw new AppException('Dhoma nuk u gjet.', 404);
            if ($room['status'] === RoomStatus::Occupied->value || $this->rooms->hasActiveStay($id)) throw new ValidationException(['status' => 'Dhoma ka mysafir brenda; statusi ndryshon me check-out.']);
            if ($target === RoomStatus::Available) {
                if ($room['housekeeping_status'] !== 'ready') throw new ValidationException(['status' => 'Përfundoni pastrimin para se dhoma të shënohet e lirë.']);
                if ($this->operations->hasActiveMaintenance($id)) throw new ValidationException(['status' => 'Zgjidhni raportimet aktive të mirëmbajtjes para hapjes së dhomës.']);
            }
            if ($target !== RoomStatus::Maintenance && $this->operations->hasActiveMaintenance($id)) throw new ValidationException(['status' => 'Zgjidhni raportimet aktive të mirëmbajtjes para ndryshimit të statusit.']);
            $before = ['status' => (string) $room['status'], 'housekeeping_status' => (string) $room['housekeeping_status']];
            if ($target === RoomStatus::Cleaning && $room['housekeeping_status'] !== 'needs_cleaning') {
                $this->operations->updateHousekeepingStatus($id, 'needs_cleaning');
                $this->operations->recordHousekeepingChange($id, (string) $room['number'], (string) $room['housekeeping_status'], 'needs_cleaning', $actorId, 'Statusi i dhomës u vendos në pastrim');
            }
            $this->rooms->updateStatus($id, $target->value);
            $after = ['room_type_id' => (int) $room['room_type_id'], 'status' => $target->value,
                'housekeeping_status' => $target === RoomStatus::Cleaning ? 'needs_cleaning' : $before['housekeeping_status']];
            if ($before['status'] !== $after['status'] || $before['housekeeping_status'] !== $after['housekeeping_status']) {
                $this->events->dispatch('room.status_changed', ['id' => $id, 'actor_id' => $actorId, 'before' => $before, 'after' => $after]);
            }
            $this->pdo->commit();
            $this->events->committed();
        } catch (\Throwable $exception) {
            $this->rollback();
            $this->events->rolledBack();
            throw $exception;
        }
    }
    public function createAmenity(array $input, ?int $actorId = null): void
    {
        $name = trim(Input::string($input, 'name'));
        $nameEn = trim(Input::string($input, 'name_en'));
        if ($name === '' || mb_strlen($name) > 80) throw new ValidationException(['name' => 'Shkruani emrin e pajisjes (deri në 80 karaktere).']);
        if (mb_strlen($nameEn) > 80) throw new ValidationException(['name_en' => 'Emri anglisht nuk mund të jetë më i gjatë se 80 karaktere.']);
        $this->pdo->beginTransaction();
        try {
            $id = $this->types->createAmenity($name, $nameEn !== '' ? $nameEn : null);
            $this->events->dispatch('amenity.created', ['id' => $id, 'actor_id' => $actorId, 'before' => null, 'after' => ['name' => $name, 'name_en' => $nameEn ?: null]]);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback(); $this->events->rolledBack();
            $this->translateConstraint($exception, 'Kjo pajisje ekziston tashmë.');
        } catch (\Throwable $exception) {
            $this->rollback(); $this->events->rolledBack(); throw $exception;
        }
    }

    public function deleteAmenity(int $id, ?int $actorId = null): void
    {
        $this->pdo->beginTransaction();
        try {
            $before = $this->types->amenity($id);
            if ($before === null) throw new AppException('Pajisja nuk u gjet.', 404);
            $this->events->dispatch('amenity.deleted', ['id' => $id, 'actor_id' => $actorId, 'before' => $before, 'after' => null]);
            $this->types->deleteAmenity($id);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback(); $this->events->rolledBack();
            throw new AppException('Pajisja nuk mund të fshihet.', 409, $exception);
        } catch (\Throwable $exception) {
            $this->rollback(); $this->events->rolledBack(); throw $exception;
        }
    }

    public function updateAmenity(int $id, array $input, ?int $actorId = null): void
    {
        $name = trim(Input::string($input, 'name'));
        $nameEn = trim(Input::string($input, 'name_en'));
        if ($name === '' || mb_strlen($name) > 80) throw new ValidationException(['name' => 'Shkruani emrin e pajisjes (deri në 80 karaktere).']);
        if (mb_strlen($nameEn) > 80) throw new ValidationException(['name_en' => 'Emri anglisht nuk mund të jetë më i gjatë se 80 karaktere.']);
        $this->pdo->beginTransaction();
        try {
            $before = $this->types->amenity($id);
            if ($before === null) throw new AppException('Pajisja nuk u gjet.', 404);
            $after = ['name' => $name, 'name_en' => $nameEn !== '' ? $nameEn : null];
            $this->types->updateAmenity($id, $name, $after['name_en']);
            $this->events->dispatch('amenity.updated', ['id' => $id, 'actor_id' => $actorId, 'before' => $before, 'after' => $after]);
            $this->pdo->commit();
            $this->events->committed();
        } catch (PDOException $exception) {
            $this->rollback(); $this->events->rolledBack();
            $this->translateConstraint($exception, 'Kjo pajisje ekziston tashmë.');
        } catch (\Throwable $exception) {
            $this->rollback(); $this->events->rolledBack(); throw $exception;
        }
    }

    /** @return array<string, mixed> */
    private function typeEventData(array $type): array
    {
        return array_intersect_key($type, array_flip(['name','name_en','description','description_en','image_path','base_price','capacity']))
            + ['amenity_ids' => array_map('intval', array_column($type['amenities'] ?? [], 'id'))];
    }
    private function requireType(int $id): array
    {
        $type = $this->types->find($id);
        if ($type === null) {
            throw new AppException('Lloji i dhomës nuk u gjet.', 404);
        }

        return $type;
    }

    private function requireAmenity(int $id): void
    {
        if (!in_array($id, array_map('intval', array_column($this->types->amenities(), 'id')), true)) {
            throw new AppException('Pajisja nuk u gjet.', 404);
        }
    }

    private function requireRoom(int $id): array
    {
        $room = $this->rooms->find($id);
        if ($room === null) {
            throw new AppException('Dhoma nuk u gjet.', 404);
        }

        return $room;
    }

    /**
     * @return array{name: string, name_en: string, description: string, description_en: string, base_price: string, capacity: string}
     */
    private function validateType(array $input): array
    {
        $errors = [];
        $name = trim(Input::string($input, 'name'));
        $nameEn = trim(Input::string($input, 'name_en'));
        $description = trim(Input::string($input, 'description'));
        $descriptionEn = trim(Input::string($input, 'description_en'));
        $price = trim(Input::string($input, 'base_price'));
        $capacity = trim(Input::string($input, 'capacity'));

        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = 'Emri është i detyrueshëm (deri në 80 karaktere).';
        }
        if (mb_strlen($nameEn) > 80) {
            $errors['name_en'] = 'Emri anglisht nuk mund të jetë më i gjatë se 80 karaktere.';
        }
        if ($description !== '' && mb_strlen($description) > 5000) {
            $errors['description'] = 'Përshkrimi është shumë i gjatë.';
        }
        if ($descriptionEn !== '' && mb_strlen($descriptionEn) > 5000) {
            $errors['description_en'] = 'Përshkrimi anglisht është shumë i gjatë.';
        }
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $price) || self::isZeroAmount($price)) {
            $errors['base_price'] = 'Shkruani një çmim pozitiv me deri në dy shifra dhjetore.';
        }
        if (filter_var($capacity, FILTER_VALIDATE_INT) === false || (int) $capacity < 1 || (int) $capacity > 6) {
            $errors['capacity'] = 'Kapaciteti duhet të jetë nga 1 deri në 6.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return ['name' => $name, 'name_en' => $nameEn, 'description' => $description, 'description_en' => $descriptionEn, 'base_price' => $price, 'capacity' => $capacity];
    }

    /**
     * @return array{room_type_id: string, number: string, floor: string}
     */
    private function validateRoom(array $input): array
    {
        $errors = [];
        $typeId = trim(Input::string($input, 'room_type_id'));
        $number = trim(Input::string($input, 'number'));
        $floor = trim(Input::string($input, 'floor'));

        if (filter_var($typeId, FILTER_VALIDATE_INT) === false || (int) $typeId < 1) {
            $errors['room_type_id'] = 'Zgjidhni llojin e dhomës.';
        }
        if ($number === '' || mb_strlen($number) > 10) {
            $errors['number'] = 'Numri i dhomës është i detyrueshëm (deri në 10 karaktere).';
        }
        if (filter_var($floor, FILTER_VALIDATE_INT) === false || (int) $floor < -128 || (int) $floor > 127) {
            $errors['floor'] = 'Kati duhet të jetë numër i plotë nga -128 deri në 127.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return ['room_type_id' => $typeId, 'number' => $number, 'floor' => $floor];
    }

    private function amenityIds(array $input): array
    {
        $ids = $input['amenities'] ?? [];
        if (!is_array($ids)) {
            throw new ValidationException(['amenities' => 'Përzgjedhja e pajisjeve nuk është e vlefshme.']);
        }

        foreach ($ids as $id) {
            if (filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
                throw new ValidationException(['amenities' => 'Përzgjedhja e pajisjeve nuk është e vlefshme.']);
            }
        }

        return array_map('intval', $ids);
    }

    private static function isZeroAmount(string $amount): bool
    {
        return trim(str_replace('.', '', $amount), '0') === '';
    }

    private function translateConstraint(PDOException $exception, string $message): never
    {
        if ($exception->getCode() === '23000') {
            throw new AppException($message, 409, $exception);
        }

        throw $exception;
    }

    private function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}

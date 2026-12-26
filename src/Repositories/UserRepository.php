<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, email, password_hash, role, session_version, is_active, email_verified_at, verification_expires FROM users WHERE email = :email LIMIT 1',
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, name, email, role, phone, created_at, session_version, is_active, email_verified_at FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();
        return $user === false ? null : $user;
    }

    public function create(string $name, string $email, string $passwordHash, string $role): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role, email_verified_at) '
            . 'VALUES (:name, :email, :password_hash, :role, :verified)',
        );
        $statement->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role,
            'verified' => $role === 'guest' ? null : date('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function listStaff(): array
    {
        $statement = $this->pdo->query(
            "SELECT id, name, email, role, phone, created_at, session_version, is_active, email_verified_at FROM users "
            . "WHERE role IN ('admin', 'receptionist', 'housekeeping', 'maintenance', 'finance') "
            . 'ORDER BY role, name',
        );

        return $statement->fetchAll();
    }

    public function listOperationalStaff(): array
    {
        return $this->pdo->query(
            "SELECT id, name, role FROM users "
            . "WHERE is_active=1 AND role IN ('admin', 'receptionist', 'housekeeping', 'maintenance') ORDER BY role, name",
        )->fetchAll();
    }

    public function listMaintenanceStaff(): array
    {
        return $this->pdo->query("SELECT id, name, role FROM users WHERE is_active=1 AND role = 'maintenance' ORDER BY name")->fetchAll();
    }
}

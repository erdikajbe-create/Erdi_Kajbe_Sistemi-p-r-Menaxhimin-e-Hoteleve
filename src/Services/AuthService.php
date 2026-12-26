<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Auth;
use HotelHub\Core\Input;
use HotelHub\Enums\UserRole;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\UserRepository;
use PDO;
use PDOException;

final readonly class AuthService
{
    public function __construct(
        private PDO $pdo,
        private UserRepository $users,
        private GuestRepository $guests,
        private ?AuditLogRepository $auditLogs = null,
        private ?EmailSender $mailer = null,
        private string $appUrl = '',
    ) {
    }

    public function registerGuest(array $input): void
    {
        $validated = $this->validateUser($input);
        $nameParts = preg_split('/\s+/', trim($validated['name']), 2);

        if ($nameParts === false || count($nameParts) < 2) {
            throw new ValidationException(['name' => 'Shkruani emrin dhe mbiemrin.']);
        }

        $this->pdo->beginTransaction();
        try {
            $userId = $this->users->create(
                $validated['name'],
                strtolower($validated['email']),
                password_hash($validated['password'], PASSWORD_DEFAULT),
                UserRole::Guest->value,
            );
            $this->guests->createForUser(
                $userId,
                $nameParts[0],
                $nameParts[1],
                strtolower($validated['email']),
            );
            $this->pdo->commit();
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            if ($exception->getCode() === '23000') {
                throw new AppException('Kjo adresë email është regjistruar tashmë.', 409, $exception);
            }

            throw $exception;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
        $this->sendVerification($userId, $validated['email']);
    }

    private function sendVerification(int $id, string $email): void
    {
        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        $save = $this->pdo->prepare("UPDATE users SET verification_hash=?, verification_expires=NOW()+INTERVAL 1 HOUR
            WHERE id=? AND is_active=1 AND email_verified_at IS NULL
            AND (verification_expires IS NULL OR verification_expires<=NOW()+INTERVAL 59 MINUTE)");
        $save->execute([$digest, $id]);
        if (!$save->rowCount()) return;
        $url = rtrim($this->appUrl, '/') . '/verify-email?token=' . $token;
        try {
            if (!$this->mailer || !preg_match('~^https?://~i', $url)) throw new \RuntimeException();
            $this->mailer->send($email, 'Hotel Erdi · Verifikimi i emailit',
                "Verifikoni emailin brenda 60 minutave.\nVerify your email within 60 minutes.\n\n" . $url);
        } catch (\Throwable $error) {
            $this->pdo->prepare('UPDATE users SET verification_hash=NULL, verification_expires=NULL WHERE id=? AND verification_hash=?')
                ->execute([$id, $digest]);
            throw new AppException('Llogaria u krijua, por emaili nuk u dërgua. Provoni të hyni për ta ridërguar.', 503);
        }
    }

    public function verifyEmail(string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
        $verify = $this->pdo->prepare('UPDATE users SET email_verified_at=NOW(), verification_hash=NULL, verification_expires=NULL
            WHERE verification_hash=? AND verification_expires>NOW() AND email_verified_at IS NULL AND is_active=1');
        $verify->execute([hash('sha256', $token)]);
        return $verify->rowCount() === 1;
    }

    public function updateStaff(int $id, array $input, int $actorId): void
    {
        $role = UserRole::tryFrom(Input::string($input, 'role'));
        $name = trim(Input::string($input, 'name'));
        $email = strtolower(trim(Input::string($input, 'email')));
        $phone = trim(Input::string($input, 'phone'));
        $active = Input::string($input, 'active');
        if ($id === $actorId || !$role || in_array($role, [UserRole::Guest, UserRole::Admin], true)) {
            throw new AppException('Nuk mund ta ndryshoni këtë rol.', 403);
        }
        if ($name === '' || mb_strlen($name)>100 || mb_strlen($phone)>30 || strlen($email)>150
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($active, ['0','1'], true)) {
            throw new AppException('Kontrolloni të dhënat e stafit.', 422);
        }
        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare("SELECT name,email,role,phone,is_active FROM users WHERE id=? AND role NOT IN ('admin','guest') FOR UPDATE");
            $select->execute([$id]);
            $before = $select->fetch();
            if (!$before) throw new AppException('Llogaria e stafit nuk u gjet.', 404);
            $after = ['name'=>$name, 'email'=>$email, 'phone'=>$phone ?: null, 'role'=>$role->value, 'is_active'=>(int) $active];
            $this->pdo->prepare('UPDATE users SET name=:name,email=:email,phone=:phone,role=:role,is_active=:is_active,
                session_version=session_version+1 WHERE id=:id')->execute($after + ['id'=>$id]);
            $this->auditLogs?->record($actorId, 'user.updated', 'user', $id, $before, $after);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if ($error instanceof PDOException && $error->getCode() === '23000') {
                throw new AppException('Kjo adresë email është regjistruar tashmë.', 409);
            }
            throw $error;
        }
    }

    public function refreshSession(): void
    {
        $session = Auth::user();
        if (!$session) return;
        $row = $this->users->findById((int) $session['id']);
        if (!$row || !$row['is_active'] || !$row['email_verified_at'] || $row['role'] !== $session['role']
            || (int) $row['session_version'] !== (int) ($session['session_version'] ?? 0)) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
    }

    public function createStaff(array $input, int $actorId): void
    {
        $validated = $this->validateUser($input);
        $role = UserRole::tryFrom(Input::string($input, 'role'));
        if ($role === null || in_array($role, [UserRole::Admin, UserRole::Guest], true)) {
            throw new ValidationException(['role' => 'Zgjidhni një rol të vlefshëm të stafit.']);
        }

        $this->pdo->beginTransaction();
        try {
            $userId = $this->users->create(
                $validated['name'],
                strtolower($validated['email']),
                password_hash($validated['password'], PASSWORD_DEFAULT),
                $role->value,
            );
            $this->auditLogs?->record($actorId, 'user.created', 'user', $userId, null, [
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'role' => $role->value,
            ]);
            $this->pdo->commit();
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($exception->getCode() === '23000') {
                throw new AppException('Kjo adresë email është regjistruar tashmë.', 409, $exception);
            }

            throw $exception;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function authenticate(string $email, string $password, string $ip): void
    {
        $this->removeExpiredAttempts();

        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts '
            . 'WHERE ip_address = :ip AND attempted_at > CURRENT_TIMESTAMP - INTERVAL 1 MINUTE',
        );
        $count->execute(['ip' => $ip]);

        if ((int) $count->fetchColumn() >= 5) {
            throw new AppException('Keni bërë shumë tentativa. Provoni përsëri pas një minute.', 429);
        }

        $user = $this->users->findByEmail(strtolower(trim($email)));
        if ($user === null || !$user['is_active'] || !password_verify($password, $user['password_hash'])) {
            $attempt = $this->pdo->prepare(
                'INSERT INTO login_attempts (ip_address, email) VALUES (:ip, :email)',
            );
            $attempt->execute([
                'ip' => $ip,
                'email' => strtolower(trim($email)),
            ]);

            throw new AppException('Email ose fjalëkalim i pasaktë.', 422, null, 'INVALID_CREDENTIALS');
        }

        if (!$user['email_verified_at']) {
            $this->sendVerification((int) $user['id'], $user['email']);
            throw new AppException('Verifikoni emailin para hyrjes. Kontrolloni kutinë e postës.', 403, null, 'EMAIL_UNVERIFIED');
        }

        $clear = $this->pdo->prepare('DELETE FROM login_attempts WHERE ip_address = :ip');
        $clear->execute(['ip' => $ip]);

        Auth::login([
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'session_version' => (int) $user['session_version'],
        ]);
    }

    private function removeExpiredAttempts(): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM login_attempts WHERE attempted_at < CURRENT_TIMESTAMP - INTERVAL 1 DAY',
        );
        $statement->execute();
    }

    /**
     * @return array{name: string, email: string, password: string}
     */
    private function validateUser(array $input): array
    {
        $errors = [];
        $name = trim(Input::string($input, 'name'));
        $email = strtolower(trim(Input::string($input, 'email')));
        $password = Input::string($input, 'password');
        $confirmation = Input::string($input, 'password_confirmation');

        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = $name === '' ? 'Shkruani emrin dhe mbiemrin.' : 'Emri nuk mund të kalojë 100 karaktere.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 150) {
            $errors['email'] = 'Shkruani një adresë email të vlefshme.';
        }
        if (mb_strlen($password) < 8) {
            $errors['password'] = 'Fjalëkalimi duhet të ketë të paktën 8 karaktere.';
        }
        if ($password !== $confirmation) {
            $errors['password_confirmation'] = 'Fjalëkalimet nuk përputhen.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return ['name' => $name, 'email' => $email, 'password' => $password];
    }
}

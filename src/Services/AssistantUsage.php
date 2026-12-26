<?php
declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Exceptions\AppException;
use PDO;

final readonly class AssistantUsage
{
    public function __construct(private PDO $pdo) {}

    public function message(string $ip, ?int $account): void
    {
        $window = intdiv(time(), 600) * 600;
        $this->consume('ip:' . hash('sha256', $ip), $window, 1, (int) ($_ENV['AI_IP_LIMIT'] ?? 40));
        if ($account) $this->consume('account:' . $account, $window, 1, (int) ($_ENV['AI_ACCOUNT_LIMIT'] ?? 20));
        if (random_int(1, 100) === 1) {
            $this->pdo->exec('DELETE FROM assistant_usage WHERE window_start < UNIX_TIMESTAMP()-172800 LIMIT 1000');
        }
    }

    /** Each tool round is a separate billable request. Keep the reservation on unknown outcomes. */
    public function reserve(int $bytes, int $output): array
    {
        $day = intdiv(time(), 86400) * 86400;
        $estimate = $bytes + $output;
        $this->consume('calls', $day, 1, (int) ($_ENV['AI_DAILY_CALLS'] ?? 500));
        $this->consume('tokens', $day, $estimate, (int) ($_ENV['AI_DAILY_TOKENS'] ?? 1000000));
        return [$day, $estimate];
    }

    public function settle(array $reservation, int $actual): void
    {
        [$day, $estimate] = $reservation;
        $this->pdo->prepare("UPDATE assistant_usage SET consumed=consumed+? WHERE bucket='tokens' AND window_start=?")
            ->execute([$actual - $estimate, $day]);
    }

    private function consume(string $bucket, int $window, int $amount, int $limit): void
    {
        $this->pdo->prepare('INSERT IGNORE INTO assistant_usage (bucket,window_start) VALUES (?,?)')->execute([$bucket, $window]);
        $claim = $this->pdo->prepare('UPDATE assistant_usage SET consumed=consumed+? WHERE bucket=? AND window_start=? AND consumed<=?');
        $claim->execute([$amount, $bucket, $window, $limit - $amount]);
        if (!$claim->rowCount()) throw new AppException('U arrit kufiri i asistentit. Provoni më vonë.', 429, null, 'AI_BUDGET_LIMIT');
    }
}

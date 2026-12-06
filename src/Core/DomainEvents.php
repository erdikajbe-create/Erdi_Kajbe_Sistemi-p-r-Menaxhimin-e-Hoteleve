<?php

declare(strict_types=1);

namespace HotelHub\Core;

use Throwable;

/** Small request-scoped dispatcher for transactional and post-commit domain effects. */
final class DomainEvents
{
    /** @var array<string, list<callable(array<string, mixed>): void>> */
    private array $synchronous = [];

    /** @var array<string, list<callable(array<string, mixed>): void>> */
    private array $afterCommit = [];

    /** @var list<array{event: string, payload: array<string, mixed>}> */
    private array $pending = [];

    public function on(string $event, callable $listener): void
    {
        $this->synchronous[$event][] = $listener;
    }

    public function onAfterCommit(string $event, callable $listener): void
    {
        $this->afterCommit[$event][] = $listener;
    }

    /** Synchronous listeners run now; post-commit listeners wait for committed(). */
    public function dispatch(string $event, array $payload): void
    {
        foreach ($this->synchronous[$event] ?? [] as $listener) {
            $listener($payload);
        }

        if (($this->afterCommit[$event] ?? []) !== []) {
            $this->pending[] = ['event' => $event, 'payload' => $payload];
        }
    }

    /** Run best-effort effects only after the owning database transaction committed. */
    public function committed(): void
    {
        $pending = $this->pending;
        $this->pending = [];
        foreach ($pending as $item) {
            foreach ($this->afterCommit[$item['event']] ?? [] as $listener) {
                try {
                    $listener($item['payload']);
                } catch (Throwable $exception) {
                    error_log(sprintf('Domain event %s after-commit listener failed: %s', $item['event'], $exception->getMessage()));
                }
            }
        }
    }

    /** Discard queued effects when the owning transaction rolled back. */
    public function rolledBack(): void
    {
        $this->pending = [];
    }
}

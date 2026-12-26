<?php

declare(strict_types=1);

namespace HotelHub\Controllers\Api;

use HotelHub\Core\Csrf;
use HotelHub\Core\Locale;
use HotelHub\Core\Request;
use HotelHub\Core\Response;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Services\HotelAssistantService;
use HotelHub\Services\AssistantUsage;

final readonly class AssistantApiController
{
    public function __construct(private HotelAssistantService $assistant, private AssistantUsage $usage)
    {
    }

    public function chat(): void
    {
        Csrf::verifyRequest();
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768) {
            throw new AppException('Mesazhi është tepër i gjatë. Shkurtojeni bisedën dhe provoni përsëri.', 413, null, 'AI_REQUEST_TOO_LARGE');
        }
        $now = time();
        $attempts = \array_values(\array_filter(
            $_SESSION['_assistant_attempts'] ?? [],
            static fn (mixed $time): bool => \is_int($time) && $time > $now - 600,
        ));
        if (\count($attempts) >= 20) {
            throw new AppException('Keni dërguar disa mesazhe radhazi. Prisni pak dhe provoni përsëri.', 429, null, 'AI_CHAT_RATE_LIMITED');
        }
        $attempts[] = $now;
        $_SESSION['_assistant_attempts'] = $attempts;

        $input = Request::input();
        $message = \trim(\is_string($input['message'] ?? null) ? $input['message'] : '');
        if ($message === '' || mb_strlen($message) > 1500) {
            throw new ValidationException(['message' => 'Shkruani një mesazh deri në 1,500 karaktere.']);
        }

        $history = [];
        foreach (\array_slice(\is_array($input['history'] ?? null) ? $input['history'] : [], -10) as $turn) {
            if (!\is_array($turn) || !\in_array($turn['role'] ?? null, ['user', 'assistant'], true)
                || !\is_string($turn['content'] ?? null)) {
                continue;
            }
            $content = trim($turn['content']);
            if ($content !== '') {
                $history[] = ['role' => $turn['role'], 'content' => mb_substr($content, 0, 1500)];
            }
        }

        $user = $_SESSION['user'] ?? null;
        $this->usage->message(Request::ip(), isset($user['id']) ? (int) $user['id'] : null);
        $userState = \is_array($user) && ($user['role'] ?? null) === 'guest'
            ? 'i kyçur si mysafir'
            : 'mysafir anonim';

        $data = $this->assistant->reply(
            $message,
            $history,
            Locale::current(),
            $userState,
        );
        $data['request_id'] = bin2hex(random_bytes(12));

        Response::json(['success' => true, 'data' => $data]);
    }
}

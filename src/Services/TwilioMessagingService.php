<?php

declare(strict_types=1);

namespace HotelHub\Services;

use RuntimeException;

final readonly class TwilioMessagingService implements GuestMessageSender
{
    public function __construct(private array $config) {}

    public function isConfigured(string $channel): bool
    {
        $from = (string) ($this->config[$channel === 'whatsapp' ? 'twilio_from_whatsapp' : 'twilio_from_sms'] ?? '');
        return in_array($channel, ['sms', 'whatsapp'], true)
            && trim((string) ($this->config['twilio_account_sid'] ?? '')) !== ''
            && trim((string) ($this->config['twilio_auth_token'] ?? '')) !== ''
            && trim($from) !== '';
    }

    /** @return array{ok: bool, id?: string, error?: string} */
    public function send(string $channel, string $to, string $body): array
    {
        $sid = (string) ($this->config['twilio_account_sid'] ?? '');
        $token = (string) ($this->config['twilio_auth_token'] ?? '');
        $from = (string) ($this->config[$channel === 'whatsapp' ? 'twilio_from_whatsapp' : 'twilio_from_sms'] ?? '');
        if ($sid === '' || $token === '' || $from === '') return ['ok' => false, 'error' => 'Twilio nuk është konfiguruar.'];
        if (preg_match('/^\+[1-9]\d{7,14}$/', $to) !== 1) return ['ok' => false, 'error' => 'Numër telefoni i pavlefshëm.'];
        $destination = $channel === 'whatsapp' ? 'whatsapp:' . $to : $to;
        if ($channel === 'whatsapp' && !str_starts_with($from, 'whatsapp:')) $from = 'whatsapp:' . $from;
        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Authorization: Basic " . base64_encode($sid . ':' . $token) . "\r\nContent-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query(['To' => $destination, 'From' => $from, 'Body' => $body]), 'timeout' => 8, 'ignore_errors' => true,
        ]]);
        try {
            $response = @file_get_contents($url, false, $context);
            $status = 0;
            foreach ($http_response_header ?? [] as $header) if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $m)) $status = (int) $m[1];
            $json = is_string($response) ? json_decode($response, true) : null;
            if ($status >= 200 && $status < 300 && is_array($json) && is_string($json['sid'] ?? null)) return ['ok' => true, 'id' => $json['sid']];
            return ['ok' => false, 'error' => is_array($json) ? (string) ($json['message'] ?? 'Twilio refuzoi dërgimin.') : 'Lidhja me Twilio dështoi.'];
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}

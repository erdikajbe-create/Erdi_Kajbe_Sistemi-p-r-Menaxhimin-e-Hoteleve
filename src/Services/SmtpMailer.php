<?php

declare(strict_types=1);

namespace HotelHub\Services;

use RuntimeException;

final readonly class SmtpMailer implements HtmlEmailSender
{
    /** @param array{host: string, port: int, username: string, password: string, encryption: string, from: string, from_name: string} $config */
    public function __construct(private array $config)
    {
    }

    public function isConfigured(): bool
    {
        return trim($this->config['host']) !== ''
            && trim($this->config['from']) !== ''
            && $this->config['port'] > 0;
    }

    public function send(string $to, string $subject, string $body): void
    {
        $this->deliver($to, $subject, $body, null);
    }

    public function sendHtml(string $to, string $subject, string $text, string $html): void
    {
        $this->deliver($to, $subject, $text, $html);
    }

    private function deliver(string $to, string $subject, string $body, ?string $html): void
    {
        $to = trim($to);
        if (!$this->isConfigured()) {
            throw new RuntimeException('SMTP is not configured.');
        }
        $from = trim($this->config['from']);
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('SMTP recipient or sender address is invalid.');
        }
        $host = $this->config['host'];
        $transport = $this->config['encryption'] === 'ssl' ? 'ssl://' : 'tcp://';
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $socket = @stream_socket_client($transport . $host . ':' . $this->config['port'], $errorCode, $errorMessage, 12, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            throw new RuntimeException('Could not connect to SMTP server (code ' . (int) $errorCode . ').', (int) $errorCode);
        }
        stream_set_timeout($socket, 12);
        try {
            $this->expect($socket, [220]);
            $this->command($socket, 'EHLO hotelhub.local', [250]);
            if ($this->config['encryption'] === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);
                if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('Could not establish encrypted SMTP connection.');
                }
                $this->command($socket, 'EHLO hotelhub.local', [250]);
            }
            if ($this->config['username'] !== '') {
                $this->command($socket, 'AUTH LOGIN', [334]);
                $this->command($socket, base64_encode($this->config['username']), [334]);
                $this->command($socket, base64_encode($this->config['password']), [235]);
            }
            $this->command($socket, 'MAIL FROM:<' . $from . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);
            $safeFromName = str_replace(["\r", "\n"], '', $this->config['from_name']);
            $headers = [
                'From: =?UTF-8?B?' . base64_encode($safeFromName) . '?= <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: ' . mb_encode_mimeheader(str_replace(["\r", "\n"], '', $subject), 'UTF-8', 'B', "\r\n", 9),
                'Date: ' . date(DATE_RFC2822),
                'MIME-Version: 1.0',
            ];
            $data = implode("\r\n", $headers) . "\r\n" . self::mimeBody($body, $html);
            $data = preg_replace('/(?m)^\./', '..', $data) ?? $data;
            fwrite($socket, $data . ".\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    private static function mimeBody(string $text, ?string $html): string
    {
        $part = static fn (string $type, string $content): string =>
            "Content-Type: text/{$type}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($content), 76, "\r\n");
        if ($html === null) return $part('plain', $text);

        $boundary = 'hotelhub_' . bin2hex(random_bytes(16));
        return "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n"
            . "--{$boundary}\r\n" . $part('plain', $text)
            . "--{$boundary}\r\n" . $part('html', $html)
            . "--{$boundary}--\r\n";
    }

    /** @param list<int> $expected */
    private function command($socket, string $command, array $expected): string
    {
        fwrite($socket, $command . "\r\n");
        return $this->expect($socket, $expected);
    }

    /** @param list<int> $expected */
    private function expect($socket, array $expected): string
    {
        $response = '';
        do {
            $line = fgets($socket, 2048);
            if ($line === false) {
                throw new RuntimeException('SMTP server closed the connection unexpectedly.');
            }
            $response .= $line;
        } while (preg_match('/^\d{3} /', $line) !== 1);

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new RuntimeException('SMTP server rejected a message (status ' . $code . ').');
        }
        return $response;
    }
}

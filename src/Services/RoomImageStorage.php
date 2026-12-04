<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Exceptions\ValidationException;

final readonly class RoomImageStorage
{
    private const MAX_BYTES = 5_242_880;
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @param array<string, mixed>|null $file */
    public function store(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name'])) {
            throw new ValidationException(['image' => 'Ngarkimi i fotografisë dështoi. Provo përsëri.']);
        }

        $tmpPath = $file['tmp_name'];
        $size = filesize($tmpPath);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new ValidationException(['image' => 'Fotografia duhet të jetë më e vogël se 5 MB.']);
        }

        $info = @getimagesize($tmpPath);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
        if ($info === false || !isset(self::MIME_EXTENSIONS[$mime]) || ($info['mime'] ?? '') !== $mime
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 5000 || $info[1] > 5000) {
            throw new ValidationException(['image' => 'Përdor fotografi JPG, PNG ose WebP me përmasa deri në 5000 × 5000 pikselë.']);
        }

        $directory = dirname(__DIR__, 2) . '/public/uploads/room-types';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new ValidationException(['image' => 'Dosja e fotografive nuk mund të krijohet.']);
        }

        $filename = bin2hex(random_bytes(16)) . '.' . self::MIME_EXTENSIONS[$mime];
        if (!move_uploaded_file($tmpPath, $directory . '/' . $filename)) {
            throw new ValidationException(['image' => 'Fotografia nuk mund të ruhet në server.']);
        }

        return 'uploads/room-types/' . $filename;
    }

    public function delete(?string $relativePath): void
    {
        if ($relativePath === null || preg_match('~^uploads/room-types/[a-f0-9]{32}\.(?:jpg|png|webp)$~', $relativePath) !== 1) {
            return;
        }
        $absolutePath = dirname(__DIR__, 2) . '/public/' . $relativePath;
        if (is_file($absolutePath)) {
            unlink($absolutePath);
        }
    }
}

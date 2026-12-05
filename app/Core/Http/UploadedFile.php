<?php

declare(strict_types=1);

namespace App\Core\Http;

use RuntimeException;

/** A file from a multipart form. The MIME type is sniffed from content, never trusted from the browser. */
final class UploadedFile
{
    public function __construct(
        private string $path,
        private string $clientName,
        private int $size,
        private int $error = UPLOAD_ERR_OK,
        private bool $test = false,
    ) {
    }

    /** @param array{tmp_name?: string, name?: string, size?: int, error?: int} $file */
    public static function fromArray(array $file): ?self
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return new self((string) ($file['tmp_name'] ?? ''), (string) ($file['name'] ?? ''), (int) ($file['size'] ?? 0), (int) ($file['error'] ?? UPLOAD_ERR_OK));
    }

    /** For tests: wrap a local file as if it had been uploaded. */
    public static function fake(string $path, string $clientName): self
    {
        return new self($path, $clientName, (int) filesize($path), UPLOAD_ERR_OK, true);
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK && is_file($this->path) && ($this->test || is_uploaded_file($this->path));
    }

    public function path(): string
    {
        return $this->path;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function clientName(): string
    {
        return $this->clientName;
    }

    public function mimeType(): string
    {
        return (string) (new \finfo(FILEINFO_MIME_TYPE))->file($this->path);
    }

    public function moveTo(string $target): void
    {
        $dir = dirname($target);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create {$dir}.");
        }
        $moved = $this->test ? copy($this->path, $target) : move_uploaded_file($this->path, $target);
        if (! $moved) {
            throw new RuntimeException('Could not store the uploaded file.');
        }
        @chmod($target, 0644);
    }
}

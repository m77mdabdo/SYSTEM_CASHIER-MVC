<?php

declare(strict_types=1);

namespace App\Core\Validation;

use RuntimeException;

final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, list<string>> $errors field => messages
     * @param array<string, mixed>        $input  submitted input (re-filled into the form)
     */
    public function __construct(private array $errors, private array $input = [])
    {
        parent::__construct('The given data was invalid.');
    }

    /** @param array<string, mixed> $input */
    public static function withMessage(string $field, string $message, array $input = []): self
    {
        return new self([$field => [$message]], $input);
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return array<string, mixed> */
    public function input(): array
    {
        return $this->input;
    }
}

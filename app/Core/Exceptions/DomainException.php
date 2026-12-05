<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use RuntimeException;

/**
 * A business rule was violated (e.g. tendered cash below total).
 * Rendered as 422 with a translated, user-facing message.
 *
 * @phpstan-consistent-constructor
 */
class DomainException extends RuntimeException
{
    /** @param array<string, scalar> $replace */
    public function __construct(private string $translationKey, private array $replace = [], private ?string $field = null)
    {
        parent::__construct($translationKey);
    }

    public function translationKey(): string
    {
        return $this->translationKey;
    }

    /** @return array<string, scalar> */
    public function replace(): array
    {
        return $this->replace;
    }

    public function field(): ?string
    {
        return $this->field;
    }
}

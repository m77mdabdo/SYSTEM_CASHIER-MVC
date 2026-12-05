<?php

declare(strict_types=1);

namespace App\Core\Validation;

use App\Core\I18n\Translator;
use App\Core\Support\Money;
use App\Core\Support\Str;
use Closure;
use DateTimeImmutable;

/**
 * Rule-based validator. Returns only the validated keys, which is what
 * services receive — raw request input never reaches the database.
 *
 * Rules: required, nullable, string, integer, numeric, boolean, array, email,
 * min:n, max:n, between:a,b, in:a,b,c, regex:/…/, money, uuid, date,
 * confirmed, digits:n, plus closures fn(mixed $value): ?string (error key).
 * Wildcards: "items.*.id".
 */
final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $validated = [];

    public function __construct(private Translator $translator)
    {
    }

    /**
     * @param array<string, mixed>                       $data
     * @param array<string, string|list<string|Closure>> $rules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, array $rules): array
    {
        $this->errors = [];
        $this->validated = [];

        foreach ($rules as $field => $fieldRules) {
            $fieldRules = is_string($fieldRules) ? explode('|', $fieldRules) : $fieldRules;
            foreach ($this->expand($field, $data) as $concrete) {
                $this->validateField($concrete, $this->value($data, $concrete), $fieldRules, $data);
            }
        }

        if ($this->errors !== []) {
            throw new ValidationException($this->errors, $data);
        }

        return $this->validated;
    }

    /**
     * @param list<string|Closure> $rules
     * @param array<string, mixed> $data
     */
    private function validateField(string $field, mixed $value, array $rules, array $data): void
    {
        $present = ! ($value === null || $value === '' || $value === []);
        $names = array_map(static fn ($r) => is_string($r) ? explode(':', $r, 2)[0] : '', $rules);

        if (! $present) {
            if (in_array('required', $names, true)) {
                $this->fail($field, 'required');
            } elseif (in_array('nullable', $names, true)) {
                $this->set($field, null);
            }

            return;
        }

        $kind = match (true) {
            in_array('array', $names, true) => 'array',
            in_array('integer', $names, true), in_array('numeric', $names, true) => 'numeric',
            default => 'string',
        };

        foreach ($rules as $rule) {
            if ($rule instanceof Closure) {
                $error = $rule($value, $data);
                if (is_string($error)) {
                    $this->addError($field, $this->translator->get($error, ['attribute' => $this->label($field)]));

                    return;
                }
                continue;
            }

            [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, '');
            if (in_array($name, ['required', 'nullable'], true)) {
                continue;
            }
            if (! $this->passes($name, $parameter, $value, $kind, $field, $data)) {
                $this->fail($field, $name, $this->replacements($name, $parameter, $kind));

                return;
            }
        }

        $this->set($field, $this->cast($value, $names));
    }

    /** @param array<string, mixed> $data */
    private function passes(string $rule, string $parameter, mixed $value, string $kind, string $field, array $data): bool
    {
        return match ($rule) {
            'string' => is_string($value) || is_int($value),
            'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'numeric' => is_numeric($value),
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1', 'on', 'off', 'true', 'false'], true),
            'array' => is_array($value),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false && strlen($value) <= 191,
            'min' => $this->size($value, $kind) >= (float) $parameter,
            'max' => $this->size($value, $kind) <= (float) $parameter,
            'between' => $this->between($this->size($value, $kind), $parameter),
            'in' => in_array((string) $value, explode(',', $parameter), true),
            'regex' => is_scalar($value) && preg_match($parameter, (string) $value) === 1,
            'money' => is_scalar($value) && Money::isValid((string) $value),
            'uuid' => is_string($value) && Str::isUuid($value),
            'date' => is_string($value) && DateTimeImmutable::createFromFormat('!Y-m-d', $value) !== false
                && DateTimeImmutable::createFromFormat('!Y-m-d', $value)->format('Y-m-d') === $value,
            'digits' => is_scalar($value) && preg_match('/^\d{' . (int) $parameter . '}$/', (string) $value) === 1,
            'confirmed' => ($data[$field . '_confirmation'] ?? null) === $value,
            default => throw new \InvalidArgumentException("Unknown validation rule [{$rule}]."),
        };
    }

    private function size(mixed $value, string $kind): float
    {
        return match ($kind) {
            'array' => is_array($value) ? count($value) : 0,
            'numeric' => is_numeric($value) ? (float) $value : 0,
            default => is_scalar($value) ? mb_strlen((string) $value) : 0,
        };
    }

    private function between(float $size, string $parameter): bool
    {
        [$min, $max] = array_map('floatval', explode(',', $parameter, 2) + [1 => PHP_FLOAT_MAX]);

        return $size >= $min && $size <= $max;
    }

    /** @return array<string, scalar> */
    private function replacements(string $rule, string $parameter, string $kind): array
    {
        return match ($rule) {
            'min', 'max' => ['value' => $parameter, 'kind' => $kind],
            'between' => ['min' => explode(',', $parameter)[0], 'max' => explode(',', $parameter)[1] ?? '', 'kind' => $kind],
            'digits' => ['value' => $parameter],
            default => [],
        };
    }

    /** @param list<string> $names */
    private function cast(mixed $value, array $names): mixed
    {
        if (in_array('integer', $names, true)) {
            return (int) $value;
        }
        if (in_array('boolean', $names, true)) {
            return in_array($value, [true, 1, '1', 'on', 'true'], true);
        }
        if (is_string($value)) {
            return trim($value);
        }

        return $value;
    }

    /** @param array<string, scalar> $replace */
    private function fail(string $field, string $rule, array $replace = []): void
    {
        $key = "validation.{$rule}";
        if (isset($replace['kind']) && in_array($rule, ['min', 'max', 'between'], true)) {
            $key .= '.' . $replace['kind'];
        }
        $this->addError($field, $this->translator->get($key, ['attribute' => $this->label($field)] + $replace));
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    private function label(string $field): string
    {
        $leaf = (string) preg_replace('/^.*\./', '', $field);
        $key = "attributes.{$leaf}";
        $label = $this->translator->get($key);

        return $label === $key ? str_replace('_', ' ', $leaf) : $label;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private function expand(string $field, array $data): array
    {
        if (! str_contains($field, '*')) {
            return [$field];
        }

        [$head, $tail] = explode('.*', $field, 2);
        $items = $this->value($data, $head);
        if (! is_array($items)) {
            return [];
        }

        $fields = [];
        foreach (array_keys($items) as $index) {
            foreach ($this->expand($head . '.' . $index . $tail, $data) as $expanded) {
                $fields[] = $expanded;
            }
        }

        return $fields;
    }

    /** @param array<string, mixed> $data */
    private function value(array $data, string $field): mixed
    {
        foreach (explode('.', $field) as $segment) {
            if (! is_array($data) || ! array_key_exists($segment, $data)) {
                return null;
            }
            $data = $data[$segment];
        }

        return $data;
    }

    private function set(string $field, mixed $value): void
    {
        $target = &$this->validated;
        foreach (explode('.', $field) as $segment) {
            if (! isset($target[$segment]) || ! is_array($target[$segment])) {
                $target[$segment] = $target[$segment] ?? [];
            }
            $target = &$target[$segment];
        }
        $target = $value;
    }
}

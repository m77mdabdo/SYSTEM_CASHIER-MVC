<?php

declare(strict_types=1);

namespace App\Core\I18n;

/**
 * Loads lang/{locale}/{group}.php files; keys are addressed as "group.key".
 * Missing keys fall back to the fallback locale, then to the key itself.
 */
final class Translator
{
    /** @var array<string, array<string, string>> */
    private array $loaded = [];

    /** @param list<string> $supported */
    public function __construct(
        private string $path,
        private string $locale = 'ar',
        private string $fallback = 'en',
        private array $supported = ['ar', 'en'],
    ) {
    }

    public function locale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        if ($this->supports($locale)) {
            $this->locale = $locale;
        }
    }

    public function supports(string $locale): bool
    {
        return in_array($locale, $this->supported, true);
    }

    /** @return list<string> */
    public function supported(): array
    {
        return $this->supported;
    }

    public function direction(): string
    {
        return $this->locale === 'ar' ? 'rtl' : 'ltr';
    }

    /** @param array<string, scalar|null> $replace */
    public function get(string $key, array $replace = [], ?string $locale = null): string
    {
        $line = $this->lines($locale ?? $this->locale)[$key]
            ?? $this->lines($this->fallback)[$key]
            ?? $key;

        foreach ($replace as $name => $value) {
            $line = str_replace(':' . $name, (string) $value, $line);
        }

        return $line;
    }

    public function has(string $key): bool
    {
        return isset($this->lines($this->locale)[$key]);
    }

    /** @return array<string, string> */
    private function lines(string $locale): array
    {
        if (! isset($this->loaded[$locale])) {
            $lines = [];
            foreach (glob(rtrim($this->path, '/') . "/{$locale}/*.php") ?: [] as $file) {
                $group = basename($file, '.php');
                foreach ((array) require $file as $key => $line) {
                    $lines[$group . '.' . $key] = (string) $line;
                }
            }
            $this->loaded[$locale] = $lines;
        }

        return $this->loaded[$locale];
    }
}

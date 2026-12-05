<?php

declare(strict_types=1);

namespace App\Core\View;

use RuntimeException;

/**
 * Plain-PHP templates with layouts and sections.
 *
 * In a template:  <?php $this->extend('layouts/app') ?>
 *                 <?php $this->section('title') ?>Orders<?php $this->end() ?>
 * In the layout:  <?= $this->yield('title') ?> … <?= $this->content() ?>
 *
 * Every value printed in a template goes through e().
 */
final class View
{
    /** @var array<string, mixed> */
    private array $shared = [];

    /** @var array<string, string> */
    private array $sections = [];

    /** @var list<string> */
    private array $sectionStack = [];

    private ?string $layout = null;

    private string $content = '';

    public function __construct(private string $path)
    {
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = []): string
    {
        $data = array_merge($this->shared, $data);
        $this->layout = null;
        $html = $this->evaluate($template, $data);

        // A template may extend a layout, which may itself extend another.
        while (($layout = $this->pullLayout()) !== null) {
            $this->content = $html;
            // Re-merge so values a template shared (e.g. page-specific JS strings) reach its layout.
            $html = $this->evaluate($layout, array_merge($this->shared, $data));
        }

        $this->sections = [];

        return $html;
    }

    /**
     * Render a partial with its own scope (no layout handling).
     *
     * @param array<string, mixed> $data
     */
    public function partial(string $template, array $data = []): string
    {
        return $this->evaluate($template, array_merge($this->shared, $data));
    }

    private function pullLayout(): ?string
    {
        $layout = $this->layout;
        $this->layout = null;

        return $layout;
    }

    public function extend(string $layout): void
    {
        $this->layout = $layout;
    }

    public function section(string $name): void
    {
        $this->sectionStack[] = $name;
        ob_start();
    }

    public function end(): void
    {
        $name = array_pop($this->sectionStack) ?? throw new RuntimeException('end() without section().');
        $this->sections[$name] = (string) ob_get_clean();
    }

    public function yield(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function hasSection(string $name): bool
    {
        return isset($this->sections[$name]);
    }

    public function content(): string
    {
        return $this->content;
    }

    /** @param array<string, mixed> $data */
    private function evaluate(string $template, array $data): string
    {
        $file = $this->path . '/' . str_replace('.', '/', $template) . '.php';
        if (! is_file($file)) {
            throw new RuntimeException("View [{$template}] not found.");
        }

        $level = ob_get_level();
        ob_start();
        try {
            (function (string $__file, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__file;
            })->call($this, $file, $data);
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }

        return (string) ob_get_clean();
    }
}

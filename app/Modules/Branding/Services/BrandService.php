<?php

declare(strict_types=1);

namespace App\Modules\Branding\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\DomainException;
use App\Core\Http\UploadedFile;
use App\Core\Support\Color;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;

/**
 * Restaurant branding: one accent colour (made contrast-safe for both themes)
 * and a logo. Both reach the browser through versioned, cacheable URLs.
 */
final class BrandService
{
    public const DEFAULT_ACCENT = '#3e63dd';
    private const LIGHT_SURFACE = '#ffffff';
    private const DARK_SURFACE = '#151518';
    private const MAX_LOGO_BYTES = 1_048_576;
    private const LOGO_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public function __construct(
        private RestaurantRepository $restaurants,
        private TenantContext $tenant,
        private AuditLogger $audit,
        private Connection $db,
        private string $storagePath,
    ) {
    }

    /** CSS custom properties for a restaurant's accent, for light and dark themes. */
    public static function stylesheet(?string $accent): string
    {
        $accent = $accent !== null && Color::isHex($accent) ? strtolower($accent) : self::DEFAULT_ACCENT;
        [$r, $g, $b] = Color::rgb($accent);
        $fg = Color::contrast($accent, '#ffffff') >= Color::contrast($accent, '#111111') ? '#ffffff' : '#111111';
        $lightText = Color::readableOn($accent, self::LIGHT_SURFACE);
        $darkText = Color::readableOn($accent, self::DARK_SURFACE);

        $dark = "--accent-text: {$darkText}; --accent-soft: rgb({$r} {$g} {$b} / 16%);";

        return ":root { --accent: {$accent}; --accent-fg: {$fg}; --accent-text: {$lightText}; --accent-soft: rgb({$r} {$g} {$b} / 10%); }\n"
            . ":root[data-theme=\"dark\"] { {$dark} }\n"
            . "@media (prefers-color-scheme: dark) { :root[data-theme=\"system\"] { {$dark} } }\n";
    }

    public function setAccent(?string $hex): void
    {
        $restaurant = $this->tenant->restaurant();
        $hex = $hex !== null ? strtolower($hex) : null;
        if ($hex === $restaurant->accentColor) {
            return;
        }
        if ($hex !== null && ! Color::isHex($hex)) {
            throw new DomainException('settings.accent_invalid', [], 'accent_color');
        }

        $this->db->transaction(function () use ($restaurant, $hex): void {
            $this->restaurants->update($restaurant->id, ['accent_color' => $hex]);
            $this->restaurants->bumpBrandVersion($restaurant->id);
            $this->audit->log('settings.updated', 'restaurant', $restaurant->id, ['accent_color' => $hex]);
        });
    }

    public function storeLogo(UploadedFile $file): void
    {
        if (! $file->isValid() || $file->size() > self::MAX_LOGO_BYTES) {
            throw new DomainException('settings.logo_invalid', [], 'logo');
        }
        $extension = self::LOGO_TYPES[$file->mimeType()] ?? null;
        $dimensions = @getimagesize($file->path());
        if ($extension === null || $dimensions === false || $dimensions[0] > 2048 || $dimensions[1] > 2048) {
            throw new DomainException('settings.logo_invalid', [], 'logo');
        }

        $restaurant = $this->tenant->restaurant();
        // Random name: never derived from the client's file name.
        $name = $restaurant->id . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
        $file->moveTo($this->logoDir() . '/' . $name);

        $this->db->transaction(function () use ($restaurant, $name): void {
            $this->restaurants->update($restaurant->id, ['logo_path' => $name]);
            $this->restaurants->bumpBrandVersion($restaurant->id);
        });
        $this->deleteLogoFile($restaurant->logoPath);
    }

    public function removeLogo(): void
    {
        $restaurant = $this->tenant->restaurant();
        if ($restaurant->logoPath === null) {
            return;
        }
        $this->restaurants->update($restaurant->id, ['logo_path' => null]);
        $this->restaurants->bumpBrandVersion($restaurant->id);
        $this->deleteLogoFile($restaurant->logoPath);
    }

    public function logoFile(Restaurant $restaurant): ?string
    {
        if ($restaurant->logoPath === null || preg_match('/^\d+-[0-9a-f]{16}\.(png|jpg|webp)$/', $restaurant->logoPath) !== 1) {
            return null;
        }
        $path = $this->logoDir() . '/' . $restaurant->logoPath;

        return is_file($path) ? $path : null;
    }

    private function logoDir(): string
    {
        return rtrim($this->storagePath, '/') . '/uploads/logos';
    }

    private function deleteLogoFile(?string $name): void
    {
        if ($name !== null && preg_match('/^\d+-[0-9a-f]{16}\.(png|jpg|webp)$/', $name) === 1) {
            @unlink($this->logoDir() . '/' . $name);
        }
    }
}

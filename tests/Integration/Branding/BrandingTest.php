<?php

declare(strict_types=1);

namespace Tests\Integration\Branding;

use App\Core\Http\Request;
use App\Core\Http\UploadedFile;
use App\Core\Support\Color;
use App\Modules\Branding\Services\BrandService;
use Tests\DatabaseTestCase;

final class BrandingTest extends DatabaseTestCase
{
    public function test_accent_is_made_readable_in_both_themes(): void
    {
        $css = BrandService::stylesheet('#ffd400'); // light yellow: unreadable as text on white

        preg_match('/--accent-text: (#[0-9a-f]{6}); --accent-soft/', $css, $light);
        $this->assertGreaterThanOrEqual(4.5, Color::contrast($light[1], '#ffffff'));
        $this->assertStringContainsString('--accent-fg: #111111', $css, 'Dark text on a light accent button');
        $this->assertStringContainsString(':root[data-theme="dark"]', $css);
    }

    public function test_owner_sets_accent_and_brand_css_is_versioned_and_cacheable(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->assertRedirectsTo('/settings', $this->post('/settings/brand', ['accent_color' => '#E5484D']));

        $row = $this->db->selectOne('SELECT accent_color, brand_version FROM restaurants WHERE id = ?', [$restaurant->id]);
        $this->assertSame(['accent_color' => '#e5484d', 'brand_version' => 2], $row);
        $css = $this->get("/brand/{$restaurant->id}.css", ['v' => '2']);
        $this->assertStringContainsString('--accent: #e5484d', $css->content());
        $this->assertSame('text/css; charset=UTF-8', $css->header('Content-Type'));
        $this->assertStringContainsString('immutable', (string) $css->header('Cache-Control'));
        $this->assertStringNotContainsString('immutable', (string) $this->get("/brand/{$restaurant->id}.css", ['v' => '1'])->header('Cache-Control'));
    }

    public function test_invalid_accent_is_rejected(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->post('/settings/brand', ['accent_color' => 'red;}body{display:none']);

        $this->assertNotNull(error('accent_color'));
        $this->assertNull($this->db->scalar('SELECT accent_color FROM restaurants'));
    }

    public function test_logo_upload_is_sniffed_renamed_and_served(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner'));
        $png = tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $request = Request::create('POST', '/settings/brand', ['_token' => $this->session()->token()])
            ->withFile('logo', UploadedFile::fake($png, '../../evil.php'));
        $this->app->handle($request);

        $path = (string) $this->db->scalar('SELECT logo_path FROM restaurants');
        $this->assertMatchesRegularExpression('/^\d+-[0-9a-f]{16}\.png$/', $path);
        $logo = $this->get("/brand/{$restaurant->id}/logo", ['v' => '2']);
        $this->assertSame('image/png', $logo->header('Content-Type'));
        @unlink(dirname(__DIR__, 3) . '/storage/uploads/logos/' . $path);
    }

    public function test_non_images_are_refused_as_logos(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));
        $fake = tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($fake, '<?php echo "pwned";');

        $this->app->handle(Request::create('POST', '/settings/brand', ['_token' => $this->session()->token()])
            ->withFile('logo', UploadedFile::fake($fake, 'logo.png')));

        $this->assertNull($this->db->scalar('SELECT logo_path FROM restaurants'));
    }

    public function test_managers_cannot_change_the_brand(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'manager'));

        $this->assertSame(403, $this->post('/settings/brand', ['accent_color' => '#000000'])->status());
    }
}

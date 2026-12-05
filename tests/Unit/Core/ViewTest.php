<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\View\View;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/views-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/layouts', 0777, true);
        file_put_contents($this->dir . '/layouts/main.php', '<title><?= $this->yield("title") ?></title><main><?= $this->content() ?></main>');
        file_put_contents($this->dir . '/page.php', '<?php $this->extend("layouts/main") ?><?php $this->section("title") ?>T<?php $this->end() ?><p><?= e($name) ?></p>');
    }

    protected function tearDown(): void
    {
        array_map('unlink', [$this->dir . '/layouts/main.php', $this->dir . '/page.php']);
        rmdir($this->dir . '/layouts');
        rmdir($this->dir);
    }

    public function test_it_renders_layouts_sections_and_escapes_output(): void
    {
        $html = (new View($this->dir))->render('page', ['name' => '<script>alert(1)</script>']);

        $this->assertSame('<title>T</title><main><p>&lt;script&gt;alert(1)&lt;/script&gt;</p></main>', $html);
    }

    public function test_escape_helper_handles_quotes(): void
    {
        $this->assertSame('&quot; onfocus=&#039;x&#039;', e('" onfocus=\'x\''));
    }
}

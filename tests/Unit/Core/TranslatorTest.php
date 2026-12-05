<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\I18n\Translator;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    private Translator $translator;

    protected function setUp(): void
    {
        $this->translator = new Translator(dirname(__DIR__, 3) . '/lang', 'ar', 'en');
    }

    public function test_it_translates_and_replaces_placeholders(): void
    {
        $this->assertSame('حقل الاسم مطلوب.', $this->translator->get('validation.required', ['attribute' => 'الاسم']));
    }

    public function test_it_switches_locale_and_direction(): void
    {
        $this->assertSame('rtl', $this->translator->direction());
        $this->translator->setLocale('en');
        $this->assertSame('ltr', $this->translator->direction());
        $this->assertSame('The name field is required.', $this->translator->get('validation.required', ['attribute' => 'name']));
    }

    public function test_unsupported_locales_are_ignored(): void
    {
        $this->translator->setLocale('xx');
        $this->assertSame('ar', $this->translator->locale());
    }

    public function test_missing_keys_return_the_key(): void
    {
        $this->assertSame('nope.missing', $this->translator->get('nope.missing'));
    }

    public function test_every_arabic_key_exists_in_english_and_vice_versa(): void
    {
        $root = dirname(__DIR__, 3) . '/lang';
        foreach (glob($root . '/en/*.php') ?: [] as $file) {
            $group = basename($file);
            $en = array_keys(require $file);
            $ar = array_keys(require $root . '/ar/' . $group);
            sort($en);
            sort($ar);
            $this->assertSame($en, $ar, "lang/{ar,en}/{$group} keys differ");
        }
    }
}

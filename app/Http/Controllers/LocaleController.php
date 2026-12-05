<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\I18n\Translator;
use App\Core\Session\Session;

final class LocaleController
{
    public function __construct(private Session $session, private Translator $translator, private Config $config)
    {
    }

    public function update(Request $request): RedirectResponse
    {
        $locale = (string) $request->input('locale', '');
        if ($this->translator->supports($locale)) {
            $this->session->put('locale', $locale);
        }

        $base = (string) $this->config->get('app.url');
        $back = (string) $request->referer();

        return new RedirectResponse(str_starts_with($back, $base . '/') || $back === $base ? $back : $base . '/', 303);
    }
}

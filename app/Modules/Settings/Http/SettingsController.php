<?php

declare(strict_types=1);

namespace App\Modules\Settings\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Branding\Services\BrandService;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Tenancy\TenantContext;

final class SettingsController
{
    public function __construct(
        private SettingsService $service,
        private BrandService $brand,
        private TenantContext $tenant,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function edit(): Response
    {
        return new Response($this->view->render('settings/edit', [
            'restaurant' => $this->tenant->restaurant(),
            'timezones' => (array) $this->config->get('app.timezones'),
            'currencies' => SettingsService::CURRENCIES,
        ]));
    }

    /** Accent colour and logo (multipart form). */
    public function brand(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), [
            'accent_color' => 'nullable|string|regex:/^#[0-9a-fA-F]{6}$/',
            'remove_logo' => 'boolean',
        ]);

        $this->brand->setAccent($input['accent_color'] ?? null);
        if (! empty($input['remove_logo'])) {
            $this->brand->removeLogo();
        } elseif (($logo = $request->file('logo')) !== null) {
            $this->brand->storeLogo($logo);
        }
        $this->session->flash('flash.success', $this->translator->get('common.saved'));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/settings', 303);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), [
            'name' => 'required|string|between:2,120',
            'vat_number' => ['nullable', 'digits:15', static fn ($v): ?string => SettingsService::isValidVatNumber((string) $v) ? null : 'settings.vat_invalid'],
            'phone' => 'nullable|string|max:32|regex:/^[0-9+\-\s()]{5,32}$/',
            'address' => 'nullable|string|max:255',
            'currency' => 'required|in:' . implode(',', SettingsService::CURRENCIES),
            'tax_rate' => 'required|numeric|between:0,100|regex:/^\d{1,3}(\.\d{1,2})?$/',
            'prices_include_tax' => 'boolean',
            'timezone' => 'required|in:' . implode(',', (array) $this->config->get('app.timezones')),
            'day_cutoff_hour' => 'required|integer|between:0,8',
            'locale' => 'required|in:ar,en',
            'receipt_footer' => 'nullable|string|max:255',
            'receipt_width' => 'required|in:58,80',
            'auto_print' => 'boolean',
        ]);

        $this->service->update([
            'name' => $input['name'],
            'vat_number' => $input['vat_number'] ?? null,
            'phone' => $input['phone'] ?? null,
            'address' => $input['address'] ?? null,
            'currency' => $input['currency'],
            'tax_rate_bps' => (int) round((float) $input['tax_rate'] * 100),
            'prices_include_tax' => (bool) ($input['prices_include_tax'] ?? false),
            'timezone' => $input['timezone'],
            'day_cutoff_hour' => (int) $input['day_cutoff_hour'],
            'locale' => $input['locale'],
            'receipt_footer' => $input['receipt_footer'] ?? null,
            'receipt_width' => (int) $input['receipt_width'],
            'auto_print' => (bool) ($input['auto_print'] ?? false),
        ]);
        $this->session->flash('flash.success', $this->translator->get('common.saved'));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/settings', 303);
    }
}

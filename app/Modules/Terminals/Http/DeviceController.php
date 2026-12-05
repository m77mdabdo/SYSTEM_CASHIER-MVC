<?php

declare(strict_types=1);

namespace App\Modules\Terminals\Http;

use App\Core\Config;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Terminals\Repositories\DeviceRepository;
use App\Modules\Terminals\Repositories\RegisterRepository;
use App\Modules\Terminals\Services\TerminalService;

/** Registers and paired devices (owners and managers). */
final class DeviceController
{
    private const DEVICE_RULES = [
        'name' => 'required|string|between:1,60',
        'register_id' => 'nullable|integer',
    ];

    public function __construct(
        private TerminalService $service,
        private RegisterRepository $registers,
        private DeviceRepository $devices,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function index(Request $request): Response
    {
        return new Response($this->view->render('devices/index', [
            'registers' => $this->registers->all(),
            'devices' => $this->devices->active(),
            'current' => $this->service->current($request),
        ]));
    }

    public function storeRegister(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), ['name' => 'required|string|between:1,60']);
        $this->service->createRegister($input['name']);

        return $this->back('common.created');
    }

    public function updateRegister(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), ['name' => 'required|string|between:1,60', 'is_active' => 'boolean']);
        $this->service->updateRegister($id, $input['name'], (bool) ($input['is_active'] ?? false));

        return $this->back('common.saved');
    }

    public function pair(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::DEVICE_RULES);
        $cookie = $this->service->pair($request, $input['name'], self::registerId($input));

        return $this->back('terminals.paired')->withCookie($cookie);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), self::DEVICE_RULES);
        $this->service->updateDevice($id, $input['name'], self::registerId($input));

        return $this->back('common.saved');
    }

    public function revoke(int $id): RedirectResponse
    {
        $this->service->revoke($id);

        return $this->back('terminals.revoked');
    }

    /** @param array<string, mixed> $input */
    private static function registerId(array $input): ?int
    {
        return isset($input['register_id']) && $input['register_id'] !== '' ? (int) $input['register_id'] : null;
    }

    private function back(string $message): RedirectResponse
    {
        $this->session->flash('flash.success', $this->translator->get($message));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/devices', 303);
    }
}

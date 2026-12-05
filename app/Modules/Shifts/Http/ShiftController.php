<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Http;

use App\Core\Config;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Support\Money;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Auth\Services\Auth;
use App\Modules\Shifts\Repositories\ShiftRepository;
use App\Modules\Shifts\Services\ShiftService;
use App\Modules\Terminals\Domain\Device;
use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Users\Domain\Permission;

/**
 * The shift screen at the counter: open with a float, pay cash in or out,
 * and close with a blind count. Works only on a device linked to a register.
 */
final class ShiftController
{
    public function __construct(
        private ShiftService $shifts,
        private ShiftRepository $repository,
        private TerminalService $terminals,
        private Auth $auth,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    public function show(Request $request): Response
    {
        $device = $this->terminals->current($request);
        $shift = $this->shifts->currentFor($device);
        $canSeeTotals = $this->auth->userOrFail()->can(Permission::REPORTS_VIEW);

        return new Response($this->view->render('shifts/current', [
            'device' => $device,
            'shift' => $shift,
            'movements' => $shift !== null ? $this->repository->movements($shift->id) : [],
            'totals' => $shift !== null && $canSeeTotals ? $this->repository->totals($shift) : null,
        ]));
    }

    public function open(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), ['opening_float' => 'required|money']);
        $this->shifts->open($this->device($request), $this->auth->userOrFail(), Money::parse((string) $input['opening_float']));

        return $this->back('shifts.opened_flash', '/pos');
    }

    public function move(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), [
            'type' => 'required|in:in,out',
            'amount' => 'required|money',
            'reason' => 'required|string|between:3,160',
        ]);
        $shift = $this->currentShift($request);
        $this->shifts->moveCash($shift, $this->auth->userOrFail(), $input['type'], Money::parse((string) $input['amount']), $input['reason']);

        return $this->back('shifts.cash_recorded');
    }

    public function close(Request $request): RedirectResponse
    {
        $input = $this->validator->validate($request->all(), [
            'counted_cash' => 'required|money',
            'close_note' => 'nullable|string|max:255',
        ]);
        $user = $this->auth->userOrFail();
        $shift = $this->shifts->close($this->currentShift($request), $user, Money::parse((string) $input['counted_cash']), $input['close_note'] ?? null);

        // Blind close: only people who may see reports are shown the result.
        return $user->can(Permission::REPORTS_VIEW)
            ? $this->back('shifts.closed', '/shifts/' . $shift->id)
            : $this->back('shifts.closed');
    }

    private function device(Request $request): Device
    {
        return $this->terminals->current($request) ?? throw new NotFoundException();
    }

    private function currentShift(Request $request): int
    {
        return $this->shifts->currentFor($this->device($request))->id ?? throw new NotFoundException();
    }

    private function back(string $message, string $path = '/shift'): RedirectResponse
    {
        $this->session->flash('flash.success', $this->translator->get($message));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . $path, 303);
    }
}

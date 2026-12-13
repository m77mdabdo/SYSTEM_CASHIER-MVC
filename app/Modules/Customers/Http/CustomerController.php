<?php

declare(strict_types=1);

namespace App\Modules\Customers\Http;

use App\Core\Config;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\JsonResponse;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\I18n\Translator;
use App\Core\Session\Session;
use App\Core\Support\Paginator;
use App\Core\Validation\Validator;
use App\Core\View\View;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Repositories\CustomerRepository;
use App\Modules\Customers\Services\CustomerService;

final class CustomerController
{
    public function __construct(
        private CustomerRepository $customers,
        private CustomerService $service,
        private AuditLogger $audit,
        private Validator $validator,
        private View $view,
        private Session $session,
        private Translator $translator,
        private Config $config,
    ) {
    }

    /** GET /pos/customers?phone= : who is this, for the cashier (name and visit count only). */
    public function lookup(Request $request): JsonResponse
    {
        $customer = $this->service->lookup((string) $request->query('phone', ''));

        return new JsonResponse(['customer' => $customer === null ? null : [
            'name' => $customer->name,
            'visits' => $customer->visits,
            'notes' => $customer->notes,
        ]]);
    }

    public function index(Request $request): Response
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 80);

        return new Response($this->view->render('customers/index', [
            'page' => $this->customers->paginate($search, Paginator::pageFrom($request->query('page'))),
            'search' => $search,
        ]));
    }

    public function show(int $id): Response
    {
        $customer = $this->customers->find($id) ?? throw new NotFoundException();

        return new Response($this->view->render('customers/show', [
            'customer' => $customer,
            'orders' => $this->customers->orders($id),
        ]));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $customer = $this->customers->find($id) ?? throw new NotFoundException();
        $input = $this->validator->validate($request->all(), [
            'name' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:255',
        ]);
        $name = isset($input['name']) && trim((string) $input['name']) !== '' ? trim((string) $input['name']) : null;
        $notes = isset($input['notes']) && trim((string) $input['notes']) !== '' ? trim((string) $input['notes']) : null;
        $this->customers->update($customer->id, $name, $notes);
        $this->audit->log('customer.updated', 'customer', $customer->id, ['name' => $name]);
        $this->session->flash('flash.success', $this->translator->get('common.saved'));

        return new RedirectResponse(rtrim((string) $this->config->get('app.url'), '/') . '/customers/' . $customer->id, 303);
    }
}

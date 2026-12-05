<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Support\Paginator;
use App\Core\View\View;
use App\Modules\Audit\Repositories\AuditRepository;

final class AuditController
{
    public function __construct(private AuditRepository $audit, private View $view)
    {
    }

    public function index(Request $request): Response
    {
        return new Response($this->view->render('audit/index', [
            'page' => $this->audit->paginate(Paginator::pageFrom($request->query('page'))),
        ]));
    }
}

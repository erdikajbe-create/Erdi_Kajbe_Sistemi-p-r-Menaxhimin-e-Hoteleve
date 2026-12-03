<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Repositories\AuditLogRepository;

final readonly class AuditLogController
{
    public function __construct(private AuditLogRepository $auditLogs)
    {
    }

    public function index(): void
    {
        Auth::requirePermission('audit.view');
        Response::html(View::render('audit/index', [
            'title' => 'Regjistri i auditimit',
            'entries' => $this->auditLogs->recent(),
        ]));
    }
}

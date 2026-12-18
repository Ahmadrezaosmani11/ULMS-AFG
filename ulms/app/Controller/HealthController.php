<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Service\HealthService;

/** GET /health: {"status":"ok"} or {"status":"fail"} (503). Only from the same machine; the Kernel returns 404 to others (FR-O03). */
final class HealthController extends Controller
{
    public function show(Request $r): Response
    {
        $ok = $this->app->make(HealthService::class)->ok();
        return Response::json(['status' => $ok ? 'ok' : 'fail'], $ok ? 200 : 503)->noStore();
    }
}

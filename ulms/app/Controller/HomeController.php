<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Request;
use Ulms\Core\Response;

/** "/" sends people to their own starting page (SEC-13). */
final class HomeController extends Controller
{
    public function index(Request $r): Response
    {
        return Response::redirect($this->actor->isUser() ? $this->actor->homePath() : '/login', 302);
    }
}

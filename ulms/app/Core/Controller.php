<?php

declare(strict_types=1);

namespace Ulms\Core;

use Ulms\Domain\Actor;

/**
 * Base class for controllers. A controller method takes the Request and returns a Response.
 * Keep controllers thin: read input, call a service, choose the view or redirect.
 */
abstract class Controller
{
    protected Actor $actor;

    public function __construct(protected App $app)
    {
        $this->actor = $app->actor;
    }

    /** Render a page. See View::render() for layout options in $data. @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        return View::render($template, $data, $status);
    }

    /** Re-render a form with the errors and the old input, status 422 (HT-04, UI-09). @param array<string,mixed> $data */
    protected function invalid(string $template, array $data, Form|ValidationException $source): Response
    {
        if ($source instanceof Form) {
            View::share('errors', $source->errors());
            View::share('old', $source->old());
        } else {
            View::share('errors', $source->errors);
            $old = $this->app->request?->post ?? [];
            View::share('old', array_filter($old, static fn ($v, $k) => is_string($v) && stripos((string) $k, 'password') === false && $k !== '_csrf', ARRAY_FILTER_USE_BOTH));
        }
        return View::render($template, $data, 422);
    }

    /** Redirect (303) with a green message shown once (HT-03, UI-12). */
    protected function done(string $to, string $message, string $title = ''): Response
    {
        $this->app->session->flash('ok', $message, $title);
        return Response::redirect($to);
    }

    /** Redirect (303) with a red message shown once. */
    protected function failed(string $to, string $message, string $title = ''): Response
    {
        $this->app->session->flash('err', $message, $title);
        return Response::redirect($to);
    }

    /** Member-only users may touch only their own records; anything else is a 404 so existence is not revealed (SRS 3.2). */
    protected function onlyOwnMember(?int $memberId): void
    {
        if ($this->actor->isMemberOnly() && $memberId !== $this->actor->memberId) {
            throw new NotFoundException();
        }
    }
}

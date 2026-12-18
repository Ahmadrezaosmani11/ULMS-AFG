<?php

declare(strict_types=1);

namespace Ulms\Core;

/**
 * Plain PHP templates in app/View. A template is rendered with its data as local variables,
 * then wrapped in a layout (layouts/main, layouts/guest, layouts/auth, layouts/print, layouts/bare).
 * Everything printed must go through e() (SEC-08).
 */
final class View
{
    /** @var array<string,mixed> */
    private static array $shared = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    public static function shared(string $key, mixed $default = null): mixed
    {
        return self::$shared[$key] ?? $default;
    }

    public static function reset(): void
    {
        self::$shared = [];
    }

    /** Render a template without a layout. @param array<string,mixed> $data */
    public static function partial(string $name, array $data = []): string
    {
        $file = ULMS_ROOT . '/app/View/' . $name . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Missing view: ' . $name);
        }
        return self::include($file, $data);
    }

    /**
     * Runs a template file in a scope that only holds the template's own variables. The parameter names are
     * deliberately odd so that a template variable such as $name, $file or $data is never shadowed.
     *
     * @param array<string,mixed> $__vars
     */
    private static function include(string $__file, array $__vars): string
    {
        extract($__vars, EXTR_SKIP);
        ob_start();
        try {
            include $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /**
     * Render a page: the template, then the layout.
     * Layout options go in $data: title, page (nav key), scripts (list of js file names),
     * crumbs, layout (default 'layouts/main'), print (true = print layout).
     *
     * @param array<string,mixed> $data
     */
    public static function render(string $name, array $data = [], int $status = 200): Response
    {
        $layout = (string) ($data['layout'] ?? 'layouts/main');
        $content = self::partial($name, $data);
        $html = self::partial($layout, $data + ['content' => $content]);
        $r = new Response($html, $status);
        if ($layout !== 'layouts/guest' || app()->actor->isUser()) {
            $r->noStore();
        }
        return $r;
    }
}

<?php

declare(strict_types=1);

namespace Ulms\Core;

use Ulms\Domain\Actor;
use Ulms\Infrastructure\Clock;
use Ulms\Infrastructure\Db;
use Ulms\Infrastructure\Logger;

/**
 * Tiny service container. Services and repositories take `(App $app)` in their constructor;
 * `$app->make(Class::class)` creates each one once per request (or per CLI run).
 */
final class App
{
    private static ?self $instance = null;

    public Db $db;
    public Clock $clock;
    public Logger $log;
    public Session $session;
    public Actor $actor;
    public ?Request $request = null;

    /** @var array<class-string,object> */
    private array $services = [];

    private function __construct(Db $db)
    {
        $this->db = $db;
        $this->clock = new Clock();
        $this->log = new Logger();
        $this->session = new Session();
        $this->actor = Actor::anonymous();
    }

    public static function boot(?Db $db = null): self
    {
        self::$instance = new self($db ?? Db::forApp());
        return self::$instance;
    }

    public static function get(): self
    {
        return self::$instance ?? self::boot();
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function make(string $class): object
    {
        if (!isset($this->services[$class])) {
            $this->services[$class] = new $class($this);
        }
        /** @var T $o */
        $o = $this->services[$class];
        return $o;
    }
}
